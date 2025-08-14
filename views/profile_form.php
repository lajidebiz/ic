<?php
/**
 * Dynamic Profile Form View
 * Renders different form fields based on user role
 */

// Get user role and profile data
$userRole = $userProfile['role_name'] ?? '';
$staffType = $userProfile['staff_type'] ?? 'Academic';
$canEdit = $canEdit ?? false;

// Define field configurations for different roles
$fieldConfigs = [
    'Student' => [
        'required' => ['surname', 'other_name', 'email', 'date_of_birth', 'gender'],
        'optional' => ['phone', 'address', 'city', 'state', 'country', 'nationality', 
                      'religion', 'blood_group', 'alternate_phone', 'emergency_contact_name', 
                      'emergency_contact_phone', 'bio', 'class_id', 'current_level', 'graduation_year'],
        'hidden' => ['department', 'position', 'qualifications', 'salary', 'employee_id', 
                    'hire_date', 'staff_type', 'specialization', 'occupation', 'workplace'],
        'readonly' => ['admission_number', 'gpa', 'class_rank', 'total_credits_earned']
    ],
    'Teacher' => [
        'required' => ['surname', 'other_name', 'email', 'date_of_birth', 'gender', 'staff_type'],
        'optional' => ['phone', 'address', 'city', 'state', 'country', 'nationality', 
                      'religion', 'blood_group', 'alternate_phone', 'emergency_contact_name', 
                      'emergency_contact_phone', 'bio', 'department', 'position', 
                      'qualifications', 'office_location', 'office_hours', 'years_of_experience', 
                      'employment_type', 'specialization', 'research_interests', 'publications'],
        'hidden' => ['admission_number', 'class_id', 'current_level', 'graduation_year', 
                    'gpa', 'class_rank', 'total_credits_earned', 'occupation', 'workplace'],
        'readonly' => ['employee_id', 'hire_date', 'salary']
    ],
    'Academic Staff' => [
        'required' => ['surname', 'other_name', 'email', 'date_of_birth', 'gender', 'staff_type', 'department', 'specialization'],
        'optional' => ['phone', 'address', 'city', 'state', 'country', 'nationality', 
                      'religion', 'blood_group', 'alternate_phone', 'emergency_contact_name', 
                      'emergency_contact_phone', 'bio', 'position', 'qualifications', 
                      'office_location', 'office_hours', 'years_of_experience', 
                      'employment_type', 'research_interests', 'publications'],
        'hidden' => ['admission_number', 'class_id', 'current_level', 'graduation_year', 
                    'gpa', 'class_rank', 'total_credits_earned', 'occupation', 'workplace'],
        'readonly' => ['employee_id', 'hire_date', 'salary']
    ],
    'Non-Academic Staff' => [
        'required' => ['surname', 'other_name', 'email', 'date_of_birth', 'gender', 'staff_type'],
        'optional' => ['phone', 'address', 'city', 'state', 'country', 'nationality', 
                      'religion', 'blood_group', 'alternate_phone', 'emergency_contact_name', 
                      'emergency_contact_phone', 'bio', 'department', 'position', 
                      'qualifications', 'office_location', 'office_hours', 'years_of_experience', 
                      'employment_type'],
        'hidden' => ['admission_number', 'class_id', 'current_level', 'graduation_year', 
                    'gpa', 'class_rank', 'total_credits_earned', 'occupation', 'workplace', 
                    'specialization', 'research_interests', 'publications'],
        'readonly' => ['employee_id', 'hire_date', 'salary']
    ],
    'Parent' => [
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
    ]
];

// Get current role configuration
$currentConfig = $fieldConfigs[$userRole] ?? $fieldConfigs['Student'];

// For teachers, adjust based on staff type
if ($userRole === 'Teacher') {
    if ($staffType === 'Academic') {
        $currentConfig = $fieldConfigs['Academic Staff'];
    } else {
        $currentConfig = $fieldConfigs['Non-Academic Staff'];
    }
}

// Helper function to check if field should be displayed
function shouldDisplayField($fieldName, $config) {
    return !in_array($fieldName, $config['hidden']);
}

// Helper function to check if field is required
function isFieldRequired($fieldName, $config) {
    return in_array($fieldName, $config['required']);
}

