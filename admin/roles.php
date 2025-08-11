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
            
        case 'delete_role':
            $roleId = (int)($_POST['role_id'] ?? 0);
            
            // Basic validation
            if ($roleId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid role ID']);
                break;
            }
            
            // Prevent deleting system roles (Super Admin, Admin, Guest)
            if ($roleId <= 3) {
                echo json_encode(['success' => false, 'message' => 'System roles cannot be deleted']);
                break;
            }
            
            // Get role data for validation and audit
            $roleData = $db->selectOne("SELECT * FROM roles WHERE role_id = ?", [$roleId]);
            if (!$roleData) {
                echo json_encode(['success' => false, 'message' => 'Role not found']);
                break;
            }
            
            // Check if role has users assigned
            $userCount = $db->selectOne("SELECT COUNT(*) as count FROM users WHERE role_id = ?", [$roleId]);
            if ($userCount && $userCount['count'] > 0) {
                echo json_encode(['success' => false, 'message' => 'Cannot delete role "' . htmlspecialchars($roleData['role_name']) . '" because it has ' . $userCount['count'] . ' user(s) assigned to it']);
                break;
            }
            
            try {
                $db->beginTransaction();
                
                // First, remove all permissions associated with this role
                $db->delete("DELETE FROM role_permissions WHERE role_id = ?", [$roleId]);
                
                // Then delete the role itself
                $result = $db->delete("DELETE FROM roles WHERE role_id = ?", [$roleId]);
                
                if ($result) {
                    $db->commit();
                    logAuditTrail($_SESSION['user_id'], 'role_deleted', 'roles', $roleId, $roleData, null);
                    echo json_encode(['success' => true, 'message' => 'Role "' . htmlspecialchars($roleData['role_name']) . '" deleted successfully']);
                } else {
                    $db->rollback();
                    echo json_encode(['success' => false, 'message' => 'Failed to delete role. Please try again.']);
                }
            } catch (Exception $e) {
                $db->rollback();
                error_log('Role deletion error: ' . $e->getMessage());
                echo json_encode(['success' => false, 'message' => 'An error occurred while deleting the role. Please try again.']);
            }
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

/**
 * Validate role data
 */
