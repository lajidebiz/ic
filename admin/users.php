<?php
session_start();

// Debug logging - write directly without using functions that might not be loaded yet
$debug_log = __DIR__ . '/debug_log.txt';
file_put_contents($debug_log, "\n=== New Request at " . date('Y-m-d H:i:s') . " ===\n", FILE_APPEND);
file_put_contents($debug_log, "REQUEST_METHOD: " . ($_SERVER['REQUEST_METHOD'] ?? 'unknown') . "\n", FILE_APPEND);
file_put_contents($debug_log, "POST data: " . json_encode($_POST) . "\n", FILE_APPEND);
file_put_contents($debug_log, "GET data: " . json_encode($_GET) . "\n", FILE_APPEND);
file_put_contents($debug_log, "REQUEST_URI: " . ($_SERVER['REQUEST_URI'] ?? 'unknown') . "\n", FILE_APPEND);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    file_put_contents($debug_log, "POST detected! Headers: " . json_encode(getallheaders()) . "\n", FILE_APPEND);
}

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
    rateLimitMiddleware('user_management', 20, 300); // 20 attempts per 5 minutes
}

$db = new Database();
$currentUser = getCurrentUser();
$pageTitle = 'User Management';

// Handle AJAX requests
if (isAjaxRequest()) {
    handleAjaxRequest();
    exit;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handlePostRequest();
}

// Get users with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 25;
$offset = ($page - 1) * $limit;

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
$usersQuery = "
        SELECT u.*, r.role_name,
               CONCAT(u.surname, ' ', u.other_name) as full_name,
               DATE_FORMAT(u.created_at, '%M %d, %Y') as formatted_date
        FROM users u 
        LEFT JOIN roles r ON u.role_id = r.role_id 
        {$whereClause}
        ORDER BY u.created_at DESC 
        LIMIT {$limit} OFFSET {$offset}
    ";

$users = $db->select($usersQuery, $params);
if ($users === false) { $users = []; }

// Get roles for dropdown
$roles = $db->select("SELECT * FROM roles ORDER BY role_name");
if ($roles === false) { $roles = []; }

// Get statistics with safe fallbacks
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

