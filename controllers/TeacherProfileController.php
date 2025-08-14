<?php
/**
 * Teacher Profile Controller
 * Handles teacher-specific profile operations for both academic and non-academic staff
 */

require_once 'ProfileController.php';

class TeacherProfileController extends ProfileController {
    
    /**
     * Handle teacher profile actions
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
     * Get teacher profile data
     */
    public function getProfileData($userId) {
        $profile = $this->db->selectOne(
            "SELECT u.*, r.role_name, t.employee_id, t.department, t.position, 
                    t.qualifications, t.specialization, t.hire_date, t.salary, 
                    t.staff_type, t.status as teacher_status, t.office_location,
                    t.office_hours, t.research_interests, t.publications,
                    t.years_of_experience, t.employment_type
             FROM users u 
             JOIN roles r ON u.role_id = r.role_id 
             LEFT JOIN teachers t ON u.user_id = t.user_id 
             WHERE u.user_id = ?", 
            [$userId]
        );
        
        if ($profile) {
            // Get assigned classes for academic staff
            if ($profile['staff_type'] === 'Academic') {
                $classes = $this->db->select(
                    "SELECT c.class_id, c.class_name, c.class_level, s.subject_name
                     FROM class_schedules cs
                     JOIN classes c ON cs.class_id = c.class_id
                     JOIN subjects s ON cs.subject_id = s.subject_id
                     WHERE cs.teacher_id = ?
                     ORDER BY c.class_level, c.class_name", 
                    [$userId]
                );
                $profile['assigned_classes'] = $classes;
            }
            
            return ['success' => true, 'profile' => $profile];
        }
        
        return ['success' => false, 'message' => 'Teacher profile not found'];
    }
    
