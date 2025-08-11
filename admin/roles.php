<?php
/**
 * Role & Permission Management
 * EKSU International College Portal
 */

session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/middleware.php';

// Require login and role management permission
requireLogin();
requirePermission('role_management');

// Apply security headers and CSRF protection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfMiddleware();
    rateLimitMiddleware('role_management', 10, 300); // 10 attempts per 5 minutes
}

// Apply rate limiting for role access
rateLimitMiddleware('role_access', 50, 300); // 50 requests per 5 minutes

$currentUser = getCurrentUser();
$pageTitle = 'Role & Permission Management';

// Handle AJAX requests
if (isAjaxRequest()) {
    handleRoleAjaxRequest();
    exit;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handleRolePostRequest();
}

// Get all roles with permission counts
$roles = $db->select(
    "SELECT r.*, 
            COUNT(rp.permission_id) as permission_count,
            COUNT(u.user_id) as user_count
     FROM roles r 
     LEFT JOIN role_permissions rp ON r.role_id = rp.role_id
     LEFT JOIN users u ON r.role_id = u.role_id AND u.is_active = 1
     GROUP BY r.role_id
     ORDER BY r.role_id"
);

// Get all permissions grouped by module
$permissions = $db->select(
    "SELECT * FROM permissions ORDER BY module_name, permission_name"
);

// Group permissions by module
$permissionsByModule = [];
foreach ($permissions as $permission) {
    $module = $permission['module_name'] ?: 'general';
    $permissionsByModule[$module][] = $permission;
}

/**
 * Handle AJAX requests for role management
 */