function handleAjaxRequest() {
    global $db;
    
    $action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
    
    switch ($action) {
        case 'get_user':
            $userId = (int)$_GET['user_id'];
            $user = $db->selectOne(
                "SELECT * FROM users WHERE user_id = ?",
                [$userId]
            );
            
            if ($user) {
                sendJsonResponse(true, 'User found', $user);
            } else {
                sendJsonResponse(false, 'User not found');
            }
            break;
            
        case 'check_email':
            $email = isset($_GET['email']) ? $_GET['email'] : '';
            $userId = (int)(isset($_GET['user_id']) ? $_GET['user_id'] : 0);
            
            $query = "SELECT COUNT(*) as count FROM users WHERE email = ?";
            $params = [$email];
            
            if ($userId > 0) {
                $query .= " AND user_id != ?";
                $params[] = $userId;
            }
            
            $exists = $db->selectOne($query, $params)['count'] > 0;
            sendJsonResponse(true, '', ['exists' => $exists]);
            break;
            
        case 'check_username':
            $username = isset($_GET['username']) ? $_GET['username'] : '';
            $userId = (int)(isset($_GET['user_id']) ? $_GET['user_id'] : 0);
            
            $query = "SELECT COUNT(*) as count FROM users WHERE username = ?";
            $params = [$username];
            
            if ($userId > 0) {
                $query .= " AND user_id != ?";
                $params[] = $userId;
            }
            
            $exists = $db->selectOne($query, $params)['count'] > 0;
            sendJsonResponse(true, '', ['exists' => $exists]);
            break;
            
        case 'toggle_status':
            $userId = (int)$_POST['user_id'];
            $currentStatus = $_POST['current_status'];
            $newStatus = $currentStatus == 1 ? 0 : 1;
            
            $result = $db->update(
                'users',
                ['is_active' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')],
                ['user_id' => $userId]
            );
            
            if ($result) {
                logAuditTrail('user_status_changed', 'users', $userId, "Status changed from {$currentStatus} to {$newStatus}");
                sendJsonResponse(true, "User status updated to {$newStatus}");
            } else {
                sendJsonResponse(false, 'Failed to update user status');
            }
            break;
        
        // NEW: support POST actions via AJAX
        case 'add_user':
            addUser();
            break;
        case 'edit_user':
            editUser();
            break;
        case 'delete_user':
            deleteUser();
            break;
        case 'bulk_action':
            handleBulkAction();
            break;
            
        default:
            sendJsonResponse(false, 'Invalid action');
    }
}

function handlePostRequest() {
    global $db;
    
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    
    switch ($action) {
        case 'add_user':
            addUser();
            break;
            
        case 'edit_user':
            editUser();
            break;
            
        case 'delete_user':
            deleteUser();
            break;
            
        case 'bulk_action':
            handleBulkAction();
            break;
    }
}

function addUser() {
    global $db;
    
    // Enhanced logging
    $logFile = __DIR__ . '/adduser_log.txt';
    file_put_contents($logFile, "\n=== addUser called at " . date('Y-m-d H:i:s') . " ===\n", FILE_APPEND);
    file_put_contents($logFile, "POST data: " . json_encode($_POST) . "\n", FILE_APPEND);
    
    try {
        // Validate input
        $firstName = sanitizeInput($_POST['first_name']);
        $lastName = sanitizeInput($_POST['last_name']);
        $email = sanitizeInput($_POST['email']);
        $phone = sanitizeInput(isset($_POST['phone']) ? $_POST['phone'] : '');
        $roleId = (int)$_POST['role_id'];
        $password = $_POST['password'];
        $status = isset($_POST['status']) ? $_POST['status'] : 'active';
        $isActive = ($status === 'active') ? 1 : 0;
        $usernameInput = sanitizeInput($_POST['username'] ?? '');
        
        file_put_contents($logFile, "Processed data - firstName: $firstName, lastName: $lastName, email: $email, roleId: $roleId, usernameInput: $usernameInput\n", FILE_APPEND);
        
        // Validation
        if (empty($firstName) || empty($lastName) || empty($email) || empty($password) || empty($usernameInput)) {
            throw new Exception('All required fields must be filled');
        }
        
        if (!isValidEmail($email)) {
            throw new Exception('Please enter a valid email address.');
        }
        
        if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $usernameInput)) {
            throw new Exception('Please choose a valid username (3-30 characters: letters, numbers, dots, underscores, hyphens).');
        }
        
        // Check if email already exists
        $existingUser = $db->selectOne("SELECT user_id FROM users WHERE email = ?", [$email]);
        if ($existingUser) {
            throw new Exception('This email is already registered.');
        }
        
        // Check if username already exists
        $existingUsername = $db->selectOne("SELECT user_id FROM users WHERE username = ?", [$usernameInput]);
        if ($existingUsername) {
            throw new Exception('This username is already taken. Please choose another.');
        }
        
        file_put_contents($logFile, "Validation passed\n", FILE_APPEND);
        
        // Hash password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        // Generate admission number if role is student
        $admissionNumber = null;
        if ($roleId == 2) { // Student role
            $admissionNumber = generateAdmissionNumber();
        }
        
        $db->beginTransaction();
        file_put_contents($logFile, "Transaction started\n", FILE_APPEND);
        
        // Use provided username
        $username = $usernameInput;
        
        // Insert user - using correct column names from schema
        $sql = "INSERT INTO users (username, surname, other_name, email, phone, password_hash, role_id, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $params = [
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
        ];
        
        file_put_contents($logFile, "SQL: $sql\n", FILE_APPEND);
        file_put_contents($logFile, "Params: " . json_encode($params) . "\n", FILE_APPEND);
        
        $userId = $db->insert($sql, $params);
        file_put_contents($logFile, "Insert result - userId: " . ($userId ? $userId : 'FALSE') . "\n", FILE_APPEND);

        if (!$userId) {
            throw new Exception('Failed to create user');
        }

        // Create student record if role is student
        if ($roleId == 2 && $admissionNumber) {
            $studentId = $db->insert(
                "INSERT INTO students (user_id, admission_number, admission_date, status) VALUES (?, ?, ?, ?)",
                [$userId, $admissionNumber, date('Y-m-d'), 'Active']
            );
            file_put_contents($logFile, "Student record created: " . ($studentId ? $studentId : 'FALSE') . "\n", FILE_APPEND);
            if (!$studentId) {
                throw new Exception('Failed to create student record');
            }
        }
        
        // Log audit trail
        logAuditTrail($_SESSION['user_id'] ?? null, 'user_created', 'users', $userId, null, [
            'username' => $username,
            'email' => $email,
            'role_id' => $roleId
        ]);
        
        $db->commit();
        file_put_contents($logFile, "Transaction committed - User created successfully, ID: " . $userId . "\n", FILE_APPEND);
        
        if (isAjaxRequest()) {
            sendJsonResponse(true, "User {$firstName} {$lastName} was created successfully.");
        } else {
            redirectWithMessage('users.php', "User {$firstName} {$lastName} was created successfully.", 'success');
        }
        
    } catch (Exception $e) {
        file_put_contents($logFile, "ERROR: " . $e->getMessage() . "\n", FILE_APPEND);
        file_put_contents($logFile, "Stack trace: " . $e->getTraceAsString() . "\n", FILE_APPEND);
        
        if (isset($db)) {
            $db->rollback();
        }
        
        if (isAjaxRequest()) {
            sendJsonResponse(false, $e->getMessage());
        } else {
            redirectWithMessage('users.php', $e->getMessage(), 'error');
        }
    }
}

