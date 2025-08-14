<?php
/**
 * Parent Profile Controller
 * Handles parent-specific profile operations
 */

require_once 'ProfileController.php';

class ParentProfileController extends ProfileController {
    
    /**
     * Handle parent profile actions
     */
    public function handleAction($action, $userId) {
        switch($action) {
            case 'view':
                return $this->viewProfile($userId);
            case 'edit':
                return $this->editProfile($userId);
            case 'update':
                return $this->updateProfile($userId, $_POST);
            case 'get_profile':
                return $this->getProfileData($userId);
            case 'get_children':
                return $this->getChildrenData($userId);
            default:
                return ['success' => false, 'message' => 'Invalid action'];
        }
    }
    
    /**
     * Get parent profile data
     */
    public function getProfileData($userId) {
        $profile = $this->db->selectOne(
            "SELECT u.*, r.role_name, p.occupation, p.workplace, p.relationship_to_student,
                    p.marital_status, p.spouse_name, p.spouse_phone, p.spouse_email,
                    p.annual_income, p.education_level, p.preferred_contact_method,
                    p.status as parent_status
             FROM users u 
             JOIN roles r ON u.role_id = r.role_id 
             LEFT JOIN parents p ON u.user_id = p.user_id 
             WHERE u.user_id = ?", 
            [$userId]
        );
        
        if ($profile) {
            // Get children information
            $children = $this->getChildrenData($userId);
            $profile['children'] = $children['children'] ?? [];
            
            return ['success' => true, 'profile' => $profile];
        }
        
        return ['success' => false, 'message' => 'Parent profile not found'];
    }
    
    /**
     * Get children data for parent
     */
    public function getChildrenData($userId) {
        $children = $this->db->select(
            "SELECT s.student_id, u.user_id, u.surname, u.other_name, u.email, u.phone,
                    s.admission_number, s.current_level, s.graduation_year, s.status,
                    c.class_name, c.class_level
             FROM students s
             JOIN users u ON s.user_id = u.user_id
             LEFT JOIN classes c ON s.class_id = c.class_id
             WHERE s.parent_id = ?
             ORDER BY u.surname, u.other_name", 
            [$userId]
        );
        
        return ['success' => true, 'children' => $children];
    }
    
