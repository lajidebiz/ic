<?php
/**
 * Advanced Middleware for Role-Based Access Control
 * EKSU International College Portal
 */

require_once __DIR__ . '/auth.php';

/**
 * Advanced permission checking with context
 */
class PermissionManager {
    private $db;
    private $currentUser;
    
    public function __construct() {
        global $db;
        $this->db = $db;
        $this->currentUser = getCurrentUser();
    }
    
    /**
     * Check if user has permission with optional context
     */
    public function hasPermission($permission, $context = []) {
        if (!$this->currentUser) {
            return false;
        }
        
        // Super Admin has all permissions
        if ($this->currentUser['role_id'] == 1) {
            return true;
        }
        
        // Check basic permission
        if (!hasPermission($permission)) {
            return false;
        }
        
        // Apply contextual checks
        return $this->checkContextualPermissions($permission, $context);
    }
    
    /**
     * Check contextual permissions (e.g., own records only)
     */
    private function checkContextualPermissions($permission, $context) {
        // Define permission contexts
        $permissionContexts = [
            'user_management' => [
                'own_profile_only' => ['Student', 'Teacher', 'Parent'],
                'department_only' => ['Teacher'],
                'class_only' => ['Teacher']
            ],
            'student_management' => [
                'own_children_only' => ['Parent'],
                'own_class_only' => ['Teacher']
            ],
            'finance_management' => [
                'own_records_only' => ['Student', 'Parent']
            ]
        ];
        
        $roleName = $this->currentUser['role_name'];
        
        // Check if permission has contextual restrictions for this role
        if (isset($permissionContexts[$permission])) {
            foreach ($permissionContexts[$permission] as $restriction => $roles) {
                if (in_array($roleName, $roles)) {
                    return $this->applyRestriction($restriction, $context);
                }
            }
        }
        
        return true;
    }
    
    /**
     * Apply specific restrictions
     */
    private function applyRestriction($restriction, $context) {
        switch ($restriction) {
            case 'own_profile_only':
                return isset($context['user_id']) && $context['user_id'] == $this->currentUser['user_id'];
                
            case 'own_children_only':
                if (isset($context['student_id'])) {
                    $student = $this->db->selectOne(
                        "SELECT parent_id FROM students WHERE student_id = ?",
                        [$context['student_id']]
                    );
                    return $student && $student['parent_id'] == $this->currentUser['user_id'];
                }
                return false;
                
            case 'own_class_only':
                if (isset($context['class_id'])) {
                    $class = $this->db->selectOne(
                        "SELECT class_teacher_id FROM classes WHERE class_id = ?",
                        [$context['class_id']]
                    );
                    return $class && $class['class_teacher_id'] == $this->currentUser['user_id'];
                }
                return false;
                
            case 'department_only':
                // Implement department-based restrictions if needed
                return true;
                
            default:
                return true;
        }
    }
    
    /**
     * Get user's accessible resources
     */
    public function getAccessibleResources($resourceType) {
        if (!$this->currentUser) {
            return [];
        }
        
        // Super Admin can access all resources
        if ($this->currentUser['role_id'] == 1) {
            return 'all';
        }
        
        $roleName = $this->currentUser['role_name'];
        
        switch ($resourceType) {
            case 'users':
                if (in_array($roleName, ['Admin'])) {
                    return 'all';
                } elseif (in_array($roleName, ['Teacher'])) {
                    // Teachers can see students in their classes
                    return $this->db->select(
                        "SELECT DISTINCT s.user_id FROM students s 
                         JOIN classes c ON s.class_id = c.class_id 
                         WHERE c.class_teacher_id = ?",
                        [$this->currentUser['user_id']]
                    );
                } elseif ($roleName == 'Parent') {
                    // Parents can see their children
                    return $this->db->select(
                        "SELECT user_id FROM students WHERE parent_id = ?",
                        [$this->currentUser['user_id']]
                    );
                }
                return [$this->currentUser['user_id']];
                
            case 'students':
                if (in_array($roleName, ['Admin', 'Accountant'])) {
                    return 'all';
                } elseif ($roleName == 'Teacher') {
                    return $this->db->select(
                        "SELECT s.student_id FROM students s 
                         JOIN classes c ON s.class_id = c.class_id 
                         WHERE c.class_teacher_id = ?",
                        [$this->currentUser['user_id']]
                    );
                } elseif ($roleName == 'Parent') {
                    return $this->db->select(
                        "SELECT student_id FROM students WHERE parent_id = ?",
                        [$this->currentUser['user_id']]
                    );
                }
                return [];
                
            case 'classes':
                if (in_array($roleName, ['Admin'])) {
                    return 'all';
                } elseif ($roleName == 'Teacher') {
                    return $this->db->select(
                        "SELECT class_id FROM classes WHERE class_teacher_id = ?",
                        [$this->currentUser['user_id']]
                    );
                }
                return [];
                
            default:
                return [];
        }
    }
    
    /**
     * Check if user can perform action on specific resource
     */
    public function canAccessResource($resourceType, $resourceId, $action = 'view') {
        $accessibleResources = $this->getAccessibleResources($resourceType);
        
        if ($accessibleResources === 'all') {
            return true;
        }
        
        if (is_array($accessibleResources)) {
            $ids = array_column($accessibleResources, $resourceType === 'users' ? 'user_id' : $resourceType . '_id');
            return in_array($resourceId, $ids);
        }
        
        return false;
    }
}

/**
 * Global permission manager instance
 */
$permissionManager = new PermissionManager();