function editUser() {
    global $db;
    
    try {
        $userId = (int)$_POST['user_id'];
        $firstName = sanitizeInput($_POST['first_name']);
        $lastName = sanitizeInput($_POST['last_name']);
        $email = sanitizeInput($_POST['email']);
        $phone = sanitizeInput(isset($_POST['phone']) ? $_POST['phone'] : '');
        $roleId = (int)$_POST['role_id'];
        $status = isset($_POST['status']) ? $_POST['status'] : 'active';
        $isActive = ($status === 'active') ? 1 : 0;
        $usernameInput = sanitizeInput($_POST['username'] ?? '');
        
        // Validation
        if (empty($firstName) || empty($lastName) || empty($email) || empty($usernameInput)) {
            throw new Exception('All required fields must be filled');
        }
        
        if (!isValidEmail($email)) {
            throw new Exception('Please enter a valid email address.');
        }
        
        if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $usernameInput)) {
            throw new Exception('Please choose a valid username (3-30 characters: letters, numbers, dots, underscores, hyphens).');
        }
        
        // Check if email already exists for other users
        $existingUser = $db->selectOne(
            "SELECT user_id FROM users WHERE email = ? AND user_id != ?",
            [$email, $userId]
        );
        if ($existingUser) {
            throw new Exception('This email is already registered.');
        }
        
        // Check if username already exists for other users
        $existingUsername = $db->selectOne(
            "SELECT user_id FROM users WHERE username = ? AND user_id != ?",
            [$usernameInput, $userId]
        );
        if ($existingUsername) {
            throw new Exception('This username is already taken. Please choose another.');
        }
        
        $db->beginTransaction();
        
        // Update user data
        $userData = [
            'surname' => $lastName,
            'other_name' => $firstName,
            'email' => $email,
            'phone' => $phone,
            'role_id' => $roleId,
            'is_active' => $isActive,
            'username' => $usernameInput,
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        // Update password if provided
        if (!empty($_POST['password'])) {
            $userData['password_hash'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
        }
        
        $result = $db->update('users', $userData, ['user_id' => $userId]);
        
        if (!$result) {
            throw new Exception('Failed to update user');
        }
        
        // Log audit trail
        logAuditTrail('user_updated', 'users', $userId, "User {$firstName} {$lastName} updated");
        
        $db->commit();
        
        if (isAjaxRequest()) {
            sendJsonResponse(true, "User {$firstName} {$lastName} was updated successfully.");
        } else {
            redirectWithMessage('users.php', "User {$firstName} {$lastName} was updated successfully.", 'success');
        }
        
    } catch (Exception $e) {
        $db->rollback();
        
        if (isAjaxRequest()) {
            sendJsonResponse(false, $e->getMessage());
        } else {
            redirectWithMessage('users.php', $e->getMessage(), 'error');
        }
    }
}

function deleteUser() {
    global $db;
    
    try {
        $userId = (int)$_POST['user_id'];
        
        // Get user info before deletion
        $user = $db->selectOne("SELECT surname, other_name FROM users WHERE user_id = ?", [$userId]);
        
        if (!$user) {
            throw new Exception('User not found');
        }
        
        // Prevent deletion of super admin
        if ($userId == 1) {
            throw new Exception('Cannot delete super admin user');
        }
        
        $db->beginTransaction();
        
        // Soft delete - update status instead of actual deletion
        $result = $db->update(
            'users',
            [
                'status' => 'deleted',
                'email' => $user['email'] . '_deleted_' . time(),
                'updated_at' => date('Y-m-d H:i:s')
            ],
            ['user_id' => $userId]
        );
        
        if (!$result) {
            throw new Exception('Failed to delete user');
        }
        
        // Log audit trail
        logAuditTrail('user_deleted', 'users', $userId, "User " . (isset($user['surname']) ? $user['surname'] : '') . " " . (isset($user['other_name']) ? $user['other_name'] : '') . " deleted");
        
        $db->commit();
        
        if (isAjaxRequest()) {
            sendJsonResponse(true, 'User deleted successfully');
        } else {
            redirectWithMessage('users.php', 'User deleted successfully', 'success');
        }
        
    } catch (Exception $e) {
        $db->rollback();
        
        if (isAjaxRequest()) {
            sendJsonResponse(false, $e->getMessage());
        } else {
            redirectWithMessage('users.php', $e->getMessage(), 'error');
        }
    }
}

function handleBulkAction() {
    global $db;
    
    try {
        $action = $_POST['bulk_action'];
        $userIds = isset($_POST['user_ids']) ? $_POST['user_ids'] : [];
        
        if (empty($userIds)) {
            throw new Exception('No users selected');
        }
        
        $userIds = array_map('intval', $userIds);
        $placeholders = str_repeat('?,', count($userIds) - 1) . '?';
        
        $db->beginTransaction();
        
        switch ($action) {
            case 'activate':
                $db->query(
                    "UPDATE users SET is_active = 1, updated_at = NOW() WHERE user_id IN ({$placeholders})",
                    $userIds
                );
                $message = 'Selected users activated successfully';
                break;
                
            case 'deactivate':
                $db->query(
                    "UPDATE users SET is_active = 0, updated_at = NOW() WHERE user_id IN ({$placeholders})",
                    $userIds
                );
                $message = 'Selected users deactivated successfully';
                break;
                
            case 'delete':
                $db->query(
                    "UPDATE users SET is_active = 0, updated_at = NOW() WHERE user_id IN ({$placeholders}) AND user_id != 1",
                    $userIds
                );
                $message = 'Selected users deleted successfully';
                break;
                
            default:
                throw new Exception('Invalid bulk action');
        }
        
        // Log audit trail
        logAuditTrail('bulk_user_action', 'users', 0, "Bulk action '{$action}' performed on " . count($userIds) . " users");
        
        $db->commit();
        
        if (isAjaxRequest()) {
            sendJsonResponse(true, $message);
        } else {
            redirectWithMessage('users.php', $message, 'success');
        }
        
    } catch (Exception $e) {
        $db->rollback();
        
        if (isAjaxRequest()) {
            sendJsonResponse(false, $e->getMessage());
        } else {
            redirectWithMessage('users.php', $e->getMessage(), 'error');
        }
    }
}

