<!-- Role Management Interface -->
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="fas fa-user-shield"></i> Role & Permission Management
                </h1>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createRoleModal">
                    <i class="fas fa-plus"></i> Create New Role
                </button>
            </div>

            <!-- Alert Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <!-- Roles Overview Cards -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">Roles Overview</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th>Permissions</th>
                                    <th>Users</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($roles as $role): ?>
                                    <tr class="<?= $role['is_active'] ? 'table-success' : 'table-secondary' ?>">
                                        <td>
                                            <i class="fas fa-<?= getRoleIcon($role['role_name']) ?>"></i>
                                            <?= htmlspecialchars($role['role_name']) ?>
                                        </td>
                                        <td><?= htmlspecialchars($role['role_description'] ?: 'No description provided') ?></td>
                                        <td class="text-primary">><?= $role['permission_count'] ?></td>
                                        <td class="text-info">><?= $role['user_count'] ?></td>
                                        <td>
                                            <span class="badge bg-<?= $role['is_active'] ? 'success' : 'secondary' ?>">
                                                <?= $role['is_active'] ? 'Active' : 'Inactive' ?>
                                            </span>
                                            <?php if ($role['role_id'] <= 3): ?>
                                                <span class="badge bg-warning">System Role</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="dropdownMenuButton<?= $role['role_id'] ?>">
                                                    <i class="fas fa-cog"></i> Setup
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow">
                                                    <li><a class="dropdown-item" href="#" onclick="editRole(<?= $role['role_id'] ?>)">
                                                        <i class="fas fa-edit"></i> Edit Role
                                                    </a></li>
                                                    <li><a class="dropdown-item" href="#" onclick="managePermissions(<?= $role['role_id'] ?>, '<?= htmlspecialchars($role['role_name']) ?>')">
                                                        <i class="fas fa-key"></i> Manage Permissions
                                                    </a></li>
                                                    <?php if ($role['role_id'] > 3): ?>
                                                        <li><hr class="dropdown-divider"></li>
                                                        <li><a class="dropdown-item" href="#" onclick="toggleRoleStatus(<?= $role['role_id'] ?>, <?= $role['is_active'] ? 0 : 1 ?>)">
                                                            <i class="fas fa-<?= $role['is_active'] ? 'ban' : 'check' ?>"></i>
                                                            <?= $role['is_active'] ? 'Deactivate' : 'Activate' ?>
                                                        </a></li>
                                                    <?php endif; ?>
                                                    <?php if ($role['role_id'] > 3 && $role['user_count'] == 0): ?>
                                                        <li><a class="dropdown-item text-danger" href="#" onclick="deleteRole(<?= $role['role_id'] ?>, '<?= htmlspecialchars($role['role_name']) ?>')">
                                                            <i class="fas fa-trash"></i> Delete Role
                                                        </a></li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Permissions Overview -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-key"></i> System Permissions Overview
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php foreach ($permissionsByModule as $module => $modulePermissions): ?>
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div class="card border-light">
                                    <div class="card-header bg-light">
                                        <h6 class="card-title mb-0 text-capitalize">
                                            <i class="fas fa-<?= getModuleIcon($module) ?>"></i>
                                            <?= ucfirst($module) ?> Module
                                        </h6>
                                    </div>
                                    <div class="card-body p-2">
                                        <?php foreach ($modulePermissions as $permission): ?>
                                            <div class="d-flex justify-content-between align-items-center py-1">
                                                <small class="text-muted"><?= htmlspecialchars($permission['permission_description']) ?></small>
                                                <code class="small"><?= htmlspecialchars($permission['permission_name']) ?></code>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create Role Modal -->
<div class="modal fade" id="createRoleModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-plus"></i> Create New Role
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="create_role">
                    
                    <div class="mb-3">
                        <label for="role_name" class="form-label">Role Name *</label>
                        <input type="text" class="form-control" id="role_name" name="role_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="role_description" class="form-label">Description</label>
                        <textarea class="form-control" id="role_description" name="role_description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Create Role
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Role Modal -->
<div class="modal fade" id="editRoleModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-edit"></i> Edit Role
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_role">
                    <input type="hidden" name="role_id" id="edit_role_id">
                    
                    <div class="mb-3">
                        <label for="edit_role_name" class="form-label">Role Name *</label>
                        <input type="text" class="form-control" id="edit_role_name" name="role_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="edit_role_description" class="form-label">Description</label>
                        <textarea class="form-control" id="edit_role_description" name="role_description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Role
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Manage Permissions Modal -->
<div class="modal fade" id="permissionsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-key"></i> Manage Permissions: <span id="permissions_role_name"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="permissions_loading" class="text-center py-4">
                    <div class="spinner-border" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading permissions...</p>
                </div>
                <div id="permissions_content" style="display: none;">
                    <div class="row" id="permissions_list">
                        <!-- Permissions will be loaded here -->
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="savePermissions()">
                    <i class="fas fa-save"></i> Save Permissions
                </button>
            </div>
        </div>
    </div>
</div>

<?php
/**
 * Helper function to get role icon
 */
function getRoleIcon($roleName) {
    $icons = [
        'Super Admin' => 'crown',
        'Admin' => 'user-shield',
        'Guest' => 'user',
        'Student' => 'graduation-cap',
        'Teacher' => 'chalkboard-teacher',
        'Parent' => 'users',
        'Accountant' => 'calculator',
        'Librarian' => 'book'
    ];
    
    return $icons[$roleName] ?? 'user-tag';
}

/**
 * Helper function to get module icon
 */
function getModuleIcon($module) {
    $icons = [
        'users' => 'users',
        'roles' => 'user-shield',
        'students' => 'graduation-cap',
        'teachers' => 'chalkboard-teacher',
        'academics' => 'book',
        'finance' => 'dollar-sign',
        'library' => 'book-open',
        'reports' => 'chart-bar',
        'settings' => 'cog',
        'logs' => 'history',
        'general' => 'cogs'
    ];
    
    return $icons[$module] ?? 'cog';
}
?>