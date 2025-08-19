-- EKSU International College Portal Database Schema
-- Created for comprehensive school management system

CREATE DATABASE IF NOT EXISTS eksu_portal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eksu_portal;

-- Courses table (combines subjects with specific class levels)
CREATE TABLE courses (
    course_id INT PRIMARY KEY AUTO_INCREMENT,
    subject_id INT,
    class_level VARCHAR(20), -- e.g., "Grade 10", "JSS 1"
    course_code VARCHAR(20) UNIQUE, -- e.g., "MATH10A"
    course_title VARCHAR(150), -- e.g., "Mathematics - Grade 10"
    credit_units INT DEFAULT 1,
    is_compulsory BOOLEAN DEFAULT TRUE,
    academic_year_id INT,
    teacher_id INT,
    description TEXT,
    prerequisites JSON, -- ["MATH9"]
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(year_id),
    FOREIGN KEY (teacher_id) REFERENCES users(user_id)
);

-- Student enrollments (many-to-many: students can take multiple courses)
CREATE TABLE student_enrollments (
    enrollment_id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT,
    course_id INT,
    enrollment_date DATE DEFAULT (CURRENT_DATE),
    enrollment_status ENUM('Enrolled', 'Dropped', 'Completed', 'Failed') DEFAULT 'Enrolled',
    grade VARCHAR(5), -- A, B, C, D, F
    score DECIMAL(5,2), -- 0.00 to 100.00
    attendance_percentage DECIMAL(5,2),
    academic_year_id INT,
    semester ENUM('First', 'Second', 'Third') DEFAULT 'First',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_enrollment (student_id, course_id, academic_year_id, semester),
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(course_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(year_id)
);

-- Class schedules/timetables
CREATE TABLE class_schedules (
    schedule_id INT PRIMARY KEY AUTO_INCREMENT,
    course_id INT,
    class_id INT,
    day_of_week ENUM('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'),
    start_time TIME,
    end_time TIME,
    classroom VARCHAR(50),
    academic_year_id INT,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (course_id) REFERENCES courses(course_id),
    FOREIGN KEY (class_id) REFERENCES classes(class_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(year_id)
);
-- Personal Information
date_of_birth DATE,
gender ENUM('Male', 'Female', 'Other'),
address TEXT,
city VARCHAR(50),
state VARCHAR(50),
country VARCHAR(50) DEFAULT 'Nigeria',

-- Contact Information
alternate_phone VARCHAR(20),
emergency_contact_name VARCHAR(100),
emergency_contact_phone VARCHAR(20),

-- Bio and Professional
bio TEXT,
qualifications TEXT,
department VARCHAR(100),
position VARCHAR(100),

-- Additional Profile Data
nationality VARCHAR(50) DEFAULT 'Nigerian',
religion VARCHAR(50),
blood_group VARCHAR(5),
marital_status ENUM('Single', 'Married', 'Divorced', 'Widowed'),

-- System Fields
profile_completion_percentage TINYINT DEFAULT 0,
profile_visibility ENUM('Public', 'Private', 'Limited') DEFAULT 'Limited'

-- Roles table
CREATE TABLE roles (
    role_id INT PRIMARY KEY AUTO_INCREMENT,
    role_name VARCHAR(50) NOT NULL UNIQUE,
    role_description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default roles
INSERT INTO roles (role_id, role_name, role_description) VALUES
(1, 'Super Admin', 'Full system access and control'),
(2, 'Admin', 'Administrative access to most features'),
(3, 'Guest', 'Limited access - default role for new users'),
(4, 'Student', 'Student portal access'),
(5, 'Teacher', 'Teacher portal access'),
(6, 'Parent', 'Parent portal access'),
(7, 'Accountant', 'Financial management access'),
(8, 'Librarian', 'Library management access');

-- Permissions table
CREATE TABLE permissions (
    permission_id INT PRIMARY KEY AUTO_INCREMENT,
    permission_name VARCHAR(100) NOT NULL UNIQUE,
    permission_description TEXT,
    module_name VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert default permissions
INSERT INTO permissions (permission_name, permission_description, module_name) VALUES
('user_management', 'Manage users (create, edit, delete)', 'users'),
('role_management', 'Manage roles and permissions', 'roles'),
('student_management', 'Manage student records', 'students'),
('teacher_management', 'Manage teacher records', 'teachers'),
('academic_management', 'Manage classes, subjects, timetables', 'academics'),
('finance_management', 'Manage fees, payments, invoices', 'finance'),
('library_management', 'Manage library books and transactions', 'library'),
('report_generation', 'Generate and view reports', 'reports'),
('system_settings', 'Modify system configurations', 'settings'),
('audit_logs', 'View system audit logs', 'logs'),
('profile_view_own', 'View own profile', 'profiles'),
('profile_edit_own', 'Edit own profile', 'profiles'),
('profile_view_others', 'View other users profiles', 'profiles'),
('profile_edit_others', 'Edit other users profiles', 'profiles'),
('profile_management', 'Full profile management access', 'profiles');

-- Role permissions junction table
CREATE TABLE role_permissions (
    role_id INT,
    permission_id INT,
    granted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (role_id, permission_id),
    FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE CASCADE,
    FOREIGN KEY (permission_id) REFERENCES permissions(permission_id) ON DELETE CASCADE
);

-- Grant all permissions to Super Admin
INSERT INTO role_permissions (role_id, permission_id)
SELECT 1, permission_id FROM permissions;

-- Grant most permissions to Admin (excluding system_settings)
INSERT INTO role_permissions (role_id, permission_id)
SELECT 2, permission_id FROM permissions WHERE permission_name != 'system_settings';

-- Grant basic profile permissions to all roles (view and edit own profile)
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id 
FROM roles r, permissions p 
WHERE p.permission_name IN ('profile_view_own', 'profile_edit_own');

-- Grant profile viewing permissions to Teachers and Parents (to view student profiles)
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id 
FROM roles r, permissions p 
WHERE r.role_name IN ('Teacher', 'Parent') 
AND p.permission_name = 'profile_view_others';

-- Grant full profile management to Super Admin and Admin
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id 
FROM roles r, permissions p 
WHERE r.role_name IN ('Super Admin', 'Admin') 
AND p.permission_name IN ('profile_view_others', 'profile_edit_others', 'profile_management');

-- Users table
CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    surname VARCHAR(50) NOT NULL,
    other_name VARCHAR(50) NOT NULL,
    phone VARCHAR(20),
    role_id INT DEFAULT 3,
    profile_picture VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    email_verified BOOLEAN DEFAULT FALSE,
    two_factor_enabled BOOLEAN DEFAULT FALSE,
    two_factor_secret VARCHAR(32),
    last_login TIMESTAMP NULL,
    password_reset_token VARCHAR(100),
    password_reset_expires TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (role_id) REFERENCES roles(role_id)
);

-- Create default super admin user (password: admin123)
INSERT INTO users (username, email, password_hash, surname, other_name, role_id, is_active, email_verified) VALUES
('admin', 'admin@eksu.edu.ng', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System', 'Administrator', 1, TRUE, TRUE);

-- Login history table
CREATE TABLE login_history (
    login_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    logout_time TIMESTAMP NULL,
    session_duration INT,
    login_status ENUM('success', 'failed', 'blocked') DEFAULT 'success',
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Audit logs table
CREATE TABLE audit_logs (
    log_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
);

-- Sessions table for custom session handling
CREATE TABLE user_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    user_id INT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Academic year table
CREATE TABLE academic_years (
    year_id INT PRIMARY KEY AUTO_INCREMENT,
    year_name VARCHAR(20) NOT NULL UNIQUE,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Classes table
CREATE TABLE classes (
    class_id INT PRIMARY KEY AUTO_INCREMENT,
    class_name VARCHAR(50) NOT NULL,
    class_level VARCHAR(20),
    class_teacher_id INT,
    academic_year_id INT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (class_teacher_id) REFERENCES users(user_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(year_id)
);

-- Subjects table
CREATE TABLE subjects (
    subject_id INT PRIMARY KEY AUTO_INCREMENT,
    subject_name VARCHAR(100) NOT NULL,
    subject_code VARCHAR(20) UNIQUE,
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Students table
CREATE TABLE students (
    student_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE,
    admission_number VARCHAR(20) UNIQUE NOT NULL,
    class_id INT,
    date_of_birth DATE,
    gender ENUM('Male', 'Female'),
    address TEXT,
    parent_id INT,
    admission_date DATE,
    status ENUM('Active', 'Inactive', 'Graduated', 'Transferred') DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (class_id) REFERENCES classes(class_id),
    FOREIGN KEY (parent_id) REFERENCES users(user_id)
);

-- System settings table
CREATE TABLE system_settings (
    setting_id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    setting_type ENUM('text', 'number', 'boolean', 'json') DEFAULT 'text',
    description TEXT,
    updated_by INT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by) REFERENCES users(user_id)
);

-- Insert default system settings
INSERT INTO system_settings (setting_key, setting_value, setting_type, description) VALUES
('school_name', 'EKSU International College, Ado-Ekiti', 'text', 'Official school name'),
('school_address', 'Ado-Ekiti, Ekiti State, Nigeria', 'text', 'School address'),
('school_phone', '+234-XXX-XXX-XXXX', 'text', 'School contact phone'),
('school_email', 'info@eksu.edu.ng', 'text', 'School contact email'),
('academic_session', '2024/2025', 'text', 'Current academic session'),
('theme_color', '#722F37', 'text', 'Primary theme color (wine)'),
('logo_url', 'assets/images/logo.png', 'text', 'School logo path'),
('timezone', 'Africa/Lagos', 'text', 'System timezone'),
('currency', 'NGN', 'text', 'Default currency'),
('session_timeout', '3600', 'number', 'Session timeout in seconds');

-- Add to students table
ALTER TABLE students ADD COLUMN (
    current_level VARCHAR(20), -- "JSS 1", "SSS 2", etc.
    graduation_year YEAR,
    total_credits_earned INT DEFAULT 0,
    gpa DECIMAL(3,2), -- Grade Point Average
    class_rank INT,
    scholarship_status ENUM('None', 'Partial', 'Full') DEFAULT 'None'
);

-- Assessment/Exam results
CREATE TABLE assessments (
    assessment_id INT PRIMARY KEY AUTO_INCREMENT,
    course_id INT,
    assessment_type ENUM('Quiz', 'Test', 'Exam', 'Assignment', 'Project'),
    title VARCHAR(150),
    max_score DECIMAL(5,2),
    weight_percentage DECIMAL(5,2), -- How much this contributes to final grade
    assessment_date DATE,
    academic_year_id INT,
    semester ENUM('First', 'Second', 'Third'),
    created_by INT, -- teacher_id
    FOREIGN KEY (course_id) REFERENCES courses(course_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(year_id),
    FOREIGN KEY (created_by) REFERENCES users(user_id)
);

ALTER TABLE users 
ADD COLUMN gender ENUM('Male', 'Female', 'Other'),
ADD COLUMN address TEXT,
ADD COLUMN city VARCHAR(50),
ADD COLUMN state VARCHAR(50),
ADD COLUMN country VARCHAR(50) DEFAULT 'Nigeria',
ADD COLUMN alternate_phone VARCHAR(20),
ADD COLUMN emergency_contact_name VARCHAR(100),
ADD COLUMN emergency_contact_phone VARCHAR(20),
ADD COLUMN bio TEXT,
ADD COLUMN qualifications TEXT,
ADD COLUMN department VARCHAR(100),
ADD COLUMN position VARCHAR(100),
ADD COLUMN nationality VARCHAR(50) DEFAULT 'Nigerian',
ADD COLUMN religion VARCHAR(50),
ADD COLUMN blood_group VARCHAR(5),
ADD COLUMN marital_status ENUM('Single', 'Married', 'Divorced', 'Widowed'),
ADD COLUMN profile_completion_percentage TINYINT DEFAULT 0,
ADD COLUMN profile_visibility ENUM('Public', 'Private', 'Limited') DEFAULT 'Limited',
ADD COLUMN date_of_birth DATE;

CREATE TABLE student_assessment_scores (
    score_id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT,
    assessment_id INT,
    score DECIMAL(5,2),
    submitted_at TIMESTAMP,
    graded_at TIMESTAMP,
    graded_by INT, -- teacher_id
    comments TEXT,
    UNIQUE KEY unique_student_assessment (student_id, assessment_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id),
    FOREIGN KEY (assessment_id) REFERENCES assessments(assessment_id),
    FOREIGN KEY (graded_by) REFERENCES users(user_id)
);

ALTER TABLE users 
ADD COLUMN date_of_birth DATE,
-- ... rest of the columns

-- Create essential indexes for performance and common queries
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_username ON users(username);
CREATE INDEX idx_users_role ON users(role_id);

-- Ensure phone numbers are unique across users (allows multiple NULLs)
ALTER TABLE users ADD UNIQUE KEY uniq_users_phone (phone);

-- Performance-focused composite indexes for users
CREATE INDEX idx_users_active_created ON users(is_active, created_at);
CREATE INDEX idx_users_search_active ON users(surname, other_name, is_active);
CREATE INDEX idx_users_role_active ON users(role_id, is_active);
CREATE INDEX idx_users_email_active ON users(email, is_active);
CREATE INDEX idx_users_phone_active ON users(phone, is_active);

-- Audit and logging indexes
CREATE INDEX idx_login_history_user ON login_history(user_id);
CREATE INDEX idx_login_history_time ON login_history(login_time);
CREATE INDEX idx_login_history_status ON login_history(login_status, login_time);
CREATE INDEX idx_audit_logs_user ON audit_logs(user_id);
CREATE INDEX idx_audit_logs_action ON audit_logs(action);
CREATE INDEX idx_audit_logs_created ON audit_logs(created_at);
CREATE INDEX idx_audit_logs_table_record ON audit_logs(table_name, record_id);
CREATE INDEX idx_sessions_user ON user_sessions(user_id);
CREATE INDEX idx_sessions_created ON user_sessions(created_at);

-- Student and academic indexes
CREATE INDEX idx_students_admission ON students(admission_number);
CREATE INDEX idx_students_user_class ON students(user_id, class_id);
ALTER TABLE users ADD COLUMN (
    current_level VARCHAR(20), -- "JSS 1", "SSS 2", etc.
    graduation_year YEAR,
    total_credits_earned INT DEFAULT 0,
    gpa DECIMAL(3,2), -- Grade Point Average
    class_rank INT,
    scholarship_status ENUM('None', 'Partial', 'Full') DEFAULT 'None'
);

-- Assessment/Exam results
CREATE TABLE assessments (
    assessment_id INT PRIMARY KEY AUTO_INCREMENT,
    course_id INT,
    assessment_type ENUM('Quiz', 'Test', 'Exam', 'Assignment', 'Project'),
    title VARCHAR(150),
    max_score DECIMAL(5,2),
    weight_percentage DECIMAL(5,2), -- How much this contributes to final grade
    assessment_date DATE,
    academic_year_id INT,
    semester ENUM('First', 'Second', 'Third'),
    created_by INT, -- teacher_id
    FOREIGN KEY (course_id) REFERENCES courses(course_id),
    FOREIGN KEY (academic_year_id) REFERENCES academic_years(year_id),
    FOREIGN KEY (created_by) REFERENCES users(user_id)
);

ALTER TABLE users 
ADD COLUMN gender ENUM('Male', 'Female', 'Other'),
ADD COLUMN address TEXT,
ADD COLUMN city VARCHAR(50),
ADD COLUMN state VARCHAR(50),
ADD COLUMN country VARCHAR(50) DEFAULT 'Nigeria',
ADD COLUMN alternate_phone VARCHAR(20),
ADD COLUMN emergency_contact_name VARCHAR(100),
ADD COLUMN emergency_contact_phone VARCHAR(20),
ADD COLUMN bio TEXT,
ADD COLUMN qualifications TEXT,
ADD COLUMN department VARCHAR(100),
ADD COLUMN position VARCHAR(100),
ADD COLUMN nationality VARCHAR(50) DEFAULT 'Nigerian',
ADD COLUMN religion VARCHAR(50),
ADD COLUMN blood_group VARCHAR(5),
ADD COLUMN marital_status ENUM('Single', 'Married', 'Divorced', 'Widowed'),
ADD COLUMN profile_completion_percentage TINYINT DEFAULT 0,
ADD COLUMN profile_visibility ENUM('Public', 'Private', 'Limited') DEFAULT 'Limited',
ADD COLUMN date_of_birth DATE;

CREATE TABLE student_assessment_scores (
    score_id INT PRIMARY KEY AUTO_INCREMENT,
    student_id INT,
    assessment_id INT,
    score DECIMAL(5,2),
    submitted_at TIMESTAMP,
    graded_at TIMESTAMP,
    graded_by INT, -- teacher_id
    comments TEXT,
    UNIQUE KEY unique_student_assessment (student_id, assessment_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id),
    FOREIGN KEY (assessment_id) REFERENCES assessments(assessment_id),
    FOREIGN KEY (graded_by) REFERENCES users(user_id)
);

ALTER TABLE users 
ADD COLUMN date_of_birth DATE,
-- ... rest of the columns