    /**
     * Update teacher profile
     */
    public function updateProfile($userId, $data) {
        try {
            // Validate teacher-specific fields
            $errors = $this->validateTeacherFields($data);
            if (!empty($errors)) {
                return ['success' => false, 'message' => implode(', ', $errors)];
            }
            
            $this->db->beginTransaction();
            
            // Update base user fields
            $baseResult = $this->updateBaseProfile($userId, $data);
            if (!$baseResult) {
                throw new Exception('Failed to update base profile');
            }
            
            // Update teacher-specific fields
            $teacherResult = $this->updateTeacherFields($userId, $data);
            if (!$teacherResult) {
                throw new Exception('Failed to update teacher fields');
            }
            
            // Update profile completion percentage
            $this->updateProfileCompletion($userId);
            
            $this->db->commit();
            return ['success' => true, 'message' => 'Teacher profile updated successfully'];
            
        } catch (Exception $e) {
            $this->db->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Update teacher-specific fields
     */
    private function updateTeacherFields($userId, $data) {
        // Check if teacher record exists
        $teacherExists = $this->db->selectOne(
            "SELECT teacher_id FROM teachers WHERE user_id = ?", 
            [$userId]
        );
        
        if (!$teacherExists) {
            // Create teacher record if it doesn't exist
            return $this->createTeacherRecord($userId, $data);
        }
        
        // Update existing teacher record
        $updateFields = [];
        $params = [];
        
        if (!empty($data['department'])) {
            $updateFields[] = 'department = ?';
            $params[] = trim($data['department']);
        }
        
        if (!empty($data['position'])) {
            $updateFields[] = 'position = ?';
            $params[] = trim($data['position']);
        }
        
        if (!empty($data['qualifications'])) {
            $updateFields[] = 'qualifications = ?';
            $params[] = trim($data['qualifications']);
        }
        
        if (!empty($data['specialization'])) {
            $updateFields[] = 'specialization = ?';
            $params[] = trim($data['specialization']);
        }
        
        if (!empty($data['staff_type'])) {
            $updateFields[] = 'staff_type = ?';
            $params[] = trim($data['staff_type']);
        }
        
        if (!empty($data['office_location'])) {
            $updateFields[] = 'office_location = ?';
            $params[] = trim($data['office_location']);
        }
        
        if (!empty($data['office_hours'])) {
            $updateFields[] = 'office_hours = ?';
            $params[] = trim($data['office_hours']);
        }
        
        if (!empty($data['research_interests'])) {
            $updateFields[] = 'research_interests = ?';
            $params[] = trim($data['research_interests']);
        }
        
        if (!empty($data['publications'])) {
            $updateFields[] = 'publications = ?';
            $params[] = trim($data['publications']);
        }
        
        if (!empty($data['years_of_experience'])) {
            $updateFields[] = 'years_of_experience = ?';
            $params[] = (int)$data['years_of_experience'];
        }
        
        if (!empty($data['employment_type'])) {
            $updateFields[] = 'employment_type = ?';
            $params[] = trim($data['employment_type']);
        }
        
        if (empty($updateFields)) {
            return true; // No teacher fields to update
        }
        
        $params[] = $userId;
        $sql = "UPDATE teachers SET " . implode(', ', $updateFields) . " WHERE user_id = ?";
        
        return $this->db->update($sql, $params);
    }
    
    /**
     * Create new teacher record
     */
    private function createTeacherRecord($userId, $data) {
        $employeeId = $this->generateEmployeeId($data['staff_type'] ?? 'Academic');
        
        $teacherData = [
            'user_id' => $userId,
            'employee_id' => $employeeId,
            'department' => trim($data['department'] ?? ''),
            'position' => trim($data['position'] ?? ''),
            'qualifications' => trim($data['qualifications'] ?? ''),
            'specialization' => trim($data['specialization'] ?? ''),
            'staff_type' => trim($data['staff_type'] ?? 'Academic'),
            'hire_date' => date('Y-m-d'),
            'status' => 'Active',
            'office_location' => trim($data['office_location'] ?? ''),
            'office_hours' => trim($data['office_hours'] ?? ''),
            'research_interests' => trim($data['research_interests'] ?? ''),
            'publications' => trim($data['publications'] ?? ''),
            'years_of_experience' => !empty($data['years_of_experience']) ? (int)$data['years_of_experience'] : 0,
            'employment_type' => trim($data['employment_type'] ?? 'Full-time'),
            'created_at' => date('Y-m-d H:i:s')
        ];
        
        return $this->db->insert('teachers', $teacherData);
    }
    
    /**
     * Generate unique employee ID
     */
    private function generateEmployeeId($staffType) {
        $year = date('Y');
        $prefix = ($staffType === 'Academic') ? 'EKSU/AC/' . $year : 'EKSU/NA/' . $year;
        
        // Get last employee ID for this type and year
        $lastNumber = $this->db->selectOne(
            "SELECT employee_id FROM teachers 
             WHERE employee_id LIKE ? 
             ORDER BY employee_id DESC LIMIT 1", 
            [$prefix . '%']
        );
        
        if ($lastNumber) {
            $lastNum = (int)substr($lastNumber['employee_id'], -4);
            $newNum = $lastNum + 1;
        } else {
            $newNum = 1;
        }
        
        return $prefix . '/' . str_pad($newNum, 4, '0', STR_PAD_LEFT);
    }
    
    /**
     * Validate teacher-specific fields
     */
    private function validateTeacherFields($data) {
        $errors = $this->validateBaseFields($data);
        
        // Teacher-specific validations
        if (!empty($data['staff_type']) && !in_array($data['staff_type'], ['Academic', 'Non-Academic'])) {
            $errors[] = 'Invalid staff type';
        }
        
        if (!empty($data['employment_type']) && !in_array($data['employment_type'], ['Full-time', 'Part-time', 'Contract', 'Visiting'])) {
            $errors[] = 'Invalid employment type';
        }
        
        if (!empty($data['years_of_experience']) && ((int)$data['years_of_experience'] < 0 || (int)$data['years_of_experience'] > 50)) {
            $errors[] = 'Invalid years of experience';
        }
        
        // Academic staff specific validations
        if (!empty($data['staff_type']) && $data['staff_type'] === 'Academic') {
            if (empty($data['department'])) {
                $errors[] = 'Department is required for academic staff';
            }
            if (empty($data['specialization'])) {
                $errors[] = 'Specialization is required for academic staff';
            }
        }
        
        return $errors;
    }
    
    /**
     * Get teacher-specific form fields based on staff type
     */
    public function getFormFields($staffType = 'Academic') {
        $baseFields = [
            'required' => ['surname', 'other_name', 'email', 'date_of_birth', 'gender', 'staff_type'],
            'optional' => ['phone', 'address', 'city', 'state', 'country', 'nationality', 
                          'religion', 'blood_group', 'alternate_phone', 'emergency_contact_name', 
                          'emergency_contact_phone', 'bio', 'department', 'position', 
                          'qualifications', 'office_location', 'office_hours', 'years_of_experience', 
                          'employment_type'],
            'hidden' => ['admission_number', 'class_id', 'current_level', 'graduation_year', 
                        'gpa', 'class_rank', 'total_credits_earned', 'occupation', 'workplace'],
            'readonly' => ['employee_id', 'hire_date', 'salary']
        ];
        
        // Adjust fields based on staff type
        if ($staffType === 'Academic') {
            $baseFields['required'][] = 'department';
            $baseFields['required'][] = 'specialization';
            $baseFields['optional'][] = 'research_interests';
            $baseFields['optional'][] = 'publications';
        } else {
            // Non-Academic staff
            $baseFields['optional'][] = 'specialization';
        }
        
        return $baseFields;
    }
    
    /**
     * Update profile completion percentage
     */
    private function updateProfileCompletion($userId) {
        $profileData = $this->getProfileData($userId);
        $profile = $profileData['profile'];
        $staffType = $profile['staff_type'] ?? 'Academic';
        $fields = $this->getFormFields($staffType);
        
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
     * View teacher profile
     */
    public function viewProfile($userId) {
        if (!$this->canEditProfile($userId)) {
            return ['success' => false, 'message' => 'Insufficient permissions'];
        }
        
        return $this->getProfileData($userId);
    }
    
    /**
     * Edit teacher profile
     */
    public function editProfile($userId) {
        if (!$this->canEditProfile($userId)) {
            return ['success' => false, 'message' => 'Insufficient permissions'];
        }
        
        $profileData = $this->getProfileData($userId);
        $staffType = $profileData['profile']['staff_type'] ?? 'Academic';
        $formFields = $this->getFormFields($staffType);
        
        return [
            'success' => true,
            'profile' => $profileData['profile'],
            'fields' => $formFields,
            'staff_type' => $staffType,
            'can_edit' => true
        ];
    }
    
    /**
     * Get staff type options
     */
    public function getStaffTypeOptions() {
        return [
            'Academic' => 'Academic Staff',
            'Non-Academic' => 'Non-Academic Staff'
        ];
    }
    
    /**
     * Get employment type options
     */
    public function getEmploymentTypeOptions() {
        return [
            'Full-time' => 'Full-time',
            'Part-time' => 'Part-time',
            'Contract' => 'Contract',
            'Visiting' => 'Visiting'
        ];
    }
    
    /**
     * Get academic departments
     */
    public function getAcademicDepartments() {
        return [
            'Computer Science' => 'Computer Science',
            'Mathematics' => 'Mathematics',
            'Physics' => 'Physics',
            'Chemistry' => 'Chemistry',
            'Biology' => 'Biology',
            'English' => 'English Language',
            'History' => 'History',
            'Geography' => 'Geography',
            'Economics' => 'Economics',
            'Political Science' => 'Political Science'
        ];
    }
    
    /**
     * Get non-academic departments
     */
    public function getNonAcademicDepartments() {
        return [
            'Administration' => 'Administration',
            'Finance' => 'Finance',
            'Human Resources' => 'Human Resources',
            'IT Support' => 'IT Support',
            'Library' => 'Library Services',
            'Maintenance' => 'Maintenance',
            'Security' => 'Security',
            'Health Services' => 'Health Services',
            'Student Affairs' => 'Student Affairs',
            'Admissions' => 'Admissions Office'
        ];
    }
}