// Helper function to check if field is readonly
function isFieldReadonly($fieldName, $config, $canEdit) {
    return !$canEdit || in_array($fieldName, $config['readonly']);
}
?>

<form method="POST" action="profiles.php" enctype="multipart/form-data" id="profileForm">

<!-- Personal Information -->
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="fas fa-user me-2"></i>Personal Information</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <?php if (shouldDisplayField('surname', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="surname" class="form-label">
                    Surname <?php echo isFieldRequired('surname', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <input type="text" class="form-control" id="surname" name="surname" 
                       value="<?php echo htmlspecialchars($userProfile['surname'] ?? ''); ?>"
                       <?php echo isFieldRequired('surname', $currentConfig) ? 'required' : ''; ?>
                       <?php echo isFieldReadonly('surname', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('other_name', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="other_name" class="form-label">
                    Other Names <?php echo isFieldRequired('other_name', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <input type="text" class="form-control" id="other_name" name="other_name" 
                       value="<?php echo htmlspecialchars($userProfile['other_name'] ?? ''); ?>"
                       <?php echo isFieldRequired('other_name', $currentConfig) ? 'required' : ''; ?>
                       <?php echo isFieldReadonly('other_name', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="row">
            <?php if (shouldDisplayField('email', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="email" class="form-label">
                    Email <?php echo isFieldRequired('email', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <input type="email" class="form-control" id="email" name="email" 
                       value="<?php echo htmlspecialchars($userProfile['email'] ?? ''); ?>"
                       <?php echo isFieldRequired('email', $currentConfig) ? 'required' : ''; ?>
                       <?php echo isFieldReadonly('email', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('phone', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="phone" class="form-label">
                    Phone <?php echo isFieldRequired('phone', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <input type="tel" class="form-control" id="phone" name="phone" 
                       value="<?php echo htmlspecialchars($userProfile['phone'] ?? ''); ?>"
                       <?php echo isFieldRequired('phone', $currentConfig) ? 'required' : ''; ?>
                       <?php echo isFieldReadonly('phone', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="row">
            <?php if (shouldDisplayField('date_of_birth', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="date_of_birth" class="form-label">
                    Date of Birth <?php echo isFieldRequired('date_of_birth', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                       value="<?php echo $userProfile['date_of_birth'] ?? ''; ?>"
                       <?php echo isFieldRequired('date_of_birth', $currentConfig) ? 'required' : ''; ?>
                       <?php echo isFieldReadonly('date_of_birth', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('gender', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="gender" class="form-label">
                    Gender <?php echo isFieldRequired('gender', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <select class="form-select" id="gender" name="gender"
                        <?php echo isFieldRequired('gender', $currentConfig) ? 'required' : ''; ?>
                        <?php echo isFieldReadonly('gender', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="">Select Gender</option>
                    <option value="Male" <?php echo ($userProfile['gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                    <option value="Female" <?php echo ($userProfile['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                    <option value="Other" <?php echo ($userProfile['gender'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('nationality', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="nationality" class="form-label">Nationality</label>
                <input type="text" class="form-control" id="nationality" name="nationality" 
                       value="<?php echo htmlspecialchars($userProfile['nationality'] ?? ''); ?>"
                       <?php echo isFieldReadonly('nationality', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Role-Specific Information -->
<?php if ($userRole === 'Teacher' || $userRole === 'Academic Staff' || $userRole === 'Non-Academic Staff'): ?>
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="fas fa-briefcase me-2"></i>Professional Information</h6>
    </div>
    <div class="card-body">
        <?php if (shouldDisplayField('staff_type', $currentConfig)): ?>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="staff_type" class="form-label">
                    Staff Type <?php echo isFieldRequired('staff_type', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <select class="form-select" id="staff_type" name="staff_type"
                        <?php echo isFieldRequired('staff_type', $currentConfig) ? 'required' : ''; ?>
                        <?php echo isFieldReadonly('staff_type', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="">Select Staff Type</option>
                    <option value="Academic" <?php echo ($userProfile['staff_type'] ?? '') === 'Academic' ? 'selected' : ''; ?>>Academic Staff</option>
                    <option value="Non-Academic" <?php echo ($userProfile['staff_type'] ?? '') === 'Non-Academic' ? 'selected' : ''; ?>>Non-Academic Staff</option>
                </select>
            </div>
            
            <?php if (shouldDisplayField('employee_id', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="employee_id" class="form-label">Employee ID</label>
                <input type="text" class="form-control" id="employee_id" name="employee_id" 
                       value="<?php echo htmlspecialchars($userProfile['employee_id'] ?? ''); ?>" readonly>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <div class="row">
            <?php if (shouldDisplayField('department', $currentConfig)): ?>
            <div class="col-md-6 mb-3 <?php echo $staffType === 'Academic' ? 'academic-only' : 'non-academic-only'; ?>">
                <label for="department" class="form-label">
                    Department <?php echo isFieldRequired('department', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <select class="form-select" id="department" name="department"
                        <?php echo isFieldRequired('department', $currentConfig) ? 'required data-required="true"' : ''; ?>
                        <?php echo isFieldReadonly('department', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="">Select Department</option>
                    <!-- Academic Departments -->
                    <optgroup label="Academic Departments" class="academic-only">
                        <option value="Computer Science" <?php echo ($userProfile['department'] ?? '') === 'Computer Science' ? 'selected' : ''; ?>>Computer Science</option>
                        <option value="Mathematics" <?php echo ($userProfile['department'] ?? '') === 'Mathematics' ? 'selected' : ''; ?>>Mathematics</option>
                        <option value="Physics" <?php echo ($userProfile['department'] ?? '') === 'Physics' ? 'selected' : ''; ?>>Physics</option>
                        <option value="Chemistry" <?php echo ($userProfile['department'] ?? '') === 'Chemistry' ? 'selected' : ''; ?>>Chemistry</option>
                        <option value="Biology" <?php echo ($userProfile['department'] ?? '') === 'Biology' ? 'selected' : ''; ?>>Biology</option>
                        <option value="English" <?php echo ($userProfile['department'] ?? '') === 'English' ? 'selected' : ''; ?>>English Language</option>
                        <option value="History" <?php echo ($userProfile['department'] ?? '') === 'History' ? 'selected' : ''; ?>>History</option>
                        <option value="Geography" <?php echo ($userProfile['department'] ?? '') === 'Geography' ? 'selected' : ''; ?>>Geography</option>
                        <option value="Economics" <?php echo ($userProfile['department'] ?? '') === 'Economics' ? 'selected' : ''; ?>>Economics</option>
                        <option value="Political Science" <?php echo ($userProfile['department'] ?? '') === 'Political Science' ? 'selected' : ''; ?>>Political Science</option>
                    </optgroup>
                    <!-- Non-Academic Departments -->
                    <optgroup label="Non-Academic Departments" class="non-academic-only">
                        <option value="Administration" <?php echo ($userProfile['department'] ?? '') === 'Administration' ? 'selected' : ''; ?>>Administration</option>
                        <option value="Finance" <?php echo ($userProfile['department'] ?? '') === 'Finance' ? 'selected' : ''; ?>>Finance</option>
                        <option value="Human Resources" <?php echo ($userProfile['department'] ?? '') === 'Human Resources' ? 'selected' : ''; ?>>Human Resources</option>
                        <option value="IT Support" <?php echo ($userProfile['department'] ?? '') === 'IT Support' ? 'selected' : ''; ?>>IT Support</option>
                        <option value="Library" <?php echo ($userProfile['department'] ?? '') === 'Library' ? 'selected' : ''; ?>>Library Services</option>
                        <option value="Maintenance" <?php echo ($userProfile['department'] ?? '') === 'Maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                        <option value="Security" <?php echo ($userProfile['department'] ?? '') === 'Security' ? 'selected' : ''; ?>>Security</option>
                        <option value="Health Services" <?php echo ($userProfile['department'] ?? '') === 'Health Services' ? 'selected' : ''; ?>>Health Services</option>
                        <option value="Student Affairs" <?php echo ($userProfile['department'] ?? '') === 'Student Affairs' ? 'selected' : ''; ?>>Student Affairs</option>
                        <option value="Admissions" <?php echo ($userProfile['department'] ?? '') === 'Admissions' ? 'selected' : ''; ?>>Admissions Office</option>
                    </optgroup>
                </select>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('position', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="position" class="form-label">Position</label>
                <input type="text" class="form-control" id="position" name="position" 
                       value="<?php echo htmlspecialchars($userProfile['position'] ?? ''); ?>"
                       <?php echo isFieldReadonly('position', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
        
        <?php if (shouldDisplayField('specialization', $currentConfig)): ?>
        <div class="mb-3 academic-only">
            <label for="specialization" class="form-label">
                Specialization <?php echo isFieldRequired('specialization', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
            </label>
            <input type="text" class="form-control" id="specialization" name="specialization" 
                   value="<?php echo htmlspecialchars($userProfile['specialization'] ?? ''); ?>"
                   <?php echo isFieldRequired('specialization', $currentConfig) ? 'required data-required="true"' : ''; ?>
                   <?php echo isFieldReadonly('specialization', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
        </div>
        <?php endif; ?>
        
        <?php if (shouldDisplayField('qualifications', $currentConfig)): ?>
        <div class="mb-3">
            <label for="qualifications" class="form-label">Qualifications</label>
            <textarea class="form-control" id="qualifications" name="qualifications" rows="3"
                      <?php echo isFieldReadonly('qualifications', $currentConfig, $canEdit) ? 'readonly' : ''; ?>><?php echo htmlspecialchars($userProfile['qualifications'] ?? ''); ?></textarea>
        </div>
        <?php endif; ?>
        
        <div class="row academic-only">
            <?php if (shouldDisplayField('research_interests', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="research_interests" class="form-label">Research Interests</label>
                <textarea class="form-control" id="research_interests" name="research_interests" rows="3"
                          <?php echo isFieldReadonly('research_interests', $currentConfig, $canEdit) ? 'readonly' : ''; ?>><?php echo htmlspecialchars($userProfile['research_interests'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('publications', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="publications" class="form-label">Publications</label>
                <textarea class="form-control" id="publications" name="publications" rows="3"
                          <?php echo isFieldReadonly('publications', $currentConfig, $canEdit) ? 'readonly' : ''; ?>><?php echo htmlspecialchars($userProfile['publications'] ?? ''); ?></textarea>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Student-Specific Information -->
<?php if ($userRole === 'Student'): ?>
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="fas fa-graduation-cap me-2"></i>Academic Information</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <?php if (shouldDisplayField('admission_number', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="admission_number" class="form-label">Admission Number</label>
                <input type="text" class="form-control" id="admission_number" name="admission_number" 
                       value="<?php echo htmlspecialchars($userProfile['admission_number'] ?? ''); ?>" readonly>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('class_id', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="class_id" class="form-label">Class</label>
                <select class="form-select" id="class_id" name="class_id"
                        <?php echo isFieldReadonly('class_id', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="">Select Class</option>
                    <!-- Classes will be populated dynamically -->
                </select>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="row">
            <?php if (shouldDisplayField('current_level', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="current_level" class="form-label">Current Level</label>
                <input type="text" class="form-control" id="current_level" name="current_level" 
                       value="<?php echo htmlspecialchars($userProfile['current_level'] ?? ''); ?>"
                       <?php echo isFieldReadonly('current_level', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('graduation_year', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="graduation_year" class="form-label">Expected Graduation Year</label>
                <input type="number" class="form-control" id="graduation_year" name="graduation_year" 
                       value="<?php echo $userProfile['graduation_year'] ?? ''; ?>"
                       min="<?php echo date('Y'); ?>" max="<?php echo date('Y') + 10; ?>"
                       <?php echo isFieldReadonly('graduation_year', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('gpa', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="gpa" class="form-label">GPA</label>
                <input type="text" class="form-control" id="gpa" name="gpa" 
                       value="<?php echo $userProfile['gpa'] ?? ''; ?>" readonly>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Parent-Specific Information -->
<?php if ($userRole === 'Parent'): ?>
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="fas fa-users me-2"></i>Parent/Guardian Information</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <?php if (shouldDisplayField('relationship_to_student', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="relationship_to_student" class="form-label">
                    Relationship to Student <?php echo isFieldRequired('relationship_to_student', $currentConfig) ? '<span class="text-danger">*</span>' : ''; ?>
                </label>
                <select class="form-select" id="relationship_to_student" name="relationship_to_student"
                        <?php echo isFieldRequired('relationship_to_student', $currentConfig) ? 'required' : ''; ?>
                        <?php echo isFieldReadonly('relationship_to_student', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="">Select Relationship</option>
                    <option value="Father" <?php echo ($userProfile['relationship_to_student'] ?? '') === 'Father' ? 'selected' : ''; ?>>Father</option>
                    <option value="Mother" <?php echo ($userProfile['relationship_to_student'] ?? '') === 'Mother' ? 'selected' : ''; ?>>Mother</option>
                    <option value="Guardian" <?php echo ($userProfile['relationship_to_student'] ?? '') === 'Guardian' ? 'selected' : ''; ?>>Guardian</option>
                    <option value="Stepfather" <?php echo ($userProfile['relationship_to_student'] ?? '') === 'Stepfather' ? 'selected' : ''; ?>>Stepfather</option>
                    <option value="Stepmother" <?php echo ($userProfile['relationship_to_student'] ?? '') === 'Stepmother' ? 'selected' : ''; ?>>Stepmother</option>
                    <option value="Grandparent" <?php echo ($userProfile['relationship_to_student'] ?? '') === 'Grandparent' ? 'selected' : ''; ?>>Grandparent</option>
                    <option value="Other" <?php echo ($userProfile['relationship_to_student'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
                </select>
            </div>
            
            <?php if (shouldDisplayField('occupation', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="occupation" class="form-label">Occupation</label>
                <input type="text" class="form-control" id="occupation" name="occupation" 
                       value="<?php echo htmlspecialchars($userProfile['occupation'] ?? ''); ?>"
                       <?php echo isFieldReadonly('occupation', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="row">
            <?php if (shouldDisplayField('workplace', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="workplace" class="form-label">Workplace</label>
                <input type="text" class="form-control" id="workplace" name="workplace" 
                       value="<?php echo htmlspecialchars($userProfile['workplace'] ?? ''); ?>"
                       <?php echo isFieldReadonly('workplace', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('preferred_contact_method', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="preferred_contact_method" class="form-label">Preferred Contact Method</label>
                <select class="form-select" id="preferred_contact_method" name="preferred_contact_method"
                        <?php echo isFieldReadonly('preferred_contact_method', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="Phone" <?php echo ($userProfile['preferred_contact_method'] ?? '') === 'Phone' ? 'selected' : ''; ?>>Phone Call</option>
                    <option value="Email" <?php echo ($userProfile['preferred_contact_method'] ?? '') === 'Email' ? 'selected' : ''; ?>>Email</option>
                    <option value="SMS" <?php echo ($userProfile['preferred_contact_method'] ?? '') === 'SMS' ? 'selected' : ''; ?>>SMS/Text Message</option>
                    <option value="WhatsApp" <?php echo ($userProfile['preferred_contact_method'] ?? '') === 'WhatsApp' ? 'selected' : ''; ?>>WhatsApp</option>
                </select>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Contact Information -->
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="fas fa-map-marker-alt me-2"></i>Contact Information</h6>
    </div>
    <div class="card-body">
        <?php if (shouldDisplayField('address', $currentConfig)): ?>
        <div class="mb-3">
            <label for="address" class="form-label">Address</label>
            <textarea class="form-control" id="address" name="address" rows="2"
                      <?php echo isFieldReadonly('address', $currentConfig, $canEdit) ? 'readonly' : ''; ?>><?php echo htmlspecialchars($userProfile['address'] ?? ''); ?></textarea>
        </div>
        <?php endif; ?>
        
        <div class="row">
            <?php if (shouldDisplayField('city', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="city" class="form-label">City</label>
                <input type="text" class="form-control" id="city" name="city" 
                       value="<?php echo htmlspecialchars($userProfile['city'] ?? ''); ?>"
                       <?php echo isFieldReadonly('city', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('state', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="state" class="form-label">State</label>
                <input type="text" class="form-control" id="state" name="state" 
                       value="<?php echo htmlspecialchars($userProfile['state'] ?? ''); ?>"
                       <?php echo isFieldReadonly('state', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('country', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="country" class="form-label">Country</label>
                <input type="text" class="form-control" id="country" name="country" 
                       value="<?php echo htmlspecialchars($userProfile['country'] ?? ''); ?>"
                       <?php echo isFieldReadonly('country', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="row">
            <?php if (shouldDisplayField('alternate_phone', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="alternate_phone" class="form-label">Alternate Phone</label>
                <input type="tel" class="form-control" id="alternate_phone" name="alternate_phone" 
                       value="<?php echo htmlspecialchars($userProfile['alternate_phone'] ?? ''); ?>"
                       <?php echo isFieldReadonly('alternate_phone', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('emergency_contact_name', $currentConfig)): ?>
            <div class="col-md-6 mb-3">
                <label for="emergency_contact_name" class="form-label">Emergency Contact Name</label>
                <input type="text" class="form-control" id="emergency_contact_name" name="emergency_contact_name" 
                       value="<?php echo htmlspecialchars($userProfile['emergency_contact_name'] ?? ''); ?>"
                       <?php echo isFieldReadonly('emergency_contact_name', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
        </div>
        
        <?php if (shouldDisplayField('emergency_contact_phone', $currentConfig)): ?>
        <div class="mb-3">
            <label for="emergency_contact_phone" class="form-label">Emergency Contact Phone</label>
            <input type="tel" class="form-control" id="emergency_contact_phone" name="emergency_contact_phone" 
                   value="<?php echo htmlspecialchars($userProfile['emergency_contact_phone'] ?? ''); ?>"
                   <?php echo isFieldReadonly('emergency_contact_phone', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Additional Information -->
<div class="card mb-3">
    <div class="card-header">
        <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Additional Information</h6>
    </div>
    <div class="card-body">
        <div class="row">
            <?php if (shouldDisplayField('religion', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="religion" class="form-label">Religion</label>
                <input type="text" class="form-control" id="religion" name="religion" 
                       value="<?php echo htmlspecialchars($userProfile['religion'] ?? ''); ?>"
                       <?php echo isFieldReadonly('religion', $currentConfig, $canEdit) ? 'readonly' : ''; ?>>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('blood_group', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="blood_group" class="form-label">Blood Group</label>
                <select class="form-select" id="blood_group" name="blood_group"
                        <?php echo isFieldReadonly('blood_group', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="">Select Blood Group</option>
                    <?php 
                    $bloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
                    foreach ($bloodGroups as $group): 
                    ?>
                    <option value="<?php echo $group; ?>" <?php echo ($userProfile['blood_group'] ?? '') === $group ? 'selected' : ''; ?>>
                        <?php echo $group; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            
            <?php if (shouldDisplayField('marital_status', $currentConfig)): ?>
            <div class="col-md-4 mb-3">
                <label for="marital_status" class="form-label">Marital Status</label>
                <select class="form-select" id="marital_status" name="marital_status"
                        <?php echo isFieldReadonly('marital_status', $currentConfig, $canEdit) ? 'disabled' : ''; ?>>
                    <option value="">Select Status</option>
                    <option value="Single" <?php echo ($userProfile['marital_status'] ?? '') === 'Single' ? 'selected' : ''; ?>>Single</option>
                    <option value="Married" <?php echo ($userProfile['marital_status'] ?? '') === 'Married' ? 'selected' : ''; ?>>Married</option>
                    <option value="Divorced" <?php echo ($userProfile['marital_status'] ?? '') === 'Divorced' ? 'selected' : ''; ?>>Divorced</option>
                    <option value="Widowed" <?php echo ($userProfile['marital_status'] ?? '') === 'Widowed' ? 'selected' : ''; ?>>Widowed</option>
                    <option value="Separated" <?php echo ($userProfile['marital_status'] ?? '') === 'Separated' ? 'selected' : ''; ?>>Separated</option>
                </select>
            </div>
            <?php endif; ?>
        </div>
        
        <?php if (shouldDisplayField('bio', $currentConfig)): ?>
        <div class="mb-3">
            <label for="bio" class="form-label">Bio</label>
            <textarea class="form-control" id="bio" name="bio" rows="4"
                      <?php echo isFieldReadonly('bio', $currentConfig, $canEdit) ? 'readonly' : ''; ?>><?php echo htmlspecialchars($userProfile['bio'] ?? ''); ?></textarea>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($canEdit): ?>
<div class="d-flex justify-content-end gap-2">
    <button type="button" class="btn btn-secondary" onclick="window.history.back()">
        <i class="fas fa-arrow-left me-1"></i> Back
    </button>
    <button type="submit" class="btn btn-primary">
        <i class="fas fa-save me-1"></i> Save Changes
    </button>
</div>
<?php endif; ?>

</form>

<script src="../assets/js/profile_management.js"></script>