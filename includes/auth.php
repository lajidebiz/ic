<?php
/**
 * Authentication Functions
 * EKSU International College Portal
 */

require_once __DIR__ . '/../config/database.php';

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Get current logged in user data
 */
function getCurrentUser() {
    global $db;
    
    if (!isLoggedIn()) {
        return false;
    }
    
    $sql = "SELECT u.*, r.role_name FROM users u 
            LEFT JOIN roles r ON u.role_id = r.role_id 
            WHERE u.user_id = ? AND u.is_active = 1";
    
    return $db->selectOne($sql, [$_SESSION['user_id']]);
}

/**
 * Get user role information
 */
function getUserRole($role_id) {
    global $db;
    
    $sql = "SELECT * FROM roles WHERE role_id = ?";
    return $db->selectOne($sql, [$role_id]);
}

/**
 * Check if user has specific permission
 */
function hasPermission($permission_name, $user_id = null) {
    global $db;
    
    if (!$user_id) {
        if (!isLoggedIn()) return false;
        $user_id = $_SESSION['user_id'];
    }
    
    $sql = "SELECT COUNT(*) as count FROM users u
            JOIN role_permissions rp ON u.role_id = rp.role_id
            JOIN permissions p ON rp.permission_id = p.permission_id
            WHERE u.user_id = ? AND p.permission_name = ? AND u.is_active = 1";
    
    $result = $db->selectOne($sql, [$user_id, $permission_name]);
    return $result && $result['count'] > 0;
}

/**
 * Authenticate user login
 */
function authenticateUser($username, $password) {
    global $db;
    
    // Get user by username or email
    $sql = "SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1";
    $user = $db->selectOne($sql, [$username, $username]);
    
    if (!$user) {
        logLoginAttempt(null, $_SERVER['REMOTE_ADDR'], 'failed', 'User not found');
        return false;
    }
    
    // Verify password
    if (!password_verify($password, $user['password_hash'])) {
        logLoginAttempt($user['user_id'], $_SERVER['REMOTE_ADDR'], 'failed', 'Invalid password');
        return false;
    }
    
    // Create session
    $_SESSION['user_id'] = $user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role_id'] = $user['role_id'];
    $_SESSION['full_name'] = (isset($user['surname']) ? $user['surname'] : '') . ' ' . (isset($user['other_name']) ? $user['other_name'] : '');
    $_SESSION['login_time'] = time();
    
    // Update last login
    $updateSql = "UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE user_id = ?";
    $db->update($updateSql, [$user['user_id']]);
    
    // Log successful login
    logLoginAttempt($user['user_id'], $_SERVER['REMOTE_ADDR'], 'success');
    
    // Log audit trail
    logAuditTrail($user['user_id'], 'login', 'users', $user['user_id']);
    
    return $user;
}

/**
 * Logout user
 */
function logoutUser() {
    global $db;
    
    if (isLoggedIn()) {
        // Log logout
        logAuditTrail($_SESSION['user_id'], 'logout', 'users', $_SESSION['user_id']);
        
        // Update login history with logout time
        $sql = "UPDATE login_history SET logout_time = CURRENT_TIMESTAMP, 
                session_duration = TIMESTAMPDIFF(SECOND, login_time, CURRENT_TIMESTAMP)
                WHERE user_id = ? AND logout_time IS NULL 
                ORDER BY login_time DESC LIMIT 1";
        $db->update($sql, [$_SESSION['user_id']]);
    }
    
    // Destroy session
    session_destroy();
    session_start();
}

/**
 * Register new user
 */
