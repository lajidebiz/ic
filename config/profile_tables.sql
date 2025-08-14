-- Additional tables for enhanced profile management
-- Teachers table for academic and non-academic staff
CREATE TABLE IF NOT EXISTS teachers (
    teacher_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    employee_id VARCHAR(50) UNIQUE NOT NULL,
    department VARCHAR(100),
    position VARCHAR(100),
    qualifications TEXT,
    specialization VARCHAR(200),
    staff_type ENUM('Academic', 'Non-Academic') DEFAULT 'Academic',
    hire_date DATE,
    salary DECIMAL(10,2),
    status ENUM('Active', 'Inactive', 'On Leave', 'Terminated') DEFAULT 'Active',
    office_location VARCHAR(100),
    office_hours VARCHAR(200),
    research_interests TEXT,
    publications TEXT,
    years_of_experience INT DEFAULT 0,
    employment_type ENUM('Full-time', 'Part-time', 'Contract', 'Visiting') DEFAULT 'Full-time',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_teacher_user_id (user_id),
    INDEX idx_teacher_employee_id (employee_id),
    INDEX idx_teacher_department (department),
    INDEX idx_teacher_staff_type (staff_type)
);

-- Parents table for parent/guardian information
CREATE TABLE IF NOT EXISTS parents (
    parent_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    occupation VARCHAR(100),
    workplace VARCHAR(200),
    relationship_to_student ENUM('Father', 'Mother', 'Guardian', 'Stepfather', 'Stepmother', 'Grandparent', 'Other') DEFAULT 'Parent',
    marital_status ENUM('Single', 'Married', 'Divorced', 'Widowed', 'Separated'),
    spouse_name VARCHAR(100),
    spouse_phone VARCHAR(20),
    spouse_email VARCHAR(100),
    annual_income DECIMAL(12,2),
    education_level ENUM('Primary', 'Secondary', 'Diploma', 'Bachelor', 'Master', 'PhD', 'Other'),
    preferred_contact_method ENUM('Phone', 'Email', 'SMS', 'WhatsApp') DEFAULT 'Phone',
    status ENUM('Active', 'Inactive') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_parent_user_id (user_id),
    INDEX idx_parent_relationship (relationship_to_student)
);

-- Add profile completion percentage to users table if not exists
ALTER TABLE users 
ADD COLUMN IF NOT EXISTS profile_completion_percentage INT DEFAULT 0;

-- Update students table to include parent_id reference
ALTER TABLE students 
ADD COLUMN IF NOT EXISTS parent_id INT,
ADD FOREIGN KEY (parent_id) REFERENCES users(user_id) ON DELETE SET NULL;

-- Create indexes for better performance
CREATE INDEX IF NOT EXISTS idx_users_role_id ON users(role_id);
CREATE INDEX IF NOT EXISTS idx_users_profile_completion ON users(profile_completion_percentage);
CREATE INDEX IF NOT EXISTS idx_students_parent_id ON students(parent_id);

-- Insert sample teacher roles if they don't exist
INSERT IGNORE INTO roles (role_name, description) VALUES 
('Academic Staff', 'Academic teaching staff'),
('Non-Academic Staff', 'Non-academic support staff');

-- Insert sample permissions for profile management
INSERT IGNORE INTO permissions (permission_name, description) VALUES 
('teacher_profile_management', 'Manage teacher profiles'),
('parent_profile_management', 'Manage parent profiles'),
('student_profile_management', 'Manage student profiles'),
('profile_view_all', 'View all user profiles'),
('profile_edit_all', 'Edit all user profiles');

-- Grant permissions to Admin role
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id 
FROM roles r, permissions p 
WHERE r.role_name = 'Admin' 
AND p.permission_name IN (
    'teacher_profile_management', 
    'parent_profile_management', 
    'student_profile_management',
    'profile_view_all',
    'profile_edit_all'
);

-- Grant self-profile permissions to all roles
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id 
FROM roles r, permissions p 
WHERE p.permission_name IN ('profile_view_own', 'profile_edit_own');

-- Create view for complete user profiles
CREATE OR REPLACE VIEW user_profiles AS
SELECT 
    u.*,
    r.role_name,
    s.admission_number,
    s.class_id,
    s.current_level,
    s.graduation_year,
    s.gpa,
    s.class_rank,
    s.total_credits_earned,
    s.scholarship_status,
    s.admission_date,
    s.status as student_status,
    t.employee_id,
    t.department,
    t.position,
    t.qualifications,
    t.specialization,
    t.staff_type,
    t.hire_date,
    t.office_location,
    t.office_hours,
    t.research_interests,
    t.publications,
    t.years_of_experience,
    t.employment_type,
    t.status as teacher_status,
    p.occupation,
    p.workplace,
    p.relationship_to_student,
    p.marital_status,
    p.spouse_name,
    p.spouse_phone,
    p.spouse_email,
    p.annual_income,
    p.education_level,
    p.preferred_contact_method,
    p.status as parent_status,
    c.class_name,
    c.class_level
FROM users u
LEFT JOIN roles r ON u.role_id = r.role_id
LEFT JOIN students s ON u.user_id = s.user_id
LEFT JOIN teachers t ON u.user_id = t.user_id
LEFT JOIN parents p ON u.user_id = p.user_id
LEFT JOIN classes c ON s.class_id = c.class_id;

-- Create trigger to update profile completion when user data changes
DELIMITER //
CREATE TRIGGER IF NOT EXISTS update_profile_completion_on_user_update
AFTER UPDATE ON users
FOR EACH ROW
BEGIN
    DECLARE completion_percentage INT DEFAULT 0;
    DECLARE total_fields INT DEFAULT 15;
    DECLARE completed_fields INT DEFAULT 0;
    
    -- Count completed base fields
    IF NEW.surname IS NOT NULL AND NEW.surname != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.other_name IS NOT NULL AND NEW.other_name != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.email IS NOT NULL AND NEW.email != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.phone IS NOT NULL AND NEW.phone != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.date_of_birth IS NOT NULL THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.gender IS NOT NULL AND NEW.gender != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.address IS NOT NULL AND NEW.address != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.city IS NOT NULL AND NEW.city != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.state IS NOT NULL AND NEW.state != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.country IS NOT NULL AND NEW.country != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.nationality IS NOT NULL AND NEW.nationality != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.religion IS NOT NULL AND NEW.religion != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.blood_group IS NOT NULL AND NEW.blood_group != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.emergency_contact_name IS NOT NULL AND NEW.emergency_contact_name != '' THEN SET completed_fields = completed_fields + 1; END IF;
    IF NEW.emergency_contact_phone IS NOT NULL AND NEW.emergency_contact_phone != '' THEN SET completed_fields = completed_fields + 1; END IF;
    
    SET completion_percentage = ROUND((completed_fields / total_fields) * 100);
    
    UPDATE users SET profile_completion_percentage = completion_percentage WHERE user_id = NEW.user_id;
END//
DELIMITER ;

-- Sample data for testing (optional)
-- INSERT INTO teachers (user_id, employee_id, department, position, staff_type) 
-- SELECT user_id, CONCAT('EKSU/AC/', YEAR(NOW()), '/', LPAD(ROW_NUMBER() OVER(), 4, '0')), 'Computer Science', 'Lecturer', 'Academic'
-- FROM users WHERE role_id = (SELECT role_id FROM roles WHERE role_name = 'Teacher') LIMIT 5;

COMMIT;