include '../includes/header.php';
?>

<div class="page-header">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <h1 class="page-title">User Management</h1>
            <p class="page-subtitle">Manage system users and their permissions</p>
        </div>
        <div>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                <i class="fas fa-plus me-2"></i>Add New User
            </button>
        </div>
    </div>
    
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
            <li class="breadcrumb-item active">Users</li>
        </ol>
    </nav>
</div>

<!-- Statistics Cards -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-icon primary">
                <i class="fas fa-users"></i>
            </div>
            <h3 class="stats-number"><?php echo number_format($stats['total_users']); ?></h3>
            <p class="stats-label">Total Users</p>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-icon success">
                <i class="fas fa-user-check"></i>
            </div>
            <h3 class="stats-number"><?php echo number_format($stats['active_users']); ?></h3>
            <p class="stats-label">Active Users</p>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-icon warning">
                <i class="fas fa-user-times"></i>
            </div>
            <h3 class="stats-number"><?php echo number_format($stats['inactive_users']); ?></h3>
            <p class="stats-label">Inactive Users</p>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-icon info">
                <i class="fas fa-user-plus"></i>
            </div>
            <h3 class="stats-number"><?php echo number_format($stats['recent_registrations']); ?></h3>
            <p class="stats-label">This Week</p>
        </div>
    </div>
</div>