function registerUser($userData) {
    global $db;
    
    // Validate required fields
    $required = ['username', 'email', 'password', 'first_name', 'last_name'];
    foreach ($required as $field) {
        if (empty($userData[$field])) {
            return ['success' => false, 'message' => ucfirst($field) . ' is required'];
        }
    }
    
    // Check if username exists
    $sql = "SELECT user_id FROM users WHERE username = ?";
    if ($db->selectOne($sql, [$userData['username']])) {
        return ['success' => false, 'message' => 'Username already exists'];
    }
    
    // Check if email exists
    $sql = "SELECT user_id FROM users WHERE email = ?";
    if ($db->selectOne($sql, [$userData['email']])) {
        return ['success' => false, 'message' => 'Email already exists'];
    }
    
    // Hash password
    $passwordHash = password_hash($userData['password'], PASSWORD_DEFAULT);
    
    // Insert user
    $sql = "INSERT INTO users (username, email, password_hash, surname, other_name, phone, role_id)
           VALUES (?, ?, ?, ?, ?, ?, ?)";
    
    $userId = $db->insert($sql, [
        $userData['username'],
        $userData['email'],
        $passwordHash,
        $userData['first_name'],
        $userData['last_name'],
        isset($userData['phone']) ? $userData['phone'] : null,
        isset($userData['role_id']) ? $userData['role_id'] : 3 // Default to guest role
    ]);
    
    if ($userId) {
        // Log audit trail
        logAuditTrail(null, 'user_registration', 'users', $userId, null, $userData);
        return ['success' => true, 'message' => 'User registered successfully', 'user_id' => $userId];
    }
    
    return ['success' => false, 'message' => 'Registration failed'];
}

/**
 * Update user profile
 */
function updateUserProfile($userId, $userData) {
    global $db;
    
    // Get current user data for audit
    $currentUser = $db->selectOne("SELECT * FROM users WHERE user_id = ?", [$userId]);
    
    $sql = "UPDATE users SET surname = ?, other_name = ?, email = ?, phone = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?";
    
    $result = $db->update($sql, [
        $userData['first_name'],
        $userData['last_name'],
        $userData['email'],
        $userData['phone'],
        $userId
    ]);
    
    if ($result) {
        // Log audit trail
        logAuditTrail(isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null, 'profile_update', 'users', $userId, $currentUser, $userData);
        return ['success' => true, 'message' => 'Profile updated successfully'];
    }
    
    return ['success' => false, 'message' => 'Profile update failed'];
}

/**
 * Change user password
 */
function changePassword($userId, $currentPassword, $newPassword) {
    global $db;
    
    // Get current user
    $user = $db->selectOne("SELECT password_hash FROM users WHERE user_id = ?", [$userId]);
    
    if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
        return ['success' => false, 'message' => 'Current password is incorrect'];
    }
    
    // Update password
    $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $sql = "UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE user_id = ?";
    
    $result = $db->update($sql, [$newPasswordHash, $userId]);
    
    if ($result) {
        // Log audit trail
        logAuditTrail(isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null, 'password_change', 'users', $userId);
        return ['success' => true, 'message' => 'Password changed successfully'];
    }
    
    return ['success' => false, 'message' => 'Password change failed'];
}

/**
 * Log login attempts
 */
function logLoginAttempt($userId, $ipAddress, $status, $notes = null) {
    global $db;
    
    $sql = "INSERT INTO login_history (user_id, ip_address, user_agent, login_status) VALUES (?, ?, ?, ?)";
    $db->insert($sql, [$userId, $ipAddress, isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', $status]);
}

/**
 * Log audit trail
 */
function logAuditTrail($userId, $action, $tableName, $recordId, $oldValues = null, $newValues = null) {
    global $db;
    
    $sql = "INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    
    $db->insert($sql, [
        $userId,
        $action,
        $tableName,
        $recordId,
        $oldValues ? json_encode($oldValues) : null,
        $newValues ? json_encode($newValues) : null,
        isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '',
        isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : ''
    ]);
}

/**
 * Generate secure token
 */
function generateSecureToken($length = 32) {
    return bin2hex(random_bytes($length));
}

/**
 * Check session timeout
 */
function checkSessionTimeout() {
    $timeout = 3600; // 1 hour default
    
    if (isset($_SESSION['login_time'])) {
        if (time() - $_SESSION['login_time'] > $timeout) {
            logoutUser();
            return false;
        }
        // Update last activity time
        $_SESSION['login_time'] = time();
    }
    
    return true;
}

/**
 * Require login - redirect if not logged in
 */
function requireLogin() {
    if (!isLoggedIn() || !checkSessionTimeout()) {
        if (isAjaxRequest()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Authentication required', 'redirect' => '/ic/auth/login.php']);
            exit();
        } else {
            header('Location: /ic/auth/login.php');
            exit();
        }
    }
}

/**
 * Require permission - show error if user doesn't have permission
 */
function requirePermission($permission) {
    requireLogin();
    
    if (!hasPermission($permission)) {
        http_response_code(403);
        if (isAjaxRequest()) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
            exit();
        } else {
            include __DIR__ . '/../errors/403.php';
            exit();
        }
    }
}
?>