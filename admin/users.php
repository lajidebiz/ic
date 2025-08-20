<?php
session_start();

define('INCLUDED_FROM_PAGE', true);
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/middleware.php';

// Check if user is logged in and has permission
requireLogin();
requirePermission('user_management');

// Apply security headers and CSRF protection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfMiddleware();
    rateLimitMiddleware('user_management', 20, 300);
}

$db = new Database();
$currentUser = getCurrentUser();
$pageTitle = 'User Management';

// Handle AJAX requests
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    
    // Use method-specific action source to avoid GET overriding POST
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
    } else {
        $action = $_GET['action'] ?? '';
    }
    error_log('AJAX request: method=' . $_SERVER['REQUEST_METHOD'] . ' action=' . $action . ' POST_keys=' . implode(',', array_keys($_POST)));
    
    switch ($action) {
        case 'get_user':
            $userId = (int)($_GET['user_id'] ?? 0);
            $user = $db->selectOne("SELECT * FROM users WHERE user_id = ?", [$userId]);
            
            if ($user) {
                echo json_encode(['success' => true, 'data' => $user]);
            } else {
                echo json_encode(['success' => false, 'message' => 'User not found']);
            }
            exit;
            
        case 'add_user':
            $db->beginTransaction();
            try {
                $firstName = trim($_POST['first_name'] ?? '');
                $lastName = trim($_POST['last_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $roleId = (int)($_POST['role_id'] ?? 0);
                $password = $_POST['password'] ?? '';
                $username = trim($_POST['username'] ?? '');
                $status = $_POST['status'] ?? 'active';
                
                // Validation
                if (empty($firstName) || empty($lastName) || empty($email) || empty($password) || empty($username)) {
                    throw new Exception('All required fields must be filled');
                }
                
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Invalid email format');
                }
                
                // Check if email exists
                $existing = $db->selectOne("SELECT user_id FROM users WHERE email = ?", [$email]);
                if ($existing) {
                    throw new Exception('Email already exists');
                }
                
                // Check if username exists
                $existing = $db->selectOne("SELECT user_id FROM users WHERE username = ?", [$username]);
                if ($existing) {
                    throw new Exception('Username already exists');
                }
                
                // Check if phone exists (if provided)
                if (!empty($phone)) {
                    $existing = $db->selectOne("SELECT user_id FROM users WHERE phone = ?", [$phone]);
                    if ($existing) {
                        throw new Exception('Phone number already exists');
                    }
                }
                
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $isActive = ($status === 'active') ? 1 : 0;
                
                $result = $db->insert(
                    "INSERT INTO users (username, surname, other_name, email, phone, password_hash, role_id, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $username,
                        $lastName,
                        $firstName,
                        $email,
                        $phone,
                        $hashedPassword,
                        $roleId,
                        $isActive,
                        date('Y-m-d H:i:s'),
                        date('Y-m-d H:i:s')
                    ]
                );
                
                if ($result) {
                    // Log audit trail and activity within the transaction
                    logAuditTrail($_SESSION['user_id'] ?? null, 'user_created', 'users', $result, null, [
                        'username' => $username,
                        'email' => $email,
                        'phone' => $phone,
                        'role_id' => $roleId,
                        'is_active' => $isActive
                    ]);
                    logActivity($_SESSION['user_id'] ?? null, 'User created', "Created user {$username} (#{$result})");

                    $db->commit();
                    echo json_encode(['success' => true, 'message' => 'User added successfully']);
                } else {
                    throw new Exception('Failed to add user');
                }
                
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollback();
                }
                // Log failure
                try {
                    $attempted = [
                        'username' => $username ?? null,
                        'email' => $email ?? null,
                        'phone' => $phone ?? null,
                        'role_id' => $roleId ?? null
                    ];
                    logAuditTrail($_SESSION['user_id'] ?? null, 'user_create_failed', 'users', null, null, ['error' => $e->getMessage(), 'attempted' => $attempted]);
                    logActivity($_SESSION['user_id'] ?? null, 'User create failed', $e->getMessage());
                } catch (Throwable $t) { /* ignore logging errors */ }
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit;
            
        case 'edit_user':
            $db->beginTransaction();
            try {
                $userId = (int)($_POST['user_id'] ?? 0);
                $firstName = trim($_POST['first_name'] ?? '');
                $lastName = trim($_POST['last_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $roleId = (int)($_POST['role_id'] ?? 0);
                $username = trim($_POST['username'] ?? '');
                $status = $_POST['status'] ?? 'active';
                
                // Debug logging for password handling
                $rawPassword = $_POST['password'] ?? null;
                $passwordSet = isset($_POST['password']);
                $passwordEmpty = empty($rawPassword);
                $passwordTrimmed = $passwordSet ? trim((string)$rawPassword) : '';
                
                error_log("Edit User Debug - UserID: $userId");
                error_log("Password isset: " . ($passwordSet ? 'YES' : 'NO'));
                error_log("Password raw value: '" . ($rawPassword ?? 'null') . "'");
                error_log("Password empty check: " . ($passwordEmpty ? 'YES' : 'NO'));
                error_log("Password trimmed: '" . $passwordTrimmed . "'");
                error_log("Password will update: " . ($passwordSet && $passwordTrimmed !== '' ? 'YES' : 'NO'));
                
                if ($userId <= 0) {
                    throw new Exception('Invalid user ID');
                }
                
                // Validation
                if (empty($firstName) || empty($lastName) || empty($email) || empty($username)) {
                    throw new Exception('All required fields must be filled');
                }
                
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Invalid email format');
                }
                
                // Check if email exists for other users
                $existing = $db->selectOne("SELECT user_id FROM users WHERE email = ? AND user_id != ?", [$email, $userId]);
                if ($existing) {
                    throw new Exception('Email already exists');
                }
                
                // Check if username exists for other users
                $existing = $db->selectOne("SELECT user_id FROM users WHERE username = ? AND user_id != ?", [$username, $userId]);
                if ($existing) {
                    throw new Exception('Username already exists');
                }
                
                // Check if phone exists for other users (if provided)
                if (!empty($phone)) {
                    $existing = $db->selectOne("SELECT user_id FROM users WHERE phone = ? AND user_id != ?", [$phone, $userId]);
                    if ($existing) {
                        throw new Exception('Phone number already exists');
                    }
                }
                
                // Capture old values for audit
                $oldUser = $db->selectOne("SELECT username, email, phone, role_id, is_active FROM users WHERE user_id = ?", [$userId]);
                
                $isActive = ($status === 'active') ? 1 : 0;
                
                // Build SQL update query compatible with Database::update
                $setParts = [
                    'username = ?',
                    'surname = ?',
                    'other_name = ?',
                    'email = ?',
                    'phone = ?',
                    'role_id = ?',
                    'is_active = ?',
                    'updated_at = ?'
                ];
                $params = [
                    $username,
                    $lastName,
                    $firstName,
                    $email,
                    $phone,
                    $roleId,
                    $isActive,
                    date('Y-m-d H:i:s')
                ];
                
                // Update password if provided (trim and check non-empty)
                if (isset($_POST['password'])) {
                    $newPassword = trim((string)$_POST['password']);
                    if ($newPassword !== '') {
                        $setParts[] = 'password_hash = ?';
                        $params[] = password_hash($newPassword, PASSWORD_DEFAULT);
                        error_log("Password hash will be updated for user $userId");
                    }
                }
                
                $sql = 'UPDATE users SET ' . implode(', ', $setParts) . ' WHERE user_id = ?';
                $params[] = $userId;
                
                error_log("Final SQL: $sql");
                error_log("Final params: " . json_encode($params));
                
                $result = $db->update($sql, $params);
                
                if ($result) {
                    // Prepare new values for audit (omit password hash)
                    $newValues = [
                        'username' => $username,
                        'email' => $email,
                        'phone' => $phone,
                        'role_id' => $roleId,
                        'is_active' => $isActive
                    ];
                    
                    // Log audit trail and activity
                    logAuditTrail($_SESSION['user_id'] ?? null, 'user_updated', 'users', $userId, $oldUser, $newValues);
                    logActivity($_SESSION['user_id'] ?? null, 'User updated', "Updated user {$username} (#{$userId})");

                    $db->commit();
                    echo json_encode(['success' => true, 'message' => 'User updated successfully']);
                } else {
                    throw new Exception('Failed to update user');
                }
                
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollback();
                }
                // Log failure
                try {
                    $attempted = [
                        'user_id' => $userId ?? null,
                        'username' => $username ?? null,
                        'email' => $email ?? null,
                        'phone' => $phone ?? null,
                        'role_id' => $roleId ?? null
                    ];
                    logAuditTrail($_SESSION['user_id'] ?? null, 'user_update_failed', 'users', $userId ?? null, null, ['error' => $e->getMessage(), 'attempted' => $attempted]);
                    logActivity($_SESSION['user_id'] ?? null, 'User update failed', $e->getMessage());
                } catch (Throwable $t) { /* ignore logging errors */ }
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit;
            
        case 'delete_user':
            $db->beginTransaction();
            try {
                $userId = (int)($_POST['user_id'] ?? 0);
                
                if ($userId <= 0) {
                    throw new Exception('Invalid user ID');
                }
                
                if ($userId == 1) {
                    throw new Exception('Cannot delete super admin');
                }
                
                // Capture user details before delete for audit
                $oldUser = $db->selectOne("SELECT user_id, username, email, phone, role_id, is_active FROM users WHERE user_id = ?", [$userId]);
                
                $result = $db->delete('DELETE FROM users WHERE user_id = ?', [$userId]);
                
                if ($result) {
                    // Log audit trail and activity
                    logAuditTrail($_SESSION['user_id'] ?? null, 'user_deleted', 'users', $userId, $oldUser, null);
                    $deletedUsername = $oldUser['username'] ?? ('ID ' . $userId);
                    logActivity($_SESSION['user_id'] ?? null, 'User deleted', "Deleted user {$deletedUsername} (#{$userId})");

                    $db->commit();
                    echo json_encode(['success' => true, 'message' => 'User deleted successfully']);
                } else {
                    throw new Exception('Failed to delete user');
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollback();
                }
                // Log failure
                try {
                    logAuditTrail($_SESSION['user_id'] ?? null, 'user_delete_failed', 'users', $userId ?? null, null, ['error' => $e->getMessage()]);
                    logActivity($_SESSION['user_id'] ?? null, 'User delete failed', $e->getMessage());
                } catch (Throwable $t) { /* ignore logging errors */ }
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            exit;
            
        case 'check_unique':
            $field = $_GET['field'] ?? '';
            $value = trim($_GET['value'] ?? '');
            $excludeUserId = (int)($_GET['exclude_user_id'] ?? 0);
            
            if (empty($field) || empty($value) || !in_array($field, ['email', 'username', 'phone'])) {
                echo json_encode(['unique' => true]);
                exit;
            }
            
            $sql = "SELECT user_id FROM users WHERE {$field} = ?";
            $params = [$value];
            
            if ($excludeUserId > 0) {
                $sql .= " AND user_id != ?";
                $params[] = $excludeUserId;
            }
            
            $existing = $db->selectOne($sql, $params);
            echo json_encode(['unique' => !$existing]);
            exit;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
            exit;
    }
}

// Get users with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['per_page']) ? max(5, min(100, (int)$_GET['per_page'])) : 25;
$offset = ($page - 1) * $limit;

// Sorting functionality
$sortBy = isset($_GET['sort']) ? $_GET['sort'] : 'created_at';
$sortOrder = isset($_GET['order']) && $_GET['order'] === 'asc' ? 'ASC' : 'DESC';

// Validate sort column
$allowedSorts = ['full_name', 'email', 'phone', 'role_name', 'is_active', 'created_at'];
if (!in_array($sortBy, $allowedSorts)) {
    $sortBy = 'created_at';
}

// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$roleFilter = isset($_GET['role']) ? (int)$_GET['role'] : 0;
$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';

// Build query
$whereConditions = [];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(u.surname LIKE ? OR u.other_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $searchTerm = "%{$search}%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
}

if ($roleFilter > 0) {
    $whereConditions[] = "u.role_id = ?";
    $params[] = $roleFilter;
}

if (!empty($statusFilter)) {
    if ($statusFilter === 'active') {
        $whereConditions[] = "u.is_active = 1";
    } elseif ($statusFilter === 'inactive') {
        $whereConditions[] = "u.is_active = 0";
    }
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Get total count
$countQuery = "SELECT COUNT(*) as total FROM users u {$whereClause}";
$countRow = $db->selectOne($countQuery, $params);
$totalUsers = $countRow ? (int)$countRow['total'] : 0;
$totalPages = max(1, (int)ceil($totalUsers / $limit));

// Get users
$orderMap = [
    'full_name' => "CONCAT(u.surname, ' ', u.other_name)",
    'email' => 'u.email',
    'phone' => 'u.phone',
    'role_name' => 'r.role_name',
    'is_active' => 'u.is_active',
    'created_at' => 'u.created_at'
];
$orderByExpr = $orderMap[$sortBy] . ' ' . $sortOrder;

$usersQuery = "
    SELECT u.*, r.role_name,
           CONCAT(u.surname, ' ', u.other_name) as full_name,
           DATE_FORMAT(u.created_at, '%M %d, %Y') as formatted_date
    FROM users u 
    LEFT JOIN roles r ON u.role_id = r.role_id 
    {$whereClause}
    ORDER BY {$orderByExpr}
    LIMIT {$limit} OFFSET {$offset}
";

$users = $db->select($usersQuery, $params);
if ($users === false) { $users = []; }

$showingStart = $totalUsers > 0 ? ($offset + 1) : 0;
$showingEnd = min($offset + $limit, $totalUsers);

// Get roles for dropdown
$roles = $db->select("SELECT * FROM roles ORDER BY role_name");
if ($roles === false) { $roles = []; }

// Get statistics
$totalUsersRow = $db->selectOne("SELECT COUNT(*) as count FROM users");
$activeUsersRow = $db->selectOne("SELECT COUNT(*) as count FROM users WHERE is_active = 1");
$inactiveUsersRow = $db->selectOne("SELECT COUNT(*) as count FROM users WHERE is_active = 0");
$recentRegsRow = $db->selectOne("SELECT COUNT(*) as count FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");

$stats = [
    'total_users' => $totalUsersRow ? (int)$totalUsersRow['count'] : 0,
    'active_users' => $activeUsersRow ? (int)$activeUsersRow['count'] : 0,
    'inactive_users' => $inactiveUsersRow ? (int)$inactiveUsersRow['count'] : 0,
    'recent_registrations' => $recentRegsRow ? (int)$recentRegsRow['count'] : 0
];

require_once '../includes/header.php';
?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">User Management</h1>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="fas fa-plus"></i> Add New User
        </button>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Users</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_users']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Active Users</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['active_users']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-check fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Inactive Users</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['inactive_users']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-times fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Recent (7 days)</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['recent_registrations']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-plus fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Search and Filter -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Search & Filter</h6>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Search</label>
                    <input type="text" class="form-control" name="search" placeholder="Search users..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Role</label>
                    <select name="role" class="form-select">
                        <option value="">All Roles</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?php echo $role['role_id']; ?>" <?php echo $roleFilter == $role['role_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($role['role_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Per page</label>
                    <select name="per_page" class="form-select" onchange="this.form.submit()">
                        <?php foreach ([10,25,50,100] as $pp): ?>
                            <option value="<?php echo $pp; ?>" <?php echo (int)$limit === (int)$pp ? 'selected' : ''; ?>><?php echo $pp; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sortBy); ?>">
                <input type="hidden" name="order" value="<?php echo htmlspecialchars(strtolower($sortOrder)); ?>">
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Apply</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Users Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Users List</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive table-sticky-container">
                <table class="table table-bordered" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <?php
                            function sort_link($label, $column, $currentSort, $currentOrder, $search, $roleFilter, $statusFilter, $limit, $page) {
                                $order = ($currentSort === $column && strtolower($currentOrder) === 'asc') ? 'desc' : 'asc';
                                $icon = '';
                                if ($currentSort === $column) {
                                    $icon = strtolower($currentOrder) === 'asc' ? ' <i class="fas fa-sort-up"></i>' : ' <i class="fas fa-sort-down"></i>';
                                }
                                $query = http_build_query([
                                    'page' => $page,
                                    'search' => $search,
                                    'role' => $roleFilter,
                                    'status' => $statusFilter,
                                    'per_page' => $limit,
                                    'sort' => $column,
                                    'order' => $order
                                ]);
                                return "<a href=?$query class=\"text-decoration-none\">{$label}{$icon}</a>";
                            }
                            ?>
                            <th><?php echo sort_link('User', 'full_name', $sortBy, $sortOrder, $search, $roleFilter, $statusFilter, $limit, $page); ?></th>
                            <th><?php echo sort_link('Email', 'email', $sortBy, $sortOrder, $search, $roleFilter, $statusFilter, $limit, $page); ?></th>
                            <th><?php echo sort_link('Phone', 'phone', $sortBy, $sortOrder, $search, $roleFilter, $statusFilter, $limit, $page); ?></th>
                            <th><?php echo sort_link('Role', 'role_name', $sortBy, $sortOrder, $search, $roleFilter, $statusFilter, $limit, $page); ?></th>
                            <th><?php echo sort_link('Status', 'is_active', $sortBy, $sortOrder, $search, $roleFilter, $statusFilter, $limit, $page); ?></th>
                            <th><?php echo sort_link('Joined', 'created_at', $sortBy, $sortOrder, $search, $roleFilter, $statusFilter, $limit, $page); ?></th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="7" class="text-center">No users found</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-circle me-3">
                                                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="fw-bold"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                                <div class="text-muted small">@<?php echo htmlspecialchars($user['username']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td><?php echo htmlspecialchars($user['phone'] ?: 'N/A'); ?></td>
                                    <td>
                                        <span class="badge bg-info"><?php echo htmlspecialchars($user['role_name'] ?: 'No Role'); ?></span>
                                    </td>
                                    <td>
                                        <?php if ($user['is_active']): ?>
                                            <span class="badge bg-success">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo $user['formatted_date']; ?></td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <button type="button" class="btn btn-sm btn-outline-primary edit-user-btn"
                                                    data-user-id="<?php echo $user['user_id']; ?>"
                                                    data-bs-toggle="tooltip" title="Edit User">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($user['user_id'] != 1): ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger delete-user-btn"
                                                        data-user-id="<?php echo $user['user_id']; ?>"
                                                        data-user-name="<?php echo htmlspecialchars($user['full_name']); ?>"
                                                        data-bs-toggle="tooltip" title="Delete User">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    Showing <?php echo number_format($showingStart); ?> to <?php echo number_format($showingEnd); ?> of <?php echo number_format($totalUsers); ?> entries
                </div>
                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination mb-0">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo $roleFilter; ?>&status=<?php echo $statusFilter; ?>&per_page=<?php echo $limit; ?>&sort=<?php echo urlencode($sortBy); ?>&order=<?php echo strtolower($sortOrder); ?>">
                                        Previous
                                    </a>
                                </li>
                            <?php endif; ?>
                            
                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo $roleFilter; ?>&status=<?php echo $statusFilter; ?>&per_page=<?php echo $limit; ?>&sort=<?php echo urlencode($sortBy); ?>&order=<?php echo strtolower($sortOrder); ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                            <?php endfor; ?>
                            
                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&role=<?php echo $roleFilter; ?>&status=<?php echo $statusFilter; ?>&per_page=<?php echo $limit; ?>&sort=<?php echo urlencode($sortBy); ?>&order=<?php echo strtolower($sortOrder); ?>">
                                        Next
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addUserModalLabel">Add New User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addUserForm">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addFirstName" class="form-label">First Name *</label>
                                <input type="text" class="form-control" id="addFirstName" name="first_name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addLastName" class="form-label">Last Name *</label>
                                <input type="text" class="form-control" id="addLastName" name="last_name" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addUsername" class="form-label">Username *</label>
                                <input type="text" class="form-control" id="addUsername" name="username" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addEmail" class="form-label">Email *</label>
                                <input type="email" class="form-control" id="addEmail" name="email" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addPhone" class="form-label">Phone</label>
                                <input type="text" class="form-control" id="addPhone" name="phone">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addPassword" class="form-label">Password *</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="addPassword" name="password" required>
                                    <button class="btn btn-outline-secondary" type="button" id="addPasswordToggle">
                                        <i class="fas fa-eye" id="addPasswordIcon"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addRole" class="form-label">Role *</label>
                                <select class="form-select" id="addRole" name="role_id" required>
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?php echo $role['role_id']; ?>"><?php echo htmlspecialchars($role['role_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="addStatus" class="form-label">Status</label>
                                <select class="form-select" id="addStatus" name="status">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editUserModalLabel">Edit User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editUserForm">
                <input type="hidden" id="editUserId" name="user_id">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editFirstName" class="form-label">First Name *</label>
                                <input type="text" class="form-control" id="editFirstName" name="first_name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editLastName" class="form-label">Last Name *</label>
                                <input type="text" class="form-control" id="editLastName" name="last_name" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editUsername" class="form-label">Username *</label>
                                <input type="text" class="form-control" id="editUsername" name="username" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editEmail" class="form-label">Email *</label>
                                <input type="email" class="form-control" id="editEmail" name="email" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editPhone" class="form-label">Phone</label>
                                <input type="text" class="form-control" id="editPhone" name="phone">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editPassword" class="form-label">Password (leave blank to keep current)</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="editPassword" name="password">
                                    <button class="btn btn-outline-secondary" type="button" id="editPasswordToggle">
                                        <i class="fas fa-eye" id="editPasswordIcon"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editRole" class="form-label">Role *</label>
                                <select class="form-select" id="editRole" name="role_id" required>
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?php echo $role['role_id']; ?>"><?php echo htmlspecialchars($role['role_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="editStatus" class="form-label">Status</label>
                                <select class="form-select" id="editStatus" name="status">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-labelledby="deleteUserModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteUserModalLabel">Confirm Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete user <strong id="deleteUserName"></strong>?</p>
                <p class="text-danger">This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete User</button>
            </div>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div id="loadingOverlay" class="loading-overlay" style="display: none;">
    <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">Loading...</span>
    </div>
</div>

<style>
.avatar-circle {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background-color: #007bff;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}

.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Sticky table header and scrollable container */
.table-sticky-container {
    max-height: 60vh;
    overflow-y: auto;
    overflow-x: auto;
}
.table-sticky-container thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    background-color: #f8f9fa; /* Bootstrap light */
    box-shadow: inset 0 -1px 0 rgba(0,0,0,0.125), 0 2px 2px -2px rgba(0,0,0,0.1);
}
</style>

<?php
$additionalJS = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Show loading overlay
    function showLoading() {
        $('#loadingOverlay').show();
    }

    // Hide loading overlay
    function hideLoading() {
        $('#loadingOverlay').hide();
    }

    // Show alert message at the top of the page (visually enhanced)
    function showAlert(message, type = 'success') {
        const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
        const iconHtml = type === 'success' 
            ? '<i class="fas fa-check-circle me-2"></i>' 
            : '<i class="fas fa-triangle-exclamation me-2"></i>';
        const alertHtml = `
            <div class="alert ${alertClass} alert-dismissible fade show shadow-sm border-0" role="alert">
                <div class="d-flex align-items-center">${iconHtml}<div>${message}</div></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;
        const alertContainer = document.getElementById('alertContainer');
        if (alertContainer) {
            alertContainer.insertAdjacentHTML('afterbegin', alertHtml);
        } else {
            $('.container-fluid').prepend(alertHtml);
        }

        // Auto-dismiss after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(function(alertEl){
                try { new bootstrap.Alert(alertEl).close(); } catch(e){}
            });
        }, 5000);
    }

    // Retrieve CSRF token from meta tag
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta && csrfMeta.content ? csrfMeta.content : '';

    // Add User Form Submit
    $(document).on('submit', '#addUserForm', function(e) {
        e.preventDefault();

        showLoading();

        $.ajax({
            url: 'users.php',
            type: 'POST',
            data: $(this).serialize() + '&action=add_user' + (csrfToken ? '&csrf_token=' + encodeURIComponent(csrfToken) : ''),
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrfToken
            },
            success: function(response) {
                hideLoading();

                if (response.success) {
                    const addModalEl = document.getElementById('addUserModal');
                    bootstrap.Modal.getOrCreateInstance(addModalEl).hide();
                    $('#addUserForm')[0].reset();
                    showAlert(response.message, 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showAlert(response.message || 'An error occurred', 'error');
                }
            },
            error: function() {
                hideLoading();
                showAlert('An error occurred. Please try again.', 'error');
            }
        });
    });

    // Edit User Button Click (delegated)
    $(document).on('click', '.edit-user-btn', function() {
        const userId = $(this).data('user-id');

        showLoading();

        $.ajax({
            url: 'users.php',
            type: 'GET',
            data: {
                action: 'get_user',
                user_id: userId
            },
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function(response) {
                hideLoading();

                if (response.success) {
                    const user = response.data;

                    $('#editUserId').val(user.user_id);
                    $('#editFirstName').val(user.other_name);
                    $('#editLastName').val(user.surname);
                    $('#editUsername').val(user.username);
                    $('#editEmail').val(user.email);
                    $('#editPhone').val(user.phone || '');
                    $('#editRole').val(user.role_id);
                    $('#editStatus').val(user.is_active == 1 ? 'active' : 'inactive');

                    const editModalEl = document.getElementById('editUserModal');
                    bootstrap.Modal.getOrCreateInstance(editModalEl).show();
                } else {
                    showAlert(response.message || 'Failed to load user data', 'error');
                }
            },
            error: function() {
                hideLoading();
                showAlert('An error occurred. Please try again.', 'error');
            }
        });
    });

    // Edit User Form Submit
    $(document).on('submit', '#editUserForm', function(e) {
        e.preventDefault();

        showLoading();

        $.ajax({
            url: 'users.php',
            type: 'POST',
            data: $(this).serialize() + '&action=edit_user' + (csrfToken ? '&csrf_token=' + encodeURIComponent(csrfToken) : ''),
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrfToken
            },
            success: function(response) {
                hideLoading();

                if (response.success) {
                    const editModalEl = document.getElementById('editUserModal');
                    bootstrap.Modal.getOrCreateInstance(editModalEl).hide();
                    showAlert(response.message, 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showAlert(response.message || 'An error occurred', 'error');
                }
            },
            error: function() {
                hideLoading();
                showAlert('An error occurred. Please try again.', 'error');
            }
        });
    });

    // Delete User Button Click (delegated)
    $(document).on('click', '.delete-user-btn', function() {
        const userId = $(this).data('user-id');
        const userName = $(this).data('user-name');

        $('#deleteUserName').text(userName);
        $('#confirmDeleteBtn').data('user-id', userId);
        const deleteModalEl = document.getElementById('deleteUserModal');
        bootstrap.Modal.getOrCreateInstance(deleteModalEl).show();
    });

    // Confirm Delete Button Click
    $(document).on('click', '#confirmDeleteBtn', function() {
        const userId = $(this).data('user-id');

        showLoading();

        $.ajax({
            url: 'users.php',
            type: 'POST',
            data: {
                action: 'delete_user',
                user_id: userId,
                csrf_token: csrfToken
            },
            dataType: 'json',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrfToken
            },
            success: function(response) {
                hideLoading();

                if (response.success) {
                    const deleteModalEl = document.getElementById('deleteUserModal');
                    bootstrap.Modal.getOrCreateInstance(deleteModalEl).hide();
                    showAlert(response.message, 'success');
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showAlert(response.message || 'An error occurred', 'error');
                }
            },
            error: function() {
                hideLoading();
                showAlert('An error occurred. Please try again.', 'error');
            }
        });
    });

    // Debounce helper
    function debounce(fn, delay) {
        let t; return function(...args){ clearTimeout(t); t = setTimeout(() => fn.apply(this, args), delay); };
    }

    // Inline uniqueness check helper
    const uniquenessCache = {};
    function checkUnique(field, value, excludeUserId, cb){
        if (!value) { cb(true); return; }
        const key = field+'|'+value+'|'+(excludeUserId||0);
        if (key in uniquenessCache) { cb(uniquenessCache[key]); return; }
        $.ajax({
            url: 'users.php',
            method: 'GET',
            data: { action: 'check_unique', field, value, exclude_user_id: excludeUserId || '' },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(function(res){
            const unique = res && res.unique !== undefined ? !!res.unique : true;
            uniquenessCache[key] = unique;
            cb(unique);
        }).fail(function(){ cb(true); });
    }

    // Field validation UI helpers
    function setFieldState($input, ok, msg){
        const $fg = $input.closest('.mb-3');
        $fg.find('.invalid-feedback, .valid-feedback').remove();
        $input.removeClass('is-valid is-invalid');
        if (ok === true) {
            $input.addClass('is-valid');
            if (msg) { $input.after('<div class="valid-feedback">'+msg+'</div>'); }
        } else if (ok === false) {
            $input.addClass('is-invalid');
            if (msg) { $input.after('<div class="invalid-feedback">'+msg+'</div>'); }
        }
    }

    // Phone normalization
    function normalizePhone(input){
        input = input.replace(/[^\d+]/g, '');
        input = input.replace(/(\+)(?=.*\+)/g, '');
        return input;
    }

    // Password strength meter
    function evaluateStrength(pw){
        let s=0; if (!pw) return 0;
        if (pw.length >= 8) s++;
        if (/[A-Z]/.test(pw)) s++;
        if (/[a-z]/.test(pw)) s++;
        if (/[0-9]/.test(pw)) s++;
        if (/[^A-Za-z0-9]/.test(pw)) s++;
        return Math.min(s,5);
    }
    function applyStrength($bar, $label, score){
        const widths = ['0%','20%','40%','60%','80%','100%'];
        const classes = ['bg-danger','bg-danger','bg-warning','bg-info','bg-primary','bg-success'];
        const texts = ['Too weak','Very weak','Weak','Fair','Good','Strong'];
        $bar.removeClass('bg-danger bg-warning bg-info bg-primary bg-success')
            .addClass(classes[score])
            .css('width', widths[score]);
        $label.text(texts[score]);
    }

    // Attach inline uniqueness checks
    const debouncedCheckUnique = debounce(checkUnique, 500);
    
    // Add form validation
    $('#addEmail, #editEmail').on('input', function(){
        const $this = $(this);
        const val = $this.val().trim();
        const excludeId = $this.closest('#editUserForm').length ? $('#editUserId').val() : 0;
        if (val && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
            debouncedCheckUnique('email', val, excludeId, function(unique){
                setFieldState($this, unique, unique ? 'Email is available' : 'Email already exists');
            });
        } else {
            setFieldState($this, null);
        }
    });
    
    $('#addUsername, #editUsername').on('input', function(){
        const $this = $(this);
        const val = $this.val().trim();
        const excludeId = $this.closest('#editUserForm').length ? $('#editUserId').val() : 0;
        if (val && val.length >= 3) {
            debouncedCheckUnique('username', val, excludeId, function(unique){
                setFieldState($this, unique, unique ? 'Username is available' : 'Username already exists');
            });
        } else {
            setFieldState($this, null);
        }
    });
    
    $('#addPhone, #editPhone').on('input', function(){
        const $this = $(this);
        let val = $this.val();
        val = normalizePhone(val);
        $this.val(val);
        const excludeId = $this.closest('#editUserForm').length ? $('#editUserId').val() : 0;
        if (val && val.length >= 10) {
            debouncedCheckUnique('phone', val, excludeId, function(unique){
                setFieldState($this, unique, unique ? 'Phone is available' : 'Phone already exists');
            });
        } else {
            setFieldState($this, null);
        }
    });
    
    // Password strength for add form
    $('#addPassword').after('<div class="progress mt-1" style="height: 5px;"><div class="progress-bar" id="addPasswordStrength"></div></div><small class="text-muted" id="addPasswordLabel"></small>');
    $('#addPassword').on('input', function(){
        const score = evaluateStrength($(this).val());
        applyStrength($('#addPasswordStrength'), $('#addPasswordLabel'), score);
    });
    
    // Password strength for edit form
    $('#editPassword').after('<div class="progress mt-1" style="height: 5px;"><div class="progress-bar" id="editPasswordStrength"></div></div><small class="text-muted" id="editPasswordLabel"></small>');
    $('#editPassword').on('input', function(){
        const val = $(this).val();
        if (val) {
            const score = evaluateStrength(val);
            applyStrength($('#editPasswordStrength'), $('#editPasswordLabel'), score);
        } else {
            $('#editPasswordStrength').removeClass('bg-danger bg-warning bg-info bg-primary bg-success').css('width', '0%');
            $('#editPasswordLabel').text('');
        }
    });
    
    // Password toggle functionality for add form
    $('#addPasswordToggle').on('click', function() {
        const passwordField = $('#addPassword');
        const passwordIcon = $('#addPasswordIcon');
        
        if (passwordField.attr('type') === 'password') {
            passwordField.attr('type', 'text');
            passwordIcon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            passwordField.attr('type', 'password');
            passwordIcon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    });
    
    // Password toggle functionality for edit form
    $('#editPasswordToggle').on('click', function() {
        const passwordField = $('#editPassword');
        const passwordIcon = $('#editPasswordIcon');
        
        if (passwordField.attr('type') === 'password') {
            passwordField.attr('type', 'text');
            passwordIcon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            passwordField.attr('type', 'password');
            passwordIcon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    });
    
    // Clear password field when edit modal opens
    $('#editUserModal').on('show.bs.modal', function() {
        $('#editPassword').val('');
        $('#editPassword').attr('type', 'password');
        $('#editPasswordIcon').removeClass('fa-eye-slash').addClass('fa-eye');
        // Clear password strength indicators
        $('#editPasswordStrength').removeClass('bg-danger bg-warning bg-info bg-primary bg-success').css('width', '0%');
        $('#editPasswordLabel').text('');
    });
    
    // Initialize tooltips
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
});
</script>
HTML;

require_once '../includes/footer.php';
?>