function validateRoleData($roleName, $roleDescription) {
    $errors = [];
    
    // Validate role name
    if (empty($roleName)) {
        $errors[] = 'Role name is required';
    } elseif (strlen($roleName) < 2) {
        $errors[] = 'Role name must be at least 2 characters long';
    } elseif (strlen($roleName) > 50) {
        $errors[] = 'Role name must not exceed 50 characters';
    } elseif (!preg_match('/^[a-zA-Z0-9\s\-_]+$/', $roleName)) {
        $errors[] = 'Role name can only contain letters, numbers, spaces, hyphens, and underscores';
    }
    
    // Validate role description
    if (strlen($roleDescription) > 255) {
        $errors[] = 'Role description must not exceed 255 characters';
    }
    
    // Check for reserved role names
    $reservedNames = ['admin', 'administrator', 'root', 'system', 'guest', 'user'];
    if (in_array(strtolower($roleName), $reservedNames)) {
        $errors[] = 'This role name is reserved and cannot be used';
    }
    
    return [
        'valid' => empty($errors),
        'message' => empty($errors) ? '' : implode('. ', $errors)
    ];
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
            
            // Comprehensive validation
            $validation = validateRoleData($roleName, $roleDescription);
            if (!$validation['valid']) {
                $_SESSION['error'] = $validation['message'];
                break;
            }
            
            // Check if role name already exists (case-insensitive)
            $existing = $db->selectOne("SELECT role_id FROM roles WHERE LOWER(role_name) = LOWER(?)", [$roleName]);
            if ($existing) {
                $_SESSION['error'] = 'A role with this name already exists';
                break;
            }
            
            try {
                $db->beginTransaction();
                
                $roleId = $db->insert(
                    "INSERT INTO roles (role_name, role_description, created_at) VALUES (?, ?, NOW())",
                    [$roleName, $roleDescription]
                );
                
                if ($roleId) {
                    $db->commit();
                    logAuditTrail($_SESSION['user_id'], 'role_created', 'roles', $roleId, null, [
                        'role_name' => $roleName, 
                        'role_description' => $roleDescription
                    ]);
                    $_SESSION['success'] = 'Role "' . htmlspecialchars($roleName) . '" created successfully';
                } else {
                    $db->rollback();
                    $_SESSION['error'] = 'Failed to create role. Please try again.';
                }
            } catch (Exception $e) {
                $db->rollback();
                error_log('Role creation error: ' . $e->getMessage());
                $_SESSION['error'] = 'An error occurred while creating the role. Please try again.';
            }
            break;
            
        case 'update_role':
            $roleId = (int)($_POST['role_id'] ?? 0);
            $roleName = trim($_POST['role_name'] ?? '');
            $roleDescription = trim($_POST['role_description'] ?? '');
            
            // Basic validation
            if ($roleId <= 0) {
                $_SESSION['error'] = 'Invalid role ID';
                break;
            }
            
            // Comprehensive validation
            $validation = validateRoleData($roleName, $roleDescription);
            if (!$validation['valid']) {
                $_SESSION['error'] = $validation['message'];
                break;
            }
            
            // Prevent modifying Super Admin role
            if ($roleId == 1) {
                $_SESSION['error'] = 'Super Admin role cannot be modified';
                break;
            }
            
            // Get current role data for audit and validation
            $currentRole = $db->selectOne("SELECT * FROM roles WHERE role_id = ?", [$roleId]);
            if (!$currentRole) {
                $_SESSION['error'] = 'Role not found';
                break;
            }
            
            // Check if role name already exists (excluding current role, case-insensitive)
            $existing = $db->selectOne(
                "SELECT role_id FROM roles WHERE LOWER(role_name) = LOWER(?) AND role_id != ?", 
                [$roleName, $roleId]
            );
            if ($existing) {
                $_SESSION['error'] = 'A role with this name already exists';
                break;
            }
            
            try {
                $db->beginTransaction();
                
                $result = $db->update(
                    "UPDATE roles SET role_name = ?, role_description = ?, updated_at = NOW() WHERE role_id = ?",
                    [$roleName, $roleDescription, $roleId]
                );
                
                if ($result) {
                    $db->commit();
                    logAuditTrail($_SESSION['user_id'], 'role_updated', 'roles', $roleId, $currentRole, [
                        'role_name' => $roleName, 
                        'role_description' => $roleDescription
                    ]);
                    $_SESSION['success'] = 'Role "' . htmlspecialchars($roleName) . '" updated successfully';
                } else {
                    $db->rollback();
                    $_SESSION['error'] = 'No changes were made to the role';
                }
            } catch (Exception $e) {
                $db->rollback();
                error_log('Role update error: ' . $e->getMessage());
                $_SESSION['error'] = 'An error occurred while updating the role. Please try again.';
            }
            break;
            
        case 'delete_role':
            $roleId = (int)($_POST['role_id'] ?? 0);
            
            // Basic validation
            if ($roleId <= 0) {
                $_SESSION['error'] = 'Invalid role ID';
                break;
            }
            
            // Prevent deleting system roles (Super Admin, Admin, Guest)
            if ($roleId <= 3) {
                $_SESSION['error'] = 'System roles cannot be deleted';
                break;
            }
            
            // Get role data for validation and audit
            $roleData = $db->selectOne("SELECT * FROM roles WHERE role_id = ?", [$roleId]);
            if (!$roleData) {
                $_SESSION['error'] = 'Role not found';
                break;
            }
            
            // Check if role has users assigned
            $userCount = $db->selectOne("SELECT COUNT(*) as count FROM users WHERE role_id = ?", [$roleId]);
            if ($userCount && $userCount['count'] > 0) {
                $_SESSION['error'] = 'Cannot delete role "' . htmlspecialchars($roleData['role_name']) . '" because it has ' . $userCount['count'] . ' user(s) assigned to it';
                break;
            }
            
            try {
                $db->beginTransaction();
                
                // First, remove all permissions associated with this role
                $db->delete("DELETE FROM role_permissions WHERE role_id = ?", [$roleId]);
                
                // Then delete the role itself
                $result = $db->delete("DELETE FROM roles WHERE role_id = ?", [$roleId]);
                
                if ($result) {
                    $db->commit();
                    logAuditTrail($_SESSION['user_id'], 'role_deleted', 'roles', $roleId, $roleData, null);
                    $_SESSION['success'] = 'Role "' . htmlspecialchars($roleData['role_name']) . '" deleted successfully';
                } else {
                    $db->rollback();
                    $_SESSION['error'] = 'Failed to delete role. Please try again.';
                }
            } catch (Exception $e) {
                $db->rollback();
                error_log('Role deletion error: ' . $e->getMessage());
                $_SESSION['error'] = 'An error occurred while deleting the role. Please try again.';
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

// Initialize form validation when page loads
$(document).ready(function() {
    // Add form validation to create role form
    const createForm = document.querySelector('#createRoleModal form');
    if (createForm) {
        createForm.addEventListener('submit', function(e) {
            if (!validateRoleForm(this, 'create')) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // Add form validation to edit role form
    const editForm = document.querySelector('#editRoleModal form');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            if (!validateRoleForm(this, 'edit')) {
                e.preventDefault();
                return false;
            }
        });
    }
    
    // Add real-time validation for role name fields
    const roleNameFields = document.querySelectorAll('input[name="role_name"]');
    roleNameFields.forEach(field => {
        field.addEventListener('input', function() {
            // Clear previous validation state
            this.classList.remove('is-invalid', 'is-valid');
            const feedback = this.parentNode.querySelector('.invalid-feedback');
            if (feedback) feedback.remove();
            
            // Validate on input
            const value = this.value.trim();
            if (value.length > 0) {
                if (value.length < 2) {
                    showFieldError(this, 'Role name must be at least 2 characters');
                } else if (value.length > 50) {
                    showFieldError(this, 'Role name must not exceed 50 characters');
                } else if (!/^[a-zA-Z0-9\s\-_]+$/.test(value)) {
                    showFieldError(this, 'Role name can only contain letters, numbers, spaces, hyphens, and underscores');
                } else {
                    this.classList.add('is-valid');
                }
            }
        });
    });
    
    // Add character counter for description fields
    const descriptionFields = document.querySelectorAll('textarea[name="role_description"]');
    descriptionFields.forEach(field => {
        const maxLength = 255;
        
        // Create character counter
        const counter = document.createElement('small');
        counter.className = 'form-text text-muted';
        counter.textContent = `0/${maxLength} characters`;
        field.parentNode.appendChild(counter);
        
        field.addEventListener('input', function() {
            const length = this.value.length;
            counter.textContent = `${length}/${maxLength} characters`;
            
            // Clear previous validation state
            this.classList.remove('is-invalid', 'is-valid');
            const feedback = this.parentNode.querySelector('.invalid-feedback');
            if (feedback) feedback.remove();
            
            if (length > maxLength) {
                showFieldError(this, 'Description must not exceed 255 characters');
                counter.className = 'form-text text-danger';
            } else {
                counter.className = 'form-text text-muted';
                if (length > 0) {
                    this.classList.add('is-valid');
                }
            }
        });
    });
});

/**
 * Edit role function
 */
function editRole(roleId) {
    try {
        // Find role data from the table row
        const roleRow = document.querySelector(`[onclick*="editRole(${roleId})"]`).closest('tr');
        if (!roleRow) {
            showAlert('error', 'Role data not found');
            return;
        }
        
        const cells = roleRow.querySelectorAll('td');
        if (cells.length < 2) {
            showAlert('error', 'Invalid role data structure');
            return;
        }
        
        // Extract role name (remove icon)
        const roleNameCell = cells[0];
        const roleName = roleNameCell.textContent.trim().replace(/^.*?\s+/, '');
        
        // Extract role description
        const roleDescription = cells[1].textContent.trim();
        
        // Validate role data
        if (!roleName) {
            showAlert('error', 'Role name is required');
            return;
        }
        
        // Check if this is a system role that cannot be edited
        if (roleId <= 3 && roleId == 1) {
            showAlert('error', 'Super Admin role cannot be modified');
            return;
        }
        
        // Populate edit modal
        document.getElementById('edit_role_id').value = roleId;
        document.getElementById('edit_role_name').value = roleName;
        document.getElementById('edit_role_description').value = roleDescription === 'No description provided' ? '' : roleDescription;
        
        // Add validation to the form
        const form = document.querySelector('#editRoleModal form');
        form.onsubmit = function(e) {
            return validateRoleForm(this, 'edit');
        };
        
        // Show modal
        new bootstrap.Modal(document.getElementById('editRoleModal')).show();
        
    } catch (error) {
        console.error('Error in editRole:', error);
        showAlert('error', 'Failed to load role data for editing');
    }
}

/**
 * Form validation function
 */
function validateRoleForm(form, type) {
    const roleName = form.querySelector('[name="role_name"]').value.trim();
    const roleDescription = form.querySelector('[name="role_description"]').value.trim();
    
    // Clear previous errors
    form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    form.querySelectorAll('.invalid-feedback').forEach(el => el.remove());
    
    let isValid = true;
    
    // Validate role name
    if (!roleName) {
        showFieldError(form.querySelector('[name="role_name"]'), 'Role name is required');
        isValid = false;
    } else if (roleName.length < 2) {
        showFieldError(form.querySelector('[name="role_name"]'), 'Role name must be at least 2 characters');
        isValid = false;
    } else if (roleName.length > 50) {
        showFieldError(form.querySelector('[name="role_name"]'), 'Role name must not exceed 50 characters');
        isValid = false;
    } else if (!/^[a-zA-Z0-9\s\-_]+$/.test(roleName)) {
        showFieldError(form.querySelector('[name="role_name"]'), 'Role name can only contain letters, numbers, spaces, hyphens, and underscores');
        isValid = false;
    }
    
    // Validate description length
    if (roleDescription.length > 255) {
        showFieldError(form.querySelector('[name="role_description"]'), 'Description must not exceed 255 characters');
        isValid = false;
    }
    
    return isValid;
}

/**
 * Show field error function
 */
function showFieldError(field, message) {
    field.classList.add('is-invalid');
    const feedback = document.createElement('div');
    feedback.className = 'invalid-feedback';
    feedback.textContent = message;
    field.parentNode.appendChild(feedback);
}

/**
 * Manage permissions function
 */
function managePermissions(roleId, roleName) {
    try {
        // Validate inputs
        if (!roleId || !roleName) {
            showAlert('error', 'Invalid role data');
            return;
        }
        
        // Check if this is a system role that cannot be modified
        if (roleId == 1) {
            showAlert('error', 'Super Admin permissions cannot be modified');
            return;
        }
        
        currentRoleId = roleId;
        document.getElementById('permissions_role_name').textContent = roleName;
        
        // Show modal and loading state
        const modal = new bootstrap.Modal(document.getElementById('permissionsModal'));
        modal.show();
        
        document.getElementById('permissions_loading').style.display = 'block';
        document.getElementById('permissions_content').style.display = 'none';
        
        // Load permissions via AJAX with timeout
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 10000); // 10 second timeout
        
        fetch(`?action=get_role_permissions&role_id=${encodeURIComponent(roleId)}`, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: controller.signal
        })
            .then(response => {
                clearTimeout(timeoutId);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    displayPermissions(data.permissions);
                } else {
                    throw new Error(data.message || 'Failed to load permissions');
                }
            })
            .catch(error => {
                console.error('Error loading permissions:', error);
                if (error.name === 'AbortError') {
                    showAlert('error', 'Request timed out. Please try again.');
                } else {
                    showAlert('error', error.message || 'Failed to load permissions');
                }
                modal.hide();
            })
            .finally(() => {
                document.getElementById('permissions_loading').style.display = 'none';
                document.getElementById('permissions_content').style.display = 'block';
            });
            
    } catch (error) {
        console.error('Error in managePermissions:', error);
        showAlert('error', 'Failed to initialize permissions management');
    }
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
    try {
        // Validate current role ID
        if (!currentRoleId) {
            showAlert('error', 'No role selected for permission update');
            return;
        }
        
        // Check if this is a system role that cannot be modified
        if (currentRoleId == 1) {
            showAlert('error', 'Super Admin permissions cannot be modified');
            return;
        }
        
        const checkedPermissions = Array.from(document.querySelectorAll('.permission-check:checked'))
            .map(checkbox => checkbox.value);
        
        // Validate permissions data
        if (checkedPermissions.length === 0) {
            if (!confirm('No permissions selected. This will remove all permissions from this role. Are you sure?')) {
                return;
            }
        }
        
        // Show loading state
        const saveBtn = document.querySelector('#permissionsModal .btn-primary');
        const originalText = saveBtn.innerHTML;
        saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
        saveBtn.disabled = true;
        
        // Disable all checkboxes during save
        document.querySelectorAll('#permissions_list input[type="checkbox"]').forEach(cb => {
            cb.disabled = true;
        });
        
        const formData = new FormData();
        formData.append('action', 'update_role_permissions');
        formData.append('role_id', currentRoleId);
        checkedPermissions.forEach(permId => {
            formData.append('permissions[]', permId);
        });
        
        // Create request with timeout
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 15000); // 15 second timeout
        
        fetch('', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': '<?php echo generateCSRFToken(); ?>'
            },
            body: formData,
            signal: controller.signal
        })
        .then(response => {
            clearTimeout(timeoutId);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                showAlert('success', data.message);
                bootstrap.Modal.getInstance(document.getElementById('permissionsModal')).hide();
                
                // Update the permissions count in the table
                updatePermissionsCount(currentRoleId, checkedPermissions.length);
                
                // Optional: Refresh after a delay to show updated data
                setTimeout(() => {
                    if (confirm('Permissions updated successfully. Refresh page to see all changes?')) {
                        location.reload();
                    }
                }, 1500);
            } else {
                throw new Error(data.message || 'Failed to update permissions');
            }
        })
        .catch(error => {
            console.error('Error saving permissions:', error);
            if (error.name === 'AbortError') {
                showAlert('error', 'Save operation timed out. Please try again.');
            } else {
                showAlert('error', error.message || 'Failed to save permissions');
            }
        })
        .finally(() => {
            // Restore button state
            saveBtn.innerHTML = originalText;
            saveBtn.disabled = false;
            
            // Re-enable all checkboxes
            document.querySelectorAll('#permissions_list input[type="checkbox"]').forEach(cb => {
                cb.disabled = false;
            });
        });
        
    } catch (error) {
        console.error('Error in savePermissions:', error);
        showAlert('error', 'Failed to save permissions');
    }
}