/**
 * Enhanced middleware functions
 */

/**
 * Require permission with context
 */
function requirePermissionWithContext($permission, $context = []) {
    global $permissionManager;
    
    requireLogin();
    
    if (!$permissionManager->hasPermission($permission, $context)) {
        http_response_code(403);
        if (isAjaxRequest()) {
            echo json_encode(['success' => false, 'message' => 'Access denied']);
            exit;
        } else {
            if (!defined('INCLUDED_FROM_PAGE')) {
                define('INCLUDED_FROM_PAGE', true);
            }
            include __DIR__ . '/../errors/403.php';
            exit;
        }
    }
}

/**
 * Check if user can access specific resource
 */
function canAccessResource($resourceType, $resourceId, $action = 'view') {
    global $permissionManager;
    return $permissionManager->canAccessResource($resourceType, $resourceId, $action);
}



/**
 * Middleware for API endpoints
 */
function apiMiddleware($requiredPermission, $context = []) {
    // Set JSON content type
    header('Content-Type: application/json');
    
    // Check if request is AJAX
    if (!isAjaxRequest()) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }
    
    // Check authentication
    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Authentication required']);
        exit;
    }
    
    // Check session timeout
    if (!checkSessionTimeout()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Session expired']);
        exit;
    }
    
    // Check permission
    global $permissionManager;
    if (!$permissionManager->hasPermission($requiredPermission, $context)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
        exit;
    }
}

/**
 * Rate limiting middleware
 */
function rateLimitMiddleware($action, $maxAttempts = 10, $timeWindow = 300) {
    $key = 'rate_limit_' . $action . '_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    
    if (isset($_SESSION[$key])) {
        $attempts = $_SESSION[$key];
        if ($attempts['count'] >= $maxAttempts && (time() - $attempts['first_attempt']) < $timeWindow) {
            http_response_code(429);
            if (isAjaxRequest()) {
                echo json_encode([
                    'success' => false, 
                    'message' => 'Too many attempts. Please try again later.',
                    'retry_after' => $timeWindow - (time() - $attempts['first_attempt'])
                ]);
            } else {
                if (!defined('INCLUDED_FROM_PAGE')) {
                    define('INCLUDED_FROM_PAGE', true);
                }
                include __DIR__ . '/../errors/429.php';
            }
            exit;
        }
        
        // Reset if time window has passed
        if ((time() - $attempts['first_attempt']) >= $timeWindow) {
            unset($_SESSION[$key]);
        }
    }
    
    // Increment attempt counter
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['count' => 1, 'first_attempt' => time()];
    } else {
        $_SESSION[$key]['count']++;
    }
}

/**
 * CSRF protection middleware
 */
function csrfMiddleware() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        
        if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            if (isAjaxRequest()) {
                echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
            } else {
                if (!defined('INCLUDED_FROM_PAGE')) {
                    define('INCLUDED_FROM_PAGE', true);
                }
                include __DIR__ . '/../errors/403.php';
            }
            exit;
        }
    }
}



/**
 * Input validation middleware
 */
function validateInput($rules) {
    $errors = [];
    
    foreach ($rules as $field => $rule) {
        $value = $_POST[$field] ?? $_GET[$field] ?? null;
        
        // Required check
        if (isset($rule['required']) && $rule['required'] && empty($value)) {
            $errors[$field] = ucfirst($field) . ' is required';
            continue;
        }
        
        // Skip other validations if field is empty and not required
        if (empty($value)) {
            continue;
        }
        
        // Type validation
        if (isset($rule['type'])) {
            switch ($rule['type']) {
                case 'email':
                    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $errors[$field] = 'Invalid email format';
                    }
                    break;
                case 'int':
                    if (!filter_var($value, FILTER_VALIDATE_INT)) {
                        $errors[$field] = 'Must be a valid integer';
                    }
                    break;
                case 'url':
                    if (!filter_var($value, FILTER_VALIDATE_URL)) {
                        $errors[$field] = 'Invalid URL format';
                    }
                    break;
            }
        }
        
        // Length validation
        if (isset($rule['min_length']) && strlen($value) < $rule['min_length']) {
            $errors[$field] = ucfirst($field) . ' must be at least ' . $rule['min_length'] . ' characters';
        }
        
        if (isset($rule['max_length']) && strlen($value) > $rule['max_length']) {
            $errors[$field] = ucfirst($field) . ' must not exceed ' . $rule['max_length'] . ' characters';
        }
        
        // Pattern validation
        if (isset($rule['pattern']) && !preg_match($rule['pattern'], $value)) {
            $errors[$field] = isset($rule['pattern_message']) ? $rule['pattern_message'] : 'Invalid format';
        }
    }
    
    if (!empty($errors)) {
        http_response_code(400);
        if (isAjaxRequest()) {
            echo json_encode(['success' => false, 'errors' => $errors]);
        } else {
            $_SESSION['validation_errors'] = $errors;
            header('Location: ' . $_SERVER['HTTP_REFERER']);
        }
        exit;
    }
}

/**
 * Security headers middleware
 */
function securityHeaders() {
    // Prevent clickjacking
    header('X-Frame-Options: DENY');
    
    // Prevent MIME type sniffing
    header('X-Content-Type-Options: nosniff');
    
    // Enable XSS protection
    header('X-XSS-Protection: 1; mode=block');
    
    // Strict transport security (if HTTPS)
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    
    // Content Security Policy
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; font-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; img-src 'self' data: https:;");
}

/**
 * Apply security headers by default
 */
securityHeaders();
?>