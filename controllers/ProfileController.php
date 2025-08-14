<?php
/**
 * Profile Controller - Main controller for profile management
 * Handles routing and common profile operations
 */

require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

class ProfileController {
    protected $db;
    protected $currentUser;
    
    public function __construct() {
        $this->db = new Database();
        $this->currentUser = getCurrentUser();
    }
    
    /**
     * Route profile requests to appropriate controller
     */
    public function handleRequest() {
        $action = $_REQUEST['action'] ?? 'view';
        $userId = (int)($_REQUEST['user_id'] ?? $_SESSION['user_id']);
        
        // Get user role
        $userRole = $this->getUserRole($userId);
        
        // Route to appropriate controller
        switch($userRole) {
            case 'Student':
                $controller = new StudentProfileController();
                break;
            case 'Teacher':
                $controller = new TeacherProfileController();
                break;
            case 'Parent':
                $controller = new ParentProfileController();
                break;
            default:
                $controller = new StaffProfileController();
                break;
        }
        
        return $controller->handleAction($action, $userId);
    }
    
    /**
     * Get user role by user ID
     */
    protected function getUserRole($userId) {
        $result = $this->db->selectOne(
            "SELECT r.role_name FROM users u 
             JOIN roles r ON u.role_id = r.role_id 
             WHERE u.user_id = ?", 
            [$userId]
        );
        return $result['role_name'] ?? 'Guest';
    }
    
    /**
     * Check if user can edit profile
     */
    protected function canEditProfile($targetUserId) {
        $isOwnProfile = ($targetUserId === $_SESSION['user_id']);
        return $isOwnProfile ? hasPermission('profile_edit_own') : 
               (hasPermission('profile_edit_others') || hasPermission('profile_management'));
    }
    
    /**
     * Get common profile data
     */
    protected function getBaseProfile($userId) {
        return $this->db->selectOne(
            "SELECT u.*, r.role_name 
             FROM users u 
             JOIN roles r ON u.role_id = r.role_id 
             WHERE u.user_id = ?", 
            [$userId]
        );
    }
    
    /**
     * Update common profile fields
     */
    protected function updateBaseProfile($userId, $data) {
        $updateFields = [
            'surname' => trim($data['surname'] ?? ''),
            'other_name' => trim($data['other_name'] ?? ''),
            'email' => trim($data['email'] ?? ''),
            'phone' => trim($data['phone'] ?? ''),
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => !empty($data['date_of_birth']) ? $data['date_of_birth'] : null,
            'address' => trim($data['address'] ?? ''),
            'city' => trim($data['city'] ?? ''),
            'state' => trim($data['state'] ?? ''),
            'country' => trim($data['country'] ?? 'Nigeria'),
            'nationality' => trim($data['nationality'] ?? 'Nigerian'),
            'religion' => trim($data['religion'] ?? ''),
            'blood_group' => trim($data['blood_group'] ?? ''),
            'marital_status' => $data['marital_status'] ?? null,
            'alternate_phone' => trim($data['alternate_phone'] ?? ''),
            'emergency_contact_name' => trim($data['emergency_contact_name'] ?? ''),
            'emergency_contact_phone' => trim($data['emergency_contact_phone'] ?? ''),
            'bio' => trim($data['bio'] ?? ''),
            'updated_at' => date('Y-m-d H:i:s')
        ];
        
        // Build update query
        $setClause = [];
        $params = [];
        
        foreach ($updateFields as $field => $value) {
            $setClause[] = "$field = ?";
            $params[] = $value;
        }
        
        $params[] = $userId;
        
        $sql = "UPDATE users SET " . implode(', ', $setClause) . " WHERE user_id = ?";
        return $this->db->update($sql, $params);
    }
    
    /**
     * Validate common fields
     */
    protected function validateBaseFields($data) {
        $errors = [];
        
        if (empty(trim($data['surname'] ?? ''))) {
            $errors[] = 'Surname is required';
        }
        
        if (empty(trim($data['other_name'] ?? ''))) {
            $errors[] = 'Other name is required';
        }
        
        $email = trim($data['email'] ?? '');
        if (empty($email)) {
            $errors[] = 'Email is required';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format';
        }
        
        return $errors;
    }
}