/**
 * Update permissions count in table
 */
function updatePermissionsCount(roleId, count) {
    try {
        const roleRow = document.querySelector(`[onclick*="editRole(${roleId})"]`).closest('tr');
        if (roleRow) {
            const permissionsCell = roleRow.cells[2]; // Permissions column
            if (permissionsCell) {
                permissionsCell.innerHTML = `<span class="badge bg-info">${count}</span>`;
            }
        }
    } catch (error) {
        console.error('Error updating permissions count:', error);
    }
}

/**
 * Toggle role status
 */
function toggleRoleStatus(roleId, newStatus) {
    try {
        // Validate inputs
        if (!roleId) {
            showAlert('error', 'Invalid role ID');
            return;
        }
        
        // Check if this is Super Admin role
        if (roleId == 1) {
            showAlert('error', 'Super Admin role status cannot be changed');
            return;
        }
        
        const action = newStatus ? 'activate' : 'deactivate';
        
        if (!confirm(`Are you sure you want to ${action} this role?`)) {
            return;
        }
        
        // Show loading state
        const toggleBtn = document.querySelector(`[onclick*="toggleRoleStatus(${roleId})"]`);
        let originalText = '';
        if (toggleBtn) {
            originalText = toggleBtn.innerHTML;
            toggleBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            toggleBtn.disabled = true;
        }
        
        const formData = new FormData();
        formData.append('action', 'toggle_role_status');
        formData.append('role_id', roleId);
        formData.append('status', newStatus);
        
        // Create request with timeout
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 10000);
        
        fetch('', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': '<?php echo generateCSRFToken(); ?>'
            },
            body: formData,
            signal: controller.signal
        })
        .then(response => {
            clearTimeout(timeoutId);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                showAlert('success', data.message);
                setTimeout(() => location.reload(), 1000);
            } else {
                throw new Error(data.message || 'Failed to update role status');
            }
        })
        .catch(error => {
            console.error('Error toggling role status:', error);
            if (error.name === 'AbortError') {
                showAlert('error', 'Request timed out. Please try again.');
            } else {
                showAlert('error', error.message || 'Failed to update role status');
            }
        })
        .finally(() => {
            // Restore button state
            if (toggleBtn) {
                toggleBtn.innerHTML = originalText;
                toggleBtn.disabled = false;
            }
        });
        
    } catch (error) {
        console.error('Error in toggleRoleStatus:', error);
        showAlert('error', 'Failed to toggle role status');
    }
}