function handleRoleAjaxRequest() {
    global $db;
    
    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_role_permissions':
            $roleId = (int)($_GET['role_id'] ?? 0);
            if ($roleId) {
                $permissions = $db->select(
                    "SELECT p.permission_id, p.permission_name, p.module_name,
                            CASE WHEN rp.role_id IS NOT NULL THEN 1 ELSE 0 END as has_permission
                     FROM permissions p
                     LEFT JOIN role_permissions rp ON p.permission_id = rp.permission_id AND rp.role_id = ?
                     ORDER BY p.module_name, p.permission_name",
                    [$roleId]
                );
                
                echo json_encode(['success' => true, 'permissions' => $permissions]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid role ID']);
            }
            break;
            
        case 'update_role_permissions':
            $roleId = (int)($_POST['role_id'] ?? 0);
            $permissions = $_POST['permissions'] ?? [];
            
            if ($roleId && is_array($permissions)) {
                try {
                    $db->beginTransaction();
                    
                    // Remove all existing permissions for this role
                    $db->delete("DELETE FROM role_permissions WHERE role_id = ?", [$roleId]);
                    
                    // Add new permissions
                    foreach ($permissions as $permissionId) {
                        $db->insert(
                            "INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)",
                            [$roleId, (int)$permissionId]
                        );
                    }
                    
                    $db->commit();
                    
                    // Log audit trail
                    logAuditTrail($_SESSION['user_id'], 'role_permissions_updated', 'role_permissions', $roleId, null, ['permissions' => $permissions]);
                    
                    echo json_encode(['success' => true, 'message' => 'Role permissions updated successfully']);
                } catch (Exception $e) {
                    $db->rollback();
                    echo json_encode(['success' => false, 'message' => 'Failed to update permissions: ' . $e->getMessage()]);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid data provided']);
            }
            break;
            
        case 'toggle_role_status':
            $roleId = (int)($_POST['role_id'] ?? 0);
            $status = (int)($_POST['status'] ?? 0);
            
            if ($roleId > 0 && $roleId != 1) { // Prevent disabling Super Admin role
                $result = $db->update(
                    "UPDATE roles SET is_active = ? WHERE role_id = ?",
                    [$status, $roleId]
                );
                
                if ($result) {
                    logAuditTrail($_SESSION['user_id'], 'role_status_changed', 'roles', $roleId, null, ['status' => $status]);
                    echo json_encode(['success' => true, 'message' => 'Role status updated successfully']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to update role status']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Cannot modify this role']);
            }
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

/**
 * Handle POST requests for role management
 */
function handleRolePostRequest() {
    global $db;
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create_role':
            $roleName = trim($_POST['role_name'] ?? '');
            $roleDescription = trim($_POST['role_description'] ?? '');
            
            if (empty($roleName)) {
                $_SESSION['error'] = 'Role name is required';
                break;
            }
            
            // Check if role name already exists
            $existing = $db->selectOne("SELECT role_id FROM roles WHERE role_name = ?", [$roleName]);
            if ($existing) {
                $_SESSION['error'] = 'Role name already exists';
                break;
            }
            
            $roleId = $db->insert(
                "INSERT INTO roles (role_name, role_description) VALUES (?, ?)",
                [$roleName, $roleDescription]
            );
            
            if ($roleId) {
                logAuditTrail($_SESSION['user_id'], 'role_created', 'roles', $roleId, null, ['role_name' => $roleName, 'role_description' => $roleDescription]);
                $_SESSION['success'] = 'Role created successfully';
            } else {
                $_SESSION['error'] = 'Failed to create role';
            }
            break;
            
        case 'update_role':
            $roleId = (int)($_POST['role_id'] ?? 0);
            $roleName = trim($_POST['role_name'] ?? '');
            $roleDescription = trim($_POST['role_description'] ?? '');
            
            if ($roleId <= 0 || empty($roleName)) {
                $_SESSION['error'] = 'Invalid role data';
                break;
            }
            
            // Prevent modifying Super Admin role name
            if ($roleId == 1) {
                $_SESSION['error'] = 'Cannot modify Super Admin role';
                break;
            }
            
            // Get current role data for audit
            $currentRole = $db->selectOne("SELECT * FROM roles WHERE role_id = ?", [$roleId]);
            
            $result = $db->update(
                "UPDATE roles SET role_name = ?, role_description = ? WHERE role_id = ?",
                [$roleName, $roleDescription, $roleId]
            );
            
            if ($result) {
                logAuditTrail($_SESSION['user_id'], 'role_updated', 'roles', $roleId, $currentRole, ['role_name' => $roleName, 'role_description' => $roleDescription]);
                $_SESSION['success'] = 'Role updated successfully';
            } else {
                $_SESSION['error'] = 'Failed to update role';
            }
            break;
            
        case 'delete_role':
            $roleId = (int)($_POST['role_id'] ?? 0);
            
            if ($roleId <= 0 || $roleId <= 3) { // Prevent deleting system roles (Super Admin, Admin, Guest)
                $_SESSION['error'] = 'Cannot delete system roles';
                break;
            }
            
            // Check if role has users
            $userCount = $db->selectOne("SELECT COUNT(*) as count FROM users WHERE role_id = ?", [$roleId]);
            if ($userCount['count'] > 0) {
                $_SESSION['error'] = 'Cannot delete role with assigned users';
                break;
            }
            
            // Get role data for audit
            $roleData = $db->selectOne("SELECT * FROM roles WHERE role_id = ?", [$roleId]);
            
            $result = $db->delete("DELETE FROM roles WHERE role_id = ?", [$roleId]);
            
            if ($result) {
                logAuditTrail($_SESSION['user_id'], 'role_deleted', 'roles', $roleId, $roleData, null);
                $_SESSION['success'] = 'Role deleted successfully';
            } else {
                $_SESSION['error'] = 'Failed to delete role';
            }
            break;
    }
    
    // Redirect to prevent form resubmission
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

include '../includes/header.php';
?>

<?php include 'roles_interface.php'; ?>

<script>
// Role Management JavaScript
let currentRoleId = null;

// Initialize dropdowns when page loads
document.addEventListener('DOMContentLoaded', function() {
    // Force initialize all dropdowns
    const dropdownElementList = [].slice.call(document.querySelectorAll('.dropdown-toggle'));
    const dropdownList = dropdownElementList.map(function (dropdownToggleEl) {
        return new bootstrap.Dropdown(dropdownToggleEl, {
            boundary: 'viewport',
            display: 'dynamic'
        });
    });
    
    // Add click event listeners to dropdown toggles
    dropdownElementList.forEach(function(dropdown) {
        dropdown.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            // Close other dropdowns
            dropdownElementList.forEach(function(otherDropdown) {
                if (otherDropdown !== dropdown) {
                    const bsDropdown = bootstrap.Dropdown.getInstance(otherDropdown);
                    if (bsDropdown) {
                        bsDropdown.hide();
                    }
                }
            });
            
            // Toggle current dropdown
            const bsDropdown = bootstrap.Dropdown.getInstance(dropdown) || new bootstrap.Dropdown(dropdown);
            bsDropdown.toggle();
        });
    });
});

/**
 * Edit role function
 */
function editRole(roleId) {
    // Find role data from the page
    const roleCard = document.querySelector(`[onclick*="editRole(${roleId})"]`).closest('.card');
    const roleName = roleCard.querySelector('.card-title').textContent.trim().replace(/^.*?\s/, '');
    const roleDescription = roleCard.querySelector('.card-text').textContent.trim();
    
    // Populate edit modal
    document.getElementById('edit_role_id').value = roleId;
    document.getElementById('edit_role_name').value = roleName;
    document.getElementById('edit_role_description').value = roleDescription === 'No description provided' ? '' : roleDescription;
    
    // Show modal
    new bootstrap.Modal(document.getElementById('editRoleModal')).show();
}

/**
 * Manage permissions function
 */
function managePermissions(roleId, roleName) {
    currentRoleId = roleId;
    document.getElementById('permissions_role_name').textContent = roleName;
    
    // Show modal and loading state
    const modal = new bootstrap.Modal(document.getElementById('permissionsModal'));
    modal.show();
    
    document.getElementById('permissions_loading').style.display = 'block';
    document.getElementById('permissions_content').style.display = 'none';
    
    // Load permissions via AJAX
    fetch(`?action=get_role_permissions&role_id=${roleId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                displayPermissions(data.permissions);
            } else {
                showAlert('error', data.message || 'Failed to load permissions');
                modal.hide();
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('error', 'Failed to load permissions');
            modal.hide();
        })
        .finally(() => {
            document.getElementById('permissions_loading').style.display = 'none';
            document.getElementById('permissions_content').style.display = 'block';
        });
}

/**
 * Display permissions in modal
 */
function displayPermissions(permissions) {
    const container = document.getElementById('permissions_list');
    container.innerHTML = '';
    
    // Group permissions by module
    const modules = {};
    permissions.forEach(permission => {
        const module = permission.module_name || 'general';
        if (!modules[module]) {
            modules[module] = [];
        }
        modules[module].push(permission);
    });
    
    // Create module cards
    Object.keys(modules).forEach(module => {
        const moduleCard = document.createElement('div');
        moduleCard.className = 'col-md-6 mb-3';
        
        const modulePermissions = modules[module];
        const checkedCount = modulePermissions.filter(p => p.has_permission == 1).length;
        
        moduleCard.innerHTML = `
            <div class="card border-light">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 text-capitalize">
                        <i class="fas fa-${getModuleIcon(module)}"></i> ${module.charAt(0).toUpperCase() + module.slice(1)}
                    </h6>
                    <div class="form-check">
                        <input class="form-check-input module-toggle" type="checkbox" 
                               id="module_${module}" data-module="${module}"
                               ${checkedCount === modulePermissions.length ? 'checked' : ''}>
                        <label class="form-check-label" for="module_${module}">
                            <small>All (${checkedCount}/${modulePermissions.length})</small>
                        </label>
                    </div>
                </div>
                <div class="card-body p-2">
                    ${modulePermissions.map(permission => `
                        <div class="form-check mb-2">
                            <input class="form-check-input permission-check" type="checkbox" 
                                   value="${permission.permission_id}" 
                                   id="perm_${permission.permission_id}"
                                   data-module="${module}"
                                   ${permission.has_permission == 1 ? 'checked' : ''}>
                            <label class="form-check-label" for="perm_${permission.permission_id}">
                                <strong>${permission.permission_name.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}</strong>
                                <br><small class="text-muted">${permission.permission_description || ''}</small>
                            </label>
                        </div>
                    `).join('')}
                </div>
            </div>
        `;
        
        container.appendChild(moduleCard);
    });
    
    // Add event listeners for module toggles
    document.querySelectorAll('.module-toggle').forEach(toggle => {
        toggle.addEventListener('change', function() {
            const module = this.dataset.module;
            const checked = this.checked;
            
            document.querySelectorAll(`input[data-module="${module}"].permission-check`).forEach(checkbox => {
                checkbox.checked = checked;
            });
        });
    });
    
    // Add event listeners for individual permission checkboxes
    document.querySelectorAll('.permission-check').forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            const module = this.dataset.module;
            const moduleCheckboxes = document.querySelectorAll(`input[data-module="${module}"].permission-check`);
            const checkedBoxes = document.querySelectorAll(`input[data-module="${module}"].permission-check:checked`);
            const moduleToggle = document.querySelector(`input[data-module="${module}"].module-toggle`);
            
            if (checkedBoxes.length === moduleCheckboxes.length) {
                moduleToggle.checked = true;
                moduleToggle.indeterminate = false;
            } else if (checkedBoxes.length === 0) {
                moduleToggle.checked = false;
                moduleToggle.indeterminate = false;
            } else {
                moduleToggle.checked = false;
                moduleToggle.indeterminate = true;
            }
            
            // Update count in module header
            const label = moduleToggle.nextElementSibling.querySelector('small');
            label.textContent = `All (${checkedBoxes.length}/${moduleCheckboxes.length})`;
        });
    });
}

/**
 * Save permissions
 */
function savePermissions() {
    if (!currentRoleId) return;
    
    const checkedPermissions = Array.from(document.querySelectorAll('.permission-check:checked'))
        .map(checkbox => checkbox.value);
    
    const formData = new FormData();
    formData.append('action', 'update_role_permissions');
    formData.append('role_id', currentRoleId);
    checkedPermissions.forEach(permId => {
        formData.append('permissions[]', permId);
    });
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('success', data.message);
            bootstrap.Modal.getInstance(document.getElementById('permissionsModal')).hide();
            // Reload page to update permission counts
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert('error', data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('error', 'Failed to save permissions');
    });
}

/**
 * Toggle role status
 */
function toggleRoleStatus(roleId, newStatus) {
    const action = newStatus ? 'activate' : 'deactivate';
    
    if (!confirm(`Are you sure you want to ${action} this role?`)) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'toggle_role_status');
    formData.append('role_id', roleId);
    formData.append('status', newStatus);
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('success', data.message);
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert('error', data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('error', 'Failed to update role status');
    });
}

/**
 * Delete role
 */
function deleteRole(roleId, roleName) {
    if (!confirm(`Are you sure you want to delete the role "${roleName}"? This action cannot be undone.`)) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'delete_role');
    formData.append('role_id', roleId);
    
    fetch('', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert('success', data.message);
            setTimeout(() => location.reload(), 1000);
        } else {
            showAlert('error', data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('error', 'Failed to delete role');
    });
}

/**
 * Show alert message
 */
function showAlert(type, message) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show`;
    alertDiv.innerHTML = `
        <i class="fas fa-${type === 'error' ? 'exclamation-circle' : 'check-circle'}"></i> ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    const container = document.querySelector('.container-fluid');
    container.insertBefore(alertDiv, container.firstChild.nextSibling);
    
    // Auto-dismiss after 5 seconds
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, 5000);
}

/**
 * Get module icon helper function
 */
function getModuleIcon(module) {
    const icons = {
        'users': 'users',
        'roles': 'user-shield',
        'students': 'graduation-cap',
        'teachers': 'chalkboard-teacher',
        'academics': 'book',
        'finance': 'dollar-sign',
        'library': 'book-open',
        'reports': 'chart-bar',
        'settings': 'cog',
        'logs': 'history',
        'general': 'cogs'
    };
    
    return icons[module] || 'cog';
}
</script>

<?php include '../includes/footer.php'; ?>