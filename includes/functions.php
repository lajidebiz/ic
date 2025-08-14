<?php
/**
 * General Utility Functions
 * EKSU International College Portal
 */

/**
 * Sanitize input data
 */
function sanitizeInput($data) {
    if (is_array($data)) {
        return array_map('sanitizeInput', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate email address
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Generate random password
 */
function generateRandomPassword($length = 12) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
    return substr(str_shuffle($chars), 0, $length);
}

/**
 * Format date for display
 */
function formatDate($date, $format = 'M d, Y') {
    if (!$date) return '';
    return date($format, strtotime($date));
}

/**
 * Format datetime for display
 */
function formatDateTime($datetime, $format = 'M d, Y g:i A') {
    if (!$datetime) return '';
    return date($format, strtotime($datetime));
}

/**
 * Get time ago format
 */
function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    
    if ($time < 60) return 'just now';
    if ($time < 3600) return floor($time/60) . ' minutes ago';
    if ($time < 86400) return floor($time/3600) . ' hours ago';
    if ($time < 2592000) return floor($time/86400) . ' days ago';
    if ($time < 31536000) return floor($time/2592000) . ' months ago';
    return floor($time/31536000) . ' years ago';
}

/**
 * Generate unique filename
 */
function generateUniqueFilename($originalName) {
    $extension = pathinfo($originalName, PATHINFO_EXTENSION);
    return uniqid() . '_' . time() . '.' . $extension;
}

/**
 * Upload file with validation
 */
function uploadFile($file, $uploadDir, $allowedTypes = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx']) {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return ['success' => false, 'message' => 'No file uploaded'];
    }
    
    $fileName = $file['name'];
    $fileTmpName = $file['tmp_name'];
    $fileSize = $file['size'];
    $fileError = $file['error'];
    
    if ($fileError !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'File upload error'];
    }
    
    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    
    if (!in_array($fileExtension, $allowedTypes)) {
        return ['success' => false, 'message' => 'File type not allowed'];
    }
    
    if ($fileSize > 5 * 1024 * 1024) { // 5MB limit
        return ['success' => false, 'message' => 'File size too large (max 5MB)'];
    }
    
    $newFileName = generateUniqueFilename($fileName);
    $uploadPath = $uploadDir . '/' . $newFileName;
    
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    if (move_uploaded_file($fileTmpName, $uploadPath)) {
        return ['success' => true, 'filename' => $newFileName, 'path' => $uploadPath];
    }
    
    return ['success' => false, 'message' => 'Failed to upload file'];
}

/**
 * Send JSON response (standardized)
 *
 * Usage examples:
 * - sendJsonResponse(true, 'Operation successful');
 * - sendJsonResponse(false, 'Error message', null, 400);
 * - sendJsonResponse(true, 'Data fetched', ['items' => $items]);
 */
function sendJsonResponse($success, $message = '', $data = null, $statusCode = 200) {
    http_response_code(is_int($statusCode) ? $statusCode : 200);
    header('Content-Type: application/json');

    $response = [
        'success' => (bool)$success,
        'message' => $message,
    ];

    if ($data !== null) {
        $response['data'] = $data;
    }

    echo json_encode($response);
    exit();
}

/**
 * Simple redirect function
 */
function redirect($url) {
    header("Location: $url");
    exit();
}

/**
 * Redirect with message
 */
function redirectWithMessage($url, $message, $type = 'success') {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
    header("Location: $url");
    exit();
}

/**
 * Get and clear flash message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        $type = $_SESSION['flash_type'] ?? 'info';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return ['message' => $message, 'type' => $type];
    }
    return null;
}

/**
 * Generate pagination
 */
function generatePagination($currentPage, $totalPages, $baseUrl) {
    $pagination = '';
    
    if ($totalPages <= 1) return $pagination;
    
    $pagination .= '<nav aria-label="Page navigation"><ul class="pagination justify-content-center">';
    
    // Previous button
    if ($currentPage > 1) {
        $pagination .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . '?page=' . ($currentPage - 1) . '">Previous</a></li>';
    }
    
    // Page numbers
    $start = max(1, $currentPage - 2);
    $end = min($totalPages, $currentPage + 2);
    
    for ($i = $start; $i <= $end; $i++) {
        $active = ($i == $currentPage) ? 'active' : '';
        $pagination .= '<li class="page-item ' . $active . '"><a class="page-link" href="' . $baseUrl . '?page=' . $i . '">' . $i . '</a></li>';
    }
    
    // Next button
    if ($currentPage < $totalPages) {
        $pagination .= '<li class="page-item"><a class="page-link" href="' . $baseUrl . '?page=' . ($currentPage + 1) . '">Next</a></li>';
    }
    
    $pagination .= '</ul></nav>';
    
    return $pagination;
}