<!-- Filters and Search -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Search Users</label>
                <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                       placeholder="Search by name, email, or phone...">
            </div>
            <div class="col-md-3">
                <label class="form-label">Role</label>
                <select class="form-select" name="role">
                    <option value="">All Roles</option>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?php echo $role['role_id']; ?>" 
                                <?php echo $roleFilter == $role['role_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($role['role_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select class="form-select" name="status">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">&nbsp;</label>
                <div class="d-grid">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search me-1"></i>Search
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Users Table -->
<div class="card">
    <div class="card-header">
        <div class="d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Users List</h5>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="exportToExcel('usersTable', 'users')">
                    <i class="fas fa-file-excel me-1"></i>Export Excel
                </button>
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="printElement('usersTable')">
                    <i class="fas fa-print me-1"></i>Print
                </button>
            </div>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($users)): ?>
            <div class="text-center py-4">
                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                <h5 class="text-muted">No users found</h5>
                <p class="text-muted">Try adjusting your search criteria or add a new user.</p>
            </div>
        <?php else: ?>
            <form id="bulkActionForm">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <select class="form-select form-select-sm" name="bulk_action" style="width: auto;">
                            <option value="">Bulk Actions</option>
                            <option value="activate">Activate</option>
                            <option value="deactivate">Deactivate</option>
                            <option value="delete">Delete</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-outline-primary">Apply</button>
                    </div>
                    <small class="text-muted">
                        Showing <?php echo count($users); ?> of <?php echo number_format($totalUsers); ?> users
                    </small>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover" id="usersTable">
                        <thead>
                            <tr>
                                <th width="40">
                                    <input type="checkbox" class="form-check-input" id="selectAll">
                                </th>
                                <th>User</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th width="120">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="form-check-input user-checkbox" 
                                               name="user_ids[]" value="<?php echo $user['user_id']; ?>">
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <?php if ($user['profile_picture']): ?>
                                                <img src="../uploads/profiles/<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                                                     alt="Profile" class="rounded-circle me-2" width="32" height="32">
                                            <?php else: ?>
                                                <div class="user-avatar-placeholder me-2">
                                                    <?php echo strtoupper(substr(isset($user['surname']) ? $user['surname'] : '', 0, 1)); ?>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <div class="fw-semibold"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                                <?php if (isset($user['admission_number']) && $user['admission_number']): ?>
                                                    <small class="text-muted"><?php echo htmlspecialchars($user['admission_number']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td><?php echo htmlspecialchars($user['phone'] ?: 'N/A'); ?></td>
                                    <td>
                                        <span class="badge" style="background-color: #6c757d;">
                                            <?php echo htmlspecialchars($user['role_name']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm toggle-status-btn
                                                <?php echo $user['is_active'] == 1 ? 'btn-success' : 'btn-warning'; ?>"
                                                data-user-id="<?php echo $user['user_id']; ?>"
                                                data-current-status="<?php echo $user['is_active']; ?>">
                                            <i class="fas fa-<?php echo $user['is_active'] == 1 ? 'check' : 'pause'; ?> me-1"></i>
                                            <?php echo $user['is_active'] == 1 ? 'Active' : 'Inactive'; ?>
                                        </button>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?php echo $user['formatted_date']; ?></small>
                                    </td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <button type="button" class="btn btn-sm btn-outline-primary edit-user-btn"
                                                    data-user-id="<?php echo $user['user_id']; ?>" 
                                                    data-bs-toggle="tooltip" title="Edit User">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($user['user_id'] != 1): // Don't allow deletion of super admin ?>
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
                        </tbody>
                    </table>
                </div>
            </form>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <nav aria-label="Users pagination" class="mt-4">
                    <?php echo generatePagination($page, $totalPages, $_GET); ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Flash Messages Display -->
<?php 
$flashMessage = getFlashMessage();
if ($flashMessage): ?>
<div class="alert alert-<?php echo $flashMessage['type'] === 'error' ? 'danger' : $flashMessage['type']; ?> alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($flashMessage['message']); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="addUserForm" method="post" action="users.php" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" value="add_user">
                <div class="modal-body">
                    <div id="addUserFormAlert" class="alert d-none" role="alert"></div>
                     <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">First Name *</label>
                                <input type="text" class="form-control" name="first_name" required>
                                <div class="invalid-feedback">Please provide a first name.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Last Name *</label>
                                <input type="text" class="form-control" name="last_name" required>
                                <div class="invalid-feedback">Please provide a last name.</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Username *</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-at"></i></span>
                                    <input type="text" class="form-control" name="username" id="addUserUsername" required 
                                           pattern="[A-Za-z0-9._-]{3,30}$"
                                           title="Username must be 3-30 characters long and contain only letters, numbers, dots, underscores, or hyphens">
                                    <div class="valid-feedback">
                                        <i class="fas fa-check-circle text-success"></i> Username looks good!
                                    </div>
                                    <div class="invalid-feedback">
                                        <i class="fas fa-exclamation-triangle text-danger"></i> Please provide a valid username (3-30 characters).
                                    </div>
                                </div>
                                <div id="usernameFeedback" class="form-text"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Email Address *</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" class="form-control" name="email" id="addUserEmail" required 
                                           pattern="[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$"
                                           title="Please enter a valid email address">
                                    <div class="valid-feedback">
                                        <i class="fas fa-check-circle text-success"></i> Email looks good!
                                    </div>
                                    <div class="invalid-feedback">
                                        <i class="fas fa-exclamation-triangle text-danger"></i> Please provide a valid email address.
                                    </div>
                                </div>
                                <div id="emailFeedback" class="form-text"></div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" name="phone">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <!-- Empty column for spacing -->
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Role *</label>
                                <select class="form-select" name="role_id" required>
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?php echo $role['role_id']; ?>">
                                            <?php echo htmlspecialchars($role['role_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Please select a role.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Status</label>
                                <select class="form-select" name="status">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Password *</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="password" id="addPassword" required>
                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#addPassword">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button type="button" class="btn btn-outline-primary generate-password-btn" data-target="#addPassword">
                                <i class="fas fa-key"></i> Generate
                            </button>
                        </div>
                        <div class="invalid-feedback">Please provide a password.</div>
                        <small class="form-text text-muted">Password should be at least 8 characters long.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Create User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="editUserForm" class="needs-validation" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="user_id" id="editUserId">
                <div class="modal-body">
                    <div id="editUserFormAlert" class="alert d-none" role="alert"></div>
                     <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">First Name *</label>
                                <input type="text" class="form-control" name="first_name" id="editFirstName" required>
                                <div class="invalid-feedback">Please provide a first name.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Last Name *</label>
                                <input type="text" class="form-control" name="last_name" id="editLastName" required>
                                <div class="invalid-feedback">Please provide a last name.</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Username *</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-at"></i></span>
                                    <input type="text" class="form-control" name="username" id="editUsername" required
                                           pattern="[A-Za-z0-9._-]{3,30}$"
                                           title="Username must be 3-30 characters long and contain only letters, numbers, dots, underscores, or hyphens">
                                    <div class="valid-feedback">
                                        <i class="fas fa-check-circle text-success"></i> Username looks good!
                                    </div>
                                    <div class="invalid-feedback">
                                        <i class="fas fa-exclamation-triangle text-danger"></i> Please provide a valid username (3-30 characters).
                                    </div>
                                </div>
                                <div id="editUsernameFeedback" class="form-text"></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Email Address *</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                    <input type="email" class="form-control" name="email" id="editEmail" required
                                           pattern="[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$"
                                           title="Please enter a valid email address">
                                    <div class="valid-feedback">
                                        <i class="fas fa-check-circle text-success"></i> Email looks good!
                                    </div>
                                    <div class="invalid-feedback">
                                        <i class="fas fa-exclamation-triangle text-danger"></i> Please provide a valid email address.
                                    </div>
                                </div>
                                <div id="editEmailFeedback" class="form-text"></div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" name="phone" id="editPhone">
                            </div>
                        </div>
                        <div class="col-md-6"></div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Role *</label>
                                <select class="form-select" name="role_id" id="editRole" required>
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?php echo $role['role_id']; ?>">
                                            <?php echo htmlspecialchars($role['role_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Please select a role.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Status</label>
                                <select class="form-select" name="status" id="editStatus">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="password" id="editPassword">
                            <button type="button" class="btn btn-outline-secondary toggle-password" data-target="#editPassword">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button type="button" class="btn btn-outline-primary generate-password-btn" data-target="#editPassword">
                                <i class="fas fa-key"></i> Generate
                            </button>
                        </div>
                        <small class="form-text text-muted">Leave blank to keep current password.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Update User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Top-of-form alert helpers
    function showFormAlert(selector, message, type = 'info') {
        const $alert = $(selector);
        if (!$alert.length) return;
        $alert.removeClass('d-none alert-success alert-danger alert-warning alert-info');
        let typeClass = 'alert-info';
        if (type === 'success') typeClass = 'alert-success';
        else if (type === 'error') typeClass = 'alert-danger';
        else if (type === 'warning') typeClass = 'alert-warning';
        $alert.addClass(typeClass).html(message);
        const $modalBody = $alert.closest('.modal-body');
        if ($modalBody.length) { $modalBody.scrollTop(0); }
    }

    function clearFormAlert(selector) {
        const $alert = $(selector);
        if ($alert.length) {
            $alert.addClass('d-none').removeClass('alert-success alert-danger alert-warning alert-info').empty();
        }
    }

    // Reset alerts and validation state when modals open
    $('#addUserModal').on('show.bs.modal', function() {
        clearFormAlert('#addUserFormAlert');
        $('#usernameFeedback, #emailFeedback').text('');
        $(this).find('.is-valid, .is-invalid').removeClass('is-valid is-invalid');
    });
    $('#editUserModal').on('show.bs.modal', function() {
        clearFormAlert('#editUserFormAlert');
        $('#editUsernameFeedback, #editEmailFeedback').text('');
        $(this).find('.is-valid, .is-invalid').removeClass('is-valid is-invalid');
    });
    // Select all checkbox functionality
    $('#selectAll').on('change', function() {
        $('.user-checkbox').prop('checked', this.checked);
    });
    
    // Individual checkbox change
    $('.user-checkbox').on('change', function() {
        const totalCheckboxes = $('.user-checkbox').length;
        const checkedCheckboxes = $('.user-checkbox:checked').length;
        
        $('#selectAll').prop('checked', totalCheckboxes === checkedCheckboxes);
        $('#selectAll').prop('indeterminate', checkedCheckboxes > 0 && checkedCheckboxes < totalCheckboxes);
    });
    
    // Bulk action form submission
    $('#bulkActionForm').on('submit', function(e) {
        e.preventDefault();
        
        const action = $('select[name="bulk_action"]').val();
        const selectedUsers = $('.user-checkbox:checked').length;
        
        if (!action) {
            showToast('Please select an action', 'warning');
            return;
        }
        
        if (selectedUsers === 0) {
            showToast('Please select at least one user', 'warning');
            return;
        }
        
        const actionText = action.charAt(0).toUpperCase() + action.slice(1);
        showConfirmation(
            `Are you sure you want to ${action} ${selectedUsers} selected user(s)?`,
            function() {
                const formData = new FormData();
                formData.append('action', 'bulk_action');
                formData.append('bulk_action', action);
                
                $('.user-checkbox:checked').each(function() {
                    formData.append('user_ids[]', $(this).val());
                });
                
                submitFormData('users.php', formData, function(response) {
                    if (response.success) {
                        location.reload();
                    }
                });
            }
        );
    });
    
    // Toggle user status
    $('.toggle-status-btn').on('click', function() {
        const userId = $(this).data('user-id');
        const currentStatus = $(this).data('current-status');
        const newStatus = currentStatus == 1 ? 0 : 1;
        
        showConfirmation(
            `Are you sure you want to ${newStatus == 1 ? 'activate' : 'deactivate'} this user?`,
            function() {
                const formData = new FormData();
                formData.append('action', 'toggle_status');
                formData.append('user_id', userId);
                formData.append('current_status', currentStatus);
                
                submitFormData('users.php', formData, function(response) {
                    if (response.success) {
                        location.reload();
                    }
                });
            }
        );
    });
    
    // Edit user form submission
    $('#editUserForm').on('submit', function(e) {
        e.preventDefault();
        const form = this;
        const formData = new FormData(form);
        formData.append('action', 'edit_user');

        // Show loading if available
        if (typeof showLoading === 'function') showLoading();

        fetch('users.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(r => r.json())
        .then(function(resp){
            if (typeof hideLoading === 'function') hideLoading();
            if (resp.success) {
                showFormAlert('#editUserFormAlert', resp.message || 'User updated successfully', 'success');
                setTimeout(function(){
                    $('#editUserModal').modal('hide');
                    location.reload();
                }, 800);
            } else {
                showFormAlert('#editUserFormAlert', resp.message || 'An error occurred', 'error');
            }
        })
        .catch(function(err){
            if (typeof hideLoading === 'function') hideLoading();
            showFormAlert('#editUserFormAlert', 'Network error occurred', 'error');
            console.error('AJAX Error:', err);
        });
    });
    
    // Email validation on blur handled by debounced checker below
    
    // Real-time email validation with debounced uniqueness check
    function debounce(fn, delay = 500) {
        let timer; return function(...args) {
            clearTimeout(timer);
            const ctx = this;
            timer = setTimeout(() => fn.apply(ctx, args), delay);
        };
    }
    
    function updateEmailFeedback($input, message = '', state = '') {
        const isEdit = $input.attr('id') === 'editEmail';
        const feedbackSelector = isEdit ? '#editEmailFeedback' : '#emailFeedback';
        const $feedback = $(feedbackSelector);
        $feedback.text(message || '');
        $feedback.removeClass('text-success text-danger text-warning');
        if (state === 'success') $feedback.addClass('text-success');
        if (state === 'error') $feedback.addClass('text-danger');
        if (state === 'warning') $feedback.addClass('text-warning');
    }
    
    function validateEmailFormat($input) {
        const val = $input.val().trim();
        const valid = isValidEmail(val);
        $input.toggleClass('is-valid', valid);
        $input.toggleClass('is-invalid', !valid && val.length > 0);
        if (!valid && val.length > 0) {
            updateEmailFeedback($input, 'Please enter a valid email address.', 'error');
        } else if (valid) {
            updateEmailFeedback($input, 'Email format looks good.', 'success');
        } else {
            updateEmailFeedback($input, '');
        }
        return valid;
    }
    
    const checkEmailAvailability = debounce(function($input) {
        const email = $input.val().trim();
        if (!isValidEmail(email)) return; // only check if format valid
        const userId = ($input.attr('id') === 'editEmail') ? ($('#editUserId').val() || 0) : 0;
        $.ajax({
            url: 'users.php',
            type: 'GET',
            data: { action: 'check_email', email: email, user_id: userId },
            dataType: 'json',
            success: function(response) {
                if (response.success && response.data && response.data.exists) {
                    $input.addClass('is-invalid').removeClass('is-valid');
                    updateEmailFeedback($input, 'This email is already registered. Please use a different one.', 'warning');
                } else {
                    // Only mark as valid if format is valid
                    if (isValidEmail(email)) {
                        $input.addClass('is-valid').removeClass('is-invalid');
                        updateEmailFeedback($input, 'Email is available.', 'success');
                    }
                }
            }
        });
    }, 500);
    
    $('#addUserEmail, #editEmail').on('input', function() {
        validateEmailFormat($(this));
        checkEmailAvailability($(this));
    }).on('blur', function() {
        validateEmailFormat($(this));
        checkEmailAvailability($(this));
    });

    // Username validation and uniqueness check
    function isValidUsername(username) {
        return /^[A-Za-z0-9._-]{3,30}$/.test(username);
    }

    function updateUsernameFeedback($input, message = '', state = '') {
        const isEdit = $input.attr('id') === 'editUsername';
        const feedbackSelector = isEdit ? '#editUsernameFeedback' : '#usernameFeedback';
        const $feedback = $(feedbackSelector);
        $feedback.text(message || '');
        $feedback.removeClass('text-success text-danger text-warning');
        if (state === 'success') $feedback.addClass('text-success');
        if (state === 'error') $feedback.addClass('text-danger');
        if (state === 'warning') $feedback.addClass('text-warning');
    }

    const checkUsernameAvailability = debounce(function($input) {
        const username = $input.val().trim();
        if (!isValidUsername(username)) return;
        const userId = ($input.attr('id') === 'editUsername') ? ($('#editUserId').val() || 0) : 0;
        $.ajax({
            url: 'users.php',
            type: 'GET',
            data: { action: 'check_username', username: username, user_id: userId },
            dataType: 'json',
            success: function(response) {
                if (response.success && response.data && response.data.exists) {
                    $input.addClass('is-invalid').removeClass('is-valid');
                    updateUsernameFeedback($input, 'This username is already taken. Please choose another.', 'warning');
                } else {
                    $input.addClass('is-valid').removeClass('is-invalid');
                    updateUsernameFeedback($input, 'Username is available.', 'success');
                }
            }
        });
    }, 500);

    $('#addUserUsername, #editUsername').on('input', function() {
        const $this = $(this);
        const value = $this.val().trim();
        const valid = isValidUsername(value);
        $this.toggleClass('is-valid', valid);
        $this.toggleClass('is-invalid', !valid && value.length > 0);
        if (!valid && value.length > 0) {
            updateUsernameFeedback($this, 'Username must be 3-30 characters and can include letters, numbers, dots, underscores, or hyphens.', 'error');
            return;
        } else if (valid) {
            updateUsernameFeedback($this, 'Username format looks good.', 'success');
        } else {
            updateUsernameFeedback($this, '');
        }
        checkUsernameAvailability($this);
    }).on('blur', function() {
        checkUsernameAvailability($(this));
    });

    // Ensure Edit modal populates username
    $(document).on('click', '.edit-user-btn', function() {
        const userId = $(this).data('user-id');
        $.get('users.php', { action: 'get_user', user_id: userId }, function(resp) {
            if (resp.success && resp.data) {
                $('#editUserId').val(resp.data.user_id);
                $('#editFirstName').val(resp.data.surname || '');
                $('#editLastName').val(resp.data.other_name || '');
                $('#editEmail').val(resp.data.email || '');
                $('#editPhone').val(resp.data.phone || '');
                $('#editRole').val(resp.data.role_id || '');
                $('#editStatus').val(resp.data.status || 'active');
                $('#editUsername').val(resp.data.username || '');
            }
        }, 'json');
    });
    
    // Ensure Add User Form always submits via AJAX
    $('#addUserForm').off('submit').on('submit', function(e) {
        e.preventDefault();
        e.stopImmediatePropagation();
        
        const form = this;
        
        // Validate form first
        if (!form.checkValidity()) {
            $(form).addClass('was-validated');
            return false;
        }
        
        const formData = new FormData(form);
        
        // Show loading
        if (typeof showLoading === 'function') {
            showLoading();
        }
        
        // AJAX request with required headers
        fetch('users.php', {
            method: 'POST',
            headers: { 
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        })
        .then(response => response.json())
        .then(function(data) {
            if (typeof hideLoading === 'function') {
                hideLoading();
            }
            
            if (data.success) {
                showFormAlert('#addUserFormAlert', data.message || 'User created successfully', 'success');
                // Keep the modal open briefly so the user can see the message
                setTimeout(function(){
                    $('#addUserModal').modal('hide');
                    // Reset form
                    form.reset();
                    $(form).removeClass('was-validated');
                    // Reload page after short delay
                    setTimeout(() => location.reload(), 300);
                }, 800);
            } else {
                showFormAlert('#addUserFormAlert', data.message || 'An error occurred', 'error');
            }
        })
        .catch(function(error) {
            if (typeof hideLoading === 'function') {
                hideLoading();
            }
            showFormAlert('#addUserFormAlert', 'Network error occurred', 'error');
            console.error('AJAX Error:', error);
        });
        
        return false;
    });

    // Password visibility toggle (works for both add and edit modals)
    $(document).off('click', '.toggle-password').on('click', '.toggle-password', function() {
        const targetSelector = $(this).data('target');
        const passwordField = $(targetSelector);
        const icon = $(this).find('i');
        if (passwordField.attr('type') === 'password') {
            passwordField.attr('type', 'text');
            icon.removeClass('fa-eye').addClass('fa-eye-slash');
        } else {
            passwordField.attr('type', 'password');
            icon.removeClass('fa-eye-slash').addClass('fa-eye');
        }
    });

    // Generate password button handler
    $(document).off('click', '.generate-password-btn').on('click', '.generate-password-btn', function() {
        const targetSelector = $(this).data('target');
        const passwordField = $(targetSelector);
        
        // Use global utility if available, else fallback simple generator
        let password = (typeof generateSecurePassword === 'function')
            ? generateSecurePassword(12)
            : (function(len){
                const charset = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
                let pwd = '';
                for (let i = 0; i < len; i++) {
                    pwd += charset.charAt(Math.floor(Math.random() * charset.length));
                }
                return pwd;
            })(12);
        
        passwordField.val(password);
        
        // Ensure the eye icon reflects visible state briefly to show the generated password
        const toggleButton = $(`.toggle-password[data-target="${targetSelector}"]`);
        const toggleIcon = toggleButton.find('i');
        passwordField.attr('type', 'text');
        toggleIcon.removeClass('fa-eye').addClass('fa-eye-slash');
        
        // After 3 seconds, hide it back (user can keep it visible by clicking the eye again)
        setTimeout(function() {
            // Only revert if the field is still text and toggle hasn't been clicked again
            if (passwordField.attr('type') === 'text') {
                passwordField.attr('type', 'password');
                toggleIcon.removeClass('fa-eye-slash').addClass('fa-eye');
            }
        }, 3000);
        
        const $modal = $(this).closest('.modal');
        let alertSelector = '#addUserFormAlert';
        if ($modal.length && $modal.attr('id') === 'editUserModal') {
            alertSelector = '#editUserFormAlert';
        } else if ($modal.length && $modal.attr('id') === 'addUserModal') {
            alertSelector = '#addUserFormAlert';
        }
        showFormAlert(alertSelector, 'Password generated successfully', 'success');
        setTimeout(function(){ clearFormAlert(alertSelector); }, 1500);
    });
});

function isValidEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}
</script>

<?php include '../includes/footer.php'; ?>