    /**
     * Update parent profile
     */
    public function updateProfile($userId, $data) {
        try {
            // Validate parent-specific fields
            $errors = $this->validateParentFields($data);
            if (!empty($errors)) {
                return ['success' => false, 'message' => implode(', ', $errors)];
            }
            
            $this->db->beginTransaction();
            
            // Update base user fields
            $baseResult = $this->updateBaseProfile($userId, $data);
            if (!$baseResult) {
                throw new Exception('Failed to update base profile');
            }
            
            // Update parent-specific fields
            $parentResult = $this->updateParentFields($userId, $data);
            if (!$parentResult) {
                throw new Exception('Failed to update parent fields');
            }
            
            // Update profile completion percentage
            $this->updateProfileCompletion($userId);
            
            $this->db->commit();
            return ['success' => true, 'message' => 'Parent profile updated successfully'];
            
        } catch (Exception $e) {
            $this->db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Update parent-specific fields
     */
    private function updateParentFields($userId, $data) {
        // Check if parent record exists
        $parentExists = $this->db->selectOne(
            "SELECT parent_id FROM parents WHERE user_id = ?", 
            [$userId]
        );
        
        if (!$parentExists) {
            // Create parent record if it doesn't exist
            return $this->createParentRecord($userId, $data);
        }
        
        // Update existing parent record
        $updateFields = [];
        $params = [];
        
        if (!empty($data['occupation'])) {
            $updateFields[] = 'occupation = ?';
            $params[] = trim($data['occupation']);
        }
        
        if (!empty($data['workplace'])) {
            $updateFields[] = 'workplace = ?';
            $params[] = trim($data['workplace']);
        }
        
        if (!empty($data['relationship_to_student'])) {
            $updateFields[] = 'relationship_to_student = ?';
            $params[] = trim($data['relationship_to_student']);
        }
        
        if (!empty($data['marital_status'])) {
            $updateFields[] = 'marital_status = ?';
            $params[] = trim($data['marital_status']);
        }
        
        if (!empty($data['spouse_name'])) {
            $updateFields[] = 'spouse_name = ?';
            $params[] = trim($data['spouse_name']);
        }
        
        if (!empty($data['spouse_phone'])) {
            $updateFields[] = 'spouse_phone = ?';
            $params[] = trim($data['spouse_phone']);
        }
        
        if (!empty($data['spouse_email'])) {
            $updateFields[] = 'spouse_email = ?';
            $params[] = trim($data['spouse_email']);
        }
        
        if (!empty($data['annual_income'])) {
            $updateFields[] = 'annual_income = ?';
            $params[] = (float)$data['annual_income'];
        }
        
        if (!empty($data['education_level'])) {
            $updateFields[] = 'education_level = ?';
            $params[] = trim($data['education_level']);
        }
        
        if (!empty($data['preferred_contact_method'])) {
            $updateFields[] = 'preferred_contact_method = ?';
            $params[] = trim($data['preferred_contact_method']);
        }
        
        if (empty($updateFields)) {
            return true; // No parent fields to update
        }
        
        $params[] = $userId;
        $sql = "UPDATE parents SET " . implode(', ', $updateFields) . " WHERE user_id = ?";
        
        return $this->db->update($sql, $params);
    }
    
    /**
     * Create new parent record
     */
    private function createParentRecord($userId, $data) {
        $parentData = [
            'user_id' => $userId,
            'occupation' => trim($data['occupation'] ?? ''),
            'workplace' => trim($data['workplace'] ?? ''),
            'relationship_to_student' => trim($data['relationship_to_student'] ?? 'Parent'),
            'marital_status' => trim($data['marital_status'] ?? ''),
            'spouse_name' => trim($data['spouse_name'] ?? ''),
            'spouse_phone' => trim($data['spouse_phone'] ?? ''),
            'spouse_email' => trim($data['spouse_email'] ?? ''),
            'annual_income' => !empty($data['annual_income']) ? (float)$data['annual_income'] : null,
            'education_level' => trim($data['education_level'] ?? ''),
            'preferred_contact_method' => trim($data['preferred_contact_method'] ?? 'Phone'),
            'status' => 'Active',
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        return $this->db->insert('parents', $parentData);
    }
    
    /**
     * Validate parent-specific fields
     */
    private function validateParentFields($data) {
        $errors = $this->validateBaseFields($data);
        
        // Parent-specific validations
        if (!empty($data['spouse_email']) && !filter_var($data['spouse_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid spouse email format';
        }
        
        if (!empty($data['annual_income']) && ((float)$data['annual_income'] < 0)) {
            $errors[] = 'Annual income cannot be negative';
        }
        
        if (!empty($data['relationship_to_student']) && !in_array($data['relationship_to_student'], 
            ['Father', 'Mother', 'Guardian', 'Stepfather', 'Stepmother', 'Grandparent', 'Other'])) {
            $errors[] = 'Invalid relationship to student';
        }
        
        if (!empty($data['marital_status']) && !in_array($data['marital_status'], 
            ['Single', 'Married', 'Divorced', 'Widowed', 'Separated'])) {
            $errors[] = 'Invalid marital status';
        }
        
        if (!empty($data['preferred_contact_method']) && !in_array($data['preferred_contact_method'], 
            ['Phone', 'Email', 'SMS', 'WhatsApp'])) {
            $errors[] = 'Invalid preferred contact method';
        }
        
        return $errors;
    }
    
    /**
     * Get parent-specific form fields
     */
    public function getFormFields() {
        return [
            'required' => ['surname', 'other_name', 'email', 'phone', 'relationship_to_student'],
            'optional' => ['date_of_birth', 'gender', 'address', 'city', 'state', 'country', 
                          'nationality', 'religion', 'blood_group', 'alternate_phone', 
                          'emergency_contact_name', 'emergency_contact_phone', 'bio', 
                          'occupation', 'workplace', 'marital_status', 'spouse_name', 
                          'spouse_phone', 'spouse_email', 'annual_income', 'education_level', 
                          'preferred_contact_method'],
            'hidden' => ['admission_number', 'class_id', 'current_level', 'graduation_year', 
                        'gpa', 'class_rank', 'total_credits_earned', 'department', 'position', 
                        'qualifications', 'salary', 'employee_id', 'hire_date', 'staff_type', 
                        'specialization'],
            'readonly' => []
        ];
    }
    
    /**
     * Update profile completion percentage
     */
    private function updateProfileCompletion($userId) {
        $profile = $this->getProfileData($userId)['profile'];
        $fields = $this->getFormFields();
        
        $totalFields = count($fields['required']) + count($fields['optional']);
        $completedFields = 0;
        
        foreach (array_merge($fields['required'], $fields['optional']) as $field) {
            if (!empty($profile[$field])) {
                $completedFields++;
            }
        }
        
        $percentage = round(($completedFields / $totalFields) * 100);
        
        $this->db->update(
            "UPDATE users SET profile_completion_percentage = ? WHERE user_id = ?", 
            [$percentage, $userId]
        );
    }
    
    /**
     * View parent profile
     */
    public function viewProfile($userId) {
        if (!$this->canEditProfile($userId)) {
            return ['success' => false, 'message' => 'Insufficient permissions'];
        }
        
        return $this->getProfileData($userId);
    }
    
    /**
     * Edit parent profile
     */
    public function editProfile($userId) {
        if (!$this->canEditProfile($userId)) {
            return ['success' => false, 'message' => 'Insufficient permissions'];
        }
        
        $profileData = $this->getProfileData($userId);
        $formFields = $this->getFormFields();
        
        return [
            'success' => true,
            'profile' => $profileData['profile'],
            'fields' => $formFields,
            'children' => $profileData['profile']['children'],
            'can_edit' => true
        ];
    }
    
    /**
     * Get relationship options
     */
    public function getRelationshipOptions() {
        return [
            'Father' => 'Father',
            'Mother' => 'Mother',
            'Guardian' => 'Guardian',
            'Stepfather' => 'Stepfather',
            'Stepmother' => 'Stepmother',
            'Grandparent' => 'Grandparent',
            'Other' => 'Other'
        ];
    }
    
    /**
     * Get marital status options
     */
    public function getMaritalStatusOptions() {
        return [
            'Single' => 'Single',
            'Married' => 'Married',
            'Divorced' => 'Divorced',
            'Widowed' => 'Widowed',
            'Separated' => 'Separated'
        ];
    }
    
    /**
     * Get education level options
     */
    public function getEducationLevelOptions() {
        return [
            'Primary' => 'Primary Education',
            'Secondary' => 'Secondary Education',
            'Diploma' => 'Diploma',
            'Bachelor' => 'Bachelor\'s Degree',
            'Master' => 'Master\'s Degree',
            'PhD' => 'PhD/Doctorate',
            'Other' => 'Other'
        ];
    }
    
    /**
     * Get contact method options
     */
    public function getContactMethodOptions() {
        return [
            'Phone' => 'Phone Call',
            'Email' => 'Email',
            'SMS' => 'SMS/Text Message',
            'WhatsApp' => 'WhatsApp'
        ];
    }
}