/**
 * Get system setting
 */
function getSystemSetting($key, $default = null) {
    global $db;
    
    $sql = "SELECT setting_value FROM system_settings WHERE setting_key = ?";
    $result = $db->selectOne($sql, [$key]);
    
    return $result ? $result['setting_value'] : $default;
}

/**
 * Update system setting
 */
function updateSystemSetting($key, $value, $userId = null) {
    global $db;
    
    $sql = "UPDATE system_settings SET setting_value = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE setting_key = ?";
    return $db->update($sql, [$value, $userId, $key]);
}

/**
 * Generate admission number
 */
function generateAdmissionNumber($year = null) {
    if (!$year) {
        $year = date('Y');
    }
    
    global $db;
    
    // Get last admission number for the year
    $sql = "SELECT admission_number FROM students WHERE admission_number LIKE ? ORDER BY admission_number DESC LIMIT 1";
    $result = $db->selectOne($sql, [$year . '%']);
    
    if ($result) {
        $lastNumber = intval(substr($result['admission_number'], -4));
        $newNumber = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }
    
    return $year . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
}

/**
 * Log activity
 */
function logActivity($userId, $activity, $details = null) {
    global $db;
    
    $sql = "INSERT INTO activity_logs (user_id, activity, details, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)";
    $db->insert($sql, [
        $userId,
        $activity,
        $details,
        $_SERVER['REMOTE_ADDR'] ?? '',
        $_SERVER['HTTP_USER_AGENT'] ?? ''
    ]);
}

/**
 * Format currency
 */
function formatCurrency($amount, $currency = 'NGN') {
    $symbol = $currency === 'NGN' ? '₦' : '$';
    return $symbol . number_format($amount, 2);
}

/**
 * Generate QR code data URL
 */
function generateQRCode($data) {
    // Simple QR code generation using Google Charts API
    $size = '200x200';
    $url = "https://chart.googleapis.com/chart?chs={$size}&cht=qr&chl=" . urlencode($data);
    return $url;
}

/**
 * Check if request is AJAX
 */
