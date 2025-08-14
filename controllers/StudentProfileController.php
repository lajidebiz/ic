<?php
/**
 * Student Profile Controller
 * Handles student-specific profile operations
 */

require_once 'ProfileController.php';

class StudentProfileController extends ProfileController {
    
    /**
     * Handle student profile actions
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
            default:
                return ['success' => false, 'message' => 'Invalid action'];
        }
    }
    
    /**
     * Get student profile data
     */
    public function getProfileData($userId) {
        $profile = $this->db->selectOne(
            "SELECT u.*, r.role_name, s.admission_number, s.class_id, s.current_level, 
                    s.graduation_year, s.total_credits_earned, s.gpa, s.class_rank, 
                    s.scholarship_status, s.status as student_status, s.admission_date,
                    c.class_name, c.class_level
             FROM users u 
             JOIN roles r ON u.role_id = r.role_id 
             LEFT JOIN students s ON u.user_id = s.user_id 
             LEFT JOIN classes c ON s.class_id = c.class_id 
             WHERE u.user_id = ?", 
            [$userId]
        );
        
        if ($profile) {
            // Get parent information
            $parent = $this->db->selectOne(
                "SELECT u.surname, u.other_name, u.phone, u.email 
                 FROM students s 
                 JOIN users u ON s.parent_id = u.user_id 
                 WHERE s.user_id = ?", 
                [$userId]
            );
            
            $profile['parent_info'] = $parent;
            return ['success' => true, 'profile' => $profile];
        }
        
        return ['success' => false, 'message' => 'Student profile not found'];
    }
    
    /**
     * Update student profile
     */
    public function updateProfile($userId, $data) {
        try {
            // Validate student-specific fields
            $errors = $this->validateStudentFields($data);
            if (!empty($errors)) {
                return ['success' => false, 'message' => implode(', ', $errors)];
            }
            
            $this->db->beginTransaction();
            
            // Update base user fields
            $baseResult = $this->updateBaseProfile($userId, $data);
            if (!$baseResult) {
                throw new Exception('Failed to update base profile');
            }
            
            // Update student-specific fields
            $studentResult = $this->updateStudentFields($userId, $data);
            if (!$studentResult) {
                throw new Exception('Failed to update student fields');
            }
            
            // Update profile completion percentage
            $this->updateProfileCompletion($userId);
            
            $this->db->commit();
            return ['success' => true, 'message' => 'Student profile updated successfully'];
            
        } catch (Exception $e) {
            $this->db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Update student-specific fields
     */
    private function updateStudentFields($userId, $data) {
        // Check if student record exists
        $studentExists = $this->db->selectOne(
            "SELECT student_id FROM students WHERE user_id = ?", 
            [$userId]
        );
        
        if (!$studentExists) {
            // Create student record if it doesn't exist
            return $this->createStudentRecord($userId, $data);
        }
        
        // Update existing student record
        $updateFields = [];
        $params = [];
        
        if (!empty($data['class_id'])) {
            $updateFields[] = 'class_id = ?';
            $params[] = (int)$data['class_id'];
        }
        
        if (!empty($data['current_level'])) {
            $updateFields[] = 'current_level = ?';
            $params[] = trim($data['current_level']);
        }
        
        if (!empty($data['graduation_year'])) {
            $updateFields[] = 'graduation_year = ?';
            $params[] = (int)$data['graduation_year'];
        }
        
        if (empty($updateFields)) {
            return true; // No student fields to update
        }
        
        $params[] = $userId;
        $sql = "UPDATE students SET " . implode(', ', $updateFields) . " WHERE user_id = ?";
        
        return $this->db->update($sql, $params);
    }
    
    /**
     * Create new student record
     */
    private function createStudentRecord($userId, $data) {
        $admissionNumber = $this->generateAdmissionNumber();
        
        $studentData = [
            'user_id' => $userId,
            'admission_number' => $admissionNumber,
            'class_id' => !empty($data['class_id']) ? (int)$data['class_id'] : null,
            'current_level' => trim($data['current_level'] ?? ''),
            'graduation_year' => !empty($data['graduation_year']) ? (int)$data['graduation_year'] : null,
            'admission_date' => date('Y-m-d'),
            'status' => 'Active',
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        return $this->db->insert('students', $studentData);
    }
    
    /**
     * Generate unique admission number
     */
    private function generateAdmissionNumber() {
        $year = date('Y');
        $prefix = 'EKSU' . $year;
        
        // Get last admission number for this year
        $lastNumber = $this->db->selectOne(
            "SELECT admission_number FROM students 
             WHERE admission_number LIKE ? 
             ORDER BY admission_number DESC LIMIT 1", 
            [$prefix . '%']
        );
        
        if ($lastNumber) {
            $lastNum = (int)substr($lastNumber['admission_number'], -4);
            $newNum = $lastNum + 1;
        } else {
            $newNum = 1;
        }
        
        return $prefix . str_pad($newNum, 4, '0', STR_PAD_LEFT);
    }
    
    /**
     * Validate student-specific fields
     */
    private function validateStudentFields($data) {
        $errors = $this->validateBaseFields($data);
        
        // Student-specific validations
        if (!empty($data['graduation_year'])) {
            $year = (int)$data['graduation_year'];
            $currentYear = (int)date('Y');
            if ($year < $currentYear || $year > $currentYear + 10) {
                $errors[] = 'Invalid graduation year';
            }
        }
        
        return $errors;
    }
    
    /**
     * Get student-specific form fields
     */
    public function getFormFields() {
        return [
            'required' => ['surname', 'other_name', 'email', 'date_of_birth', 'gender'],
            'optional' => ['phone', 'address', 'city', 'state', 'country', 'nationality', 
                          'religion', 'blood_group', 'alternate_phone', 'emergency_contact_name', 
                          'emergency_contact_phone', 'bio', 'class_id', 'current_level', 'graduation_year'],
            'hidden' => ['department', 'position', 'qualifications', 'salary', 'employee_id', 
                        'hire_date', 'staff_type', 'specialization', 'occupation', 'workplace'],
            'readonly' => ['admission_number', 'gpa', 'class_rank', 'total_credits_earned']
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
     * View student profile
     */
    public function viewProfile($userId) {
        if (!$this->canEditProfile($userId)) {
            return ['success' => false, 'message' => 'Insufficient permissions'];
        }
        
        return $this->getProfileData($userId);
    }
    
    /**
     * Edit student profile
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
            'can_edit' => true
        ];
    }
}