/**
 * Delete role
 */
function deleteRole(roleId, roleName) {
    try {
        // Validate inputs
        if (!roleId || !roleName) {
            showAlert('error', 'Invalid role data');
            return;
        }
        
        // Check if this is a system role
        if (roleId <= 3) {
            showAlert('error', 'System roles cannot be deleted');
            return;
        }
        
        // Show comprehensive confirmation dialog
        const confirmMessage = `Are you sure you want to delete the role "${roleName}"?\n\nThis action will:\n• Permanently remove the role\n• Remove all permissions associated with this role\n• Cannot be undone\n\nPlease confirm this action.`;
        
        if (!confirm(confirmMessage)) {
            return;
        }
        
        // Show loading state
        const deleteBtn = document.querySelector(`[onclick*="deleteRole(${roleId})"]`);
        let originalText = '';
        if (deleteBtn) {
            originalText = deleteBtn.innerHTML;
            deleteBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            deleteBtn.disabled = true;
        }
        
        const formData = new FormData();
        formData.append('action', 'delete_role');
        formData.append('role_id', roleId);
        
        // Create request with timeout
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 15000); // Longer timeout for delete
        
        fetch('', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': '<?php echo generateCSRFToken(); ?>'
            },
            body: formData,
            signal: controller.signal
        })
        .then(response => {
            clearTimeout(timeoutId);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                showAlert('success', data.message);
                setTimeout(() => location.reload(), 1500);
            } else {
                throw new Error(data.message || 'Failed to delete role');
            }
        })
        .catch(error => {
            console.error('Error deleting role:', error);
            if (error.name === 'AbortError') {
                showAlert('error', 'Delete operation timed out. Please try again.');
            } else {
                showAlert('error', error.message || 'Failed to delete role');
            }
        })
        .finally(() => {
            // Restore button state
            if (deleteBtn) {
                deleteBtn.innerHTML = originalText;
                deleteBtn.disabled = false;
            }
        });
        
    } catch (error) {
        console.error('Error in deleteRole:', error);
        showAlert('error', 'Failed to delete role');
    }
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