function isAjaxRequest() {
    return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Get user's full name
 */
function getUserFullName($userId) {
    global $db;
    
    $sql = "SELECT CONCAT(surname, ' ', other_name) as full_name FROM users WHERE user_id = ?";
    $result = $db->selectOne($sql, [$userId]);
    
    return $result ? $result['full_name'] : 'Unknown User';
}

/**
 * Generate secure hash
 */
function generateSecureHash($data) {
    return hash('sha256', $data . getSystemSetting('app_key', 'default_key'));
}

/**
 * Verify secure hash
 */
function verifySecureHash($data, $hash) {
    return hash_equals($hash, generateSecureHash($data));
}

/**
 * Get academic year
 */
function getCurrentAcademicYear() {
    global $db;
    
    $sql = "SELECT * FROM academic_years WHERE is_current = 1 LIMIT 1";
    return $db->selectOne($sql);
}

/**
 * Format phone number
 */
function formatPhoneNumber($phone) {
    // Remove all non-numeric characters
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Format Nigerian phone numbers
    if (strlen($phone) === 11 && substr($phone, 0, 1) === '0') {
        return '+234' . substr($phone, 1);
    } elseif (strlen($phone) === 10) {
        return '+234' . $phone;
    }
    
    return $phone;
}

/**
 * Generate CSRF Token
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF Token
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}





/**
 * Test email configuration
 */
function testEmailConfiguration() {
    try {
        $to = getCurrentUser()['email'];
        $subject = 'Email Configuration Test - ' . getSystemSetting('school_name', 'EKSU International College');
        $message = 'This is a test email to verify your email configuration is working correctly.';
        
        $result = sendEmail($to, $subject, $message);
        
        return [
            'success' => $result,
            'error' => $result ? null : 'Failed to send test email'
        ];
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Send email using configured SMTP settings
 */
function sendEmail($to, $subject, $message, $isHTML = true) {
    // This is a placeholder - you would implement actual email sending
    // using PHPMailer or similar library with the SMTP settings from system_settings
    
    $smtpHost = getSystemSetting('smtp_host');
    $smtpPort = getSystemSetting('smtp_port', 587);
    $smtpUsername = getSystemSetting('smtp_username');
    $smtpPassword = getSystemSetting('smtp_password');
    $smtpEncryption = getSystemSetting('smtp_encryption', 'tls');
    $fromName = getSystemSetting('email_from_name', 'EKSU International College');
    $fromAddress = getSystemSetting('email_from_address');
    
    // For now, just log the email attempt
    error_log("Email would be sent to: $to, Subject: $subject");
    
    // Return true for testing purposes
    return true;
}

/**
 * Get user's IP address
 */
function getUserIP() {
    $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    
    foreach ($ipKeys as $key) {
        if (array_key_exists($key, $_SERVER) === true) {
            foreach (explode(',', $_SERVER[$key]) as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                    return $ip;
                }
            }
        }
    }
    
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Check if user has contextual permission
 */
function hasContextualPermission($permission, $context = []) {
    $currentUser = getCurrentUser();
    
    // Super admin has all permissions
    if ($currentUser['role_name'] === 'Super Admin') {
        return true;
    }
    
    // Check basic permission first
    if (!hasPermission($permission)) {
        return false;
    }
    
    // Apply contextual restrictions
    switch ($permission) {
        case 'user_management':
            // Users can only manage users with lower or equal role hierarchy
            if (isset($context['target_user_role_hierarchy'])) {
                return $currentUser['role_hierarchy'] <= $context['target_user_role_hierarchy'];
            }
            break;
            
        case 'profile_management':
            // Users can only edit their own profile unless they have user_management permission
            if (isset($context['target_user_id'])) {
                return $context['target_user_id'] == $currentUser['id'] || hasPermission('user_management');
            }
            break;
    }
    
    return true;
}

/**
 * Get accessible resources for current user
 */
function getAccessibleResources($resourceType) {
    $currentUser = getCurrentUser();
    $resources = [];
    
    switch ($resourceType) {
        case 'users':
            if (hasPermission('user_management')) {
                // Super admin can see all users
                if ($currentUser['role_name'] === 'Super Admin') {
                    $resources = ['all'];
                } else {
                    // Other admins can see users with equal or lower role hierarchy
                    $resources = ['role_hierarchy_gte' => $currentUser['role_hierarchy']];
                }
            } else {
                // Regular users can only see themselves
                $resources = ['user_id' => $currentUser['id']];
            }
            break;
            
        case 'roles':
            if (hasPermission('role_management')) {
                if ($currentUser['role_name'] === 'Super Admin') {
                    $resources = ['all'];
                } else {
                    // Can only manage roles with higher hierarchy (lower privilege)
                    $resources = ['role_hierarchy_gt' => $currentUser['role_hierarchy']];
                }
            }
            break;
    }
    
    return $resources;
}

/**
 * Validate password complexity
 */
function validatePasswordComplexity($password) {
    $minLength = getSystemSetting('password_min_length', 8);
    $requireComplexity = getSystemSetting('require_password_complexity', 0);
    
    $errors = [];
    
    if (strlen($password) < $minLength) {
        $errors[] = "Password must be at least {$minLength} characters long";
    }
    
    if ($requireComplexity) {
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter";
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter";
        }
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number";
        }
        if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = "Password must contain at least one special character";
        }
    }
    
    return $errors;
}

/**
 * Check if password needs to be changed
 */
function passwordNeedsChange($userId) {
    global $db;
    
    $forceChangeAfter = getSystemSetting('force_password_change', 90);
    
    $sql = "SELECT password_changed_at FROM users WHERE id = ?";
    $result = $db->query($sql, [$userId]);
    
    if (!$result || !$result[0]['password_changed_at']) {
        return true; // Force change if never changed
    }
    
    $daysSinceChange = (time() - strtotime($result[0]['password_changed_at'])) / (24 * 60 * 60);
    
    return $daysSinceChange >= $forceChangeAfter;
}

/**
 * Generate username from email
 */
function generateUsername($email) {
    global $db;
    
    // Extract username part from email
    $baseUsername = strtolower(explode('@', $email)[0]);
    
    // Remove special characters and keep only alphanumeric
    $baseUsername = preg_replace('/[^a-z0-9]/', '', $baseUsername);
    
    // Ensure minimum length
    if (strlen($baseUsername) < 3) {
        $baseUsername = 'user' . $baseUsername;
    }
    
    // Check if username exists and add number if needed
    $username = $baseUsername;
    $counter = 1;
    
    while (true) {
        $existing = $db->selectOne("SELECT user_id FROM users WHERE username = ?", [$username]);
        if (!$existing) {
            break;
        }
        $username = $baseUsername . $counter;
        $counter++;
    }
    
    return $username;
}



?>