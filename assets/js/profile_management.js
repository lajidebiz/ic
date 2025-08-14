/**
 * Profile Management JavaScript
 * Handles dynamic form behavior, validation, and role-specific field visibility
 */

class ProfileManager {
    constructor() {
        this.currentRole = null;
        this.currentStaffType = null;
        this.formData = {};
        this.validationRules = {};
        this.autoSaveEnabled = true;
        this.autoSaveInterval = 30000; // 30 seconds
        this.autoSaveTimer = null;
        
        this.init();
    }
    
    init() {
        this.setupEventListeners();
        this.loadUserProfile();
        this.initializeValidation();
        this.setupAutoSave();
        this.handleStaffTypeChange();
    }
    
    setupEventListeners() {
        // Staff type change handler
        const staffTypeSelect = document.getElementById('staff_type');
        if (staffTypeSelect) {
            staffTypeSelect.addEventListener('change', (e) => {
                this.handleStaffTypeChange(e.target.value);
            });
        }
        
        // Form submission handler
        const profileForm = document.getElementById('profileForm');
        if (profileForm) {
            profileForm.addEventListener('submit', (e) => {
                this.handleFormSubmit(e);
            });
        }
        
        // Profile picture upload handler
        const profilePictureInput = document.getElementById('profile_picture');
        if (profilePictureInput) {
            profilePictureInput.addEventListener('change', (e) => {
                this.handleProfilePictureUpload(e);
            });
        }
        
        // Real-time validation
        const formInputs = document.querySelectorAll('input, select, textarea');
        formInputs.forEach(input => {
            input.addEventListener('blur', (e) => {
                this.validateField(e.target);
            });
            
            input.addEventListener('input', (e) => {
                this.clearFieldError(e.target);
                if (this.autoSaveEnabled) {
                    this.scheduleAutoSave();
                }
            });
        });
        
        // Department filtering based on staff type
        this.setupDepartmentFiltering();
    }
    
    handleStaffTypeChange(staffType = null) {
        if (!staffType) {
            const staffTypeSelect = document.getElementById('staff_type');
            staffType = staffTypeSelect ? staffTypeSelect.value : null;
        }
        
        this.currentStaffType = staffType;
        
        // Show/hide academic-specific fields
        const academicFields = document.querySelectorAll('.academic-only');
        const nonAcademicFields = document.querySelectorAll('.non-academic-only');
        
        academicFields.forEach(field => {
            if (staffType === 'Academic') {
                field.style.display = 'block';
                this.setFieldRequired(field, true);
            } else {
                field.style.display = 'none';
                this.setFieldRequired(field, false);
            }
        });
        
        nonAcademicFields.forEach(field => {
            if (staffType === 'Non-Academic') {
                field.style.display = 'block';
            } else {
                field.style.display = 'none';
            }
        });
        
        // Update department options
        this.updateDepartmentOptions(staffType);
        
        // Update validation rules
        this.updateValidationRules(staffType);
    }
    
    setupDepartmentFiltering() {
        const departmentSelect = document.getElementById('department');
        if (!departmentSelect) return;
        
        // Store original options
        this.originalDepartmentOptions = Array.from(departmentSelect.options);
    }
    
    updateDepartmentOptions(staffType) {
        const departmentSelect = document.getElementById('department');
        if (!departmentSelect || !this.originalDepartmentOptions) return;
        
        // Clear current options
        departmentSelect.innerHTML = '<option value="">Select Department</option>';
        
        // Filter and add appropriate options
        this.originalDepartmentOptions.forEach(option => {
            if (option.value === '') return; // Skip empty option
            
            const optgroup = option.parentElement;
            const isAcademic = optgroup && optgroup.classList.contains('academic-only');
            const isNonAcademic = optgroup && optgroup.classList.contains('non-academic-only');
            
            if ((staffType === 'Academic' && isAcademic) || 
                (staffType === 'Non-Academic' && isNonAcademic)) {
                departmentSelect.appendChild(option.cloneNode(true));
            }
        });
    }
    
    setFieldRequired(container, required) {
        const inputs = container.querySelectorAll('input, select, textarea');
        inputs.forEach(input => {
            if (required && input.hasAttribute('data-required')) {
                input.setAttribute('required', 'required');
            } else if (!required) {
                input.removeAttribute('required');
            }
        });
    }
    
    updateValidationRules(staffType) {
        this.validationRules = {
            email: {
                required: true,
                pattern: /^[^\s@]+@[^\s@]+\.[^\s@]+$/,
                message: 'Please enter a valid email address'
            },
            phone: {
                required: this.currentRole === 'Parent',
                pattern: /^[\+]?[1-9][\d]{0,15}$/,
                message: 'Please enter a valid phone number'
            }
        };
        
        // Role-specific validation rules
        if (this.currentRole === 'Teacher' || this.currentRole === 'Academic Staff' || this.currentRole === 'Non-Academic Staff') {
            this.validationRules.staff_type = {
                required: true,
                message: 'Please select staff type'
            };
            
            if (staffType === 'Academic') {
                this.validationRules.department = {
                    required: true,
                    message: 'Please select a department'
                };
                this.validationRules.specialization = {
                    required: true,
                    message: 'Please enter your specialization'
                };
            }
        }
        
        if (this.currentRole === 'Parent') {
            this.validationRules.relationship_to_student = {
                required: true,
                message: 'Please select your relationship to the student'
            };
        }
    }
    
    validateField(field) {
        const fieldName = field.name;
        const value = field.value.trim();
        const rules = this.validationRules[fieldName];
        
        if (!rules) return true;
        
        // Check required
        if (rules.required && !value) {
            this.showFieldError(field, rules.message || `${fieldName} is required`);
            return false;
        }
        
        // Check pattern
        if (value && rules.pattern && !rules.pattern.test(value)) {
            this.showFieldError(field, rules.message || `Invalid ${fieldName} format`);
            return false;
        }
        
        // Check custom validation
        if (rules.validate && typeof rules.validate === 'function') {
            const customResult = rules.validate(value);
            if (customResult !== true) {
                this.showFieldError(field, customResult);
                return false;
            }
        }
        
        this.clearFieldError(field);
        return true;
    }
    
    showFieldError(field, message) {
        this.clearFieldError(field);
        
        field.classList.add('is-invalid');
        
        const errorDiv = document.createElement('div');
        errorDiv.className = 'invalid-feedback';
        errorDiv.textContent = message;
        
        field.parentNode.appendChild(errorDiv);
    }
    
    clearFieldError(field) {
        field.classList.remove('is-invalid');
        
        const errorDiv = field.parentNode.querySelector('.invalid-feedback');
        if (errorDiv) {
            errorDiv.remove();
        }
    }
    
    validateForm() {
        const formInputs = document.querySelectorAll('input[required], select[required], textarea[required]');
        let isValid = true;
        
        formInputs.forEach(input => {
            if (!this.validateField(input)) {
                isValid = false;
            }
        });
        
        return isValid;
    }
    
    handleFormSubmit(e) {
        e.preventDefault();
        
        if (!this.validateForm()) {
            this.showAlert('Please correct the errors in the form before submitting.', 'error');
            return;
        }
        
        const formData = new FormData(e.target);
        formData.append('action', 'update_profile');
        formData.append('role', this.currentRole);
        
        this.submitForm(formData);
    }
    
    async submitForm(formData) {
        try {
            this.showLoading(true);
            
            const response = await fetch('profiles.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            
            if (result.success) {
                this.showAlert('Profile updated successfully!', 'success');
                this.clearAutoSaveData();
                
                // Update profile completion if provided
                if (result.profile_completion) {
                    this.updateProfileCompletion(result.profile_completion);
                }
            } else {
                this.showAlert(result.message || 'An error occurred while updating the profile.', 'error');
            }
        } catch (error) {
            console.error('Form submission error:', error);
            this.showAlert('An error occurred while updating the profile.', 'error');
        } finally {
            this.showLoading(false);
        }
    }
    
    async handleProfilePictureUpload(e) {
        const file = e.target.files[0];
        if (!file) return;
        
        // Validate file
        const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        const maxSize = 5 * 1024 * 1024; // 5MB
        
        if (!validTypes.includes(file.type)) {
            this.showAlert('Please select a valid image file (JPEG, PNG, or GIF).', 'error');
            e.target.value = '';
            return;
        }
        
        if (file.size > maxSize) {
            this.showAlert('File size must be less than 5MB.', 'error');
            e.target.value = '';
            return;
        }
        
        // Preview image
        this.previewProfilePicture(file);
        
        // Upload image
        const formData = new FormData();
        formData.append('profile_picture', file);
        formData.append('action', 'upload_profile_picture');
        
        try {
            this.showLoading(true);
            
            const response = await fetch('profiles.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            
            if (result.success) {
                this.showAlert('Profile picture updated successfully!', 'success');
                
                // Update profile picture display
                const profileImg = document.querySelector('.profile-picture img');
                if (profileImg && result.image_url) {
                    profileImg.src = result.image_url + '?t=' + Date.now();
                }
            } else {
                this.showAlert(result.message || 'Failed to upload profile picture.', 'error');
            }
        } catch (error) {
            console.error('Profile picture upload error:', error);
            this.showAlert('An error occurred while uploading the profile picture.', 'error');
        } finally {
            this.showLoading(false);
        }
    }
    
    previewProfilePicture(file) {
        const reader = new FileReader();
        reader.onload = (e) => {
            const profileImg = document.querySelector('.profile-picture img');
            if (profileImg) {
                profileImg.src = e.target.result;
            }
        };
        reader.readAsDataURL(file);
    }
    
    async loadUserProfile() {
        try {
            const response = await fetch('profiles.php?action=get_profile', {
                method: 'GET'
            });
            
            const result = await response.json();
            
            if (result.success && result.data) {
                this.currentRole = result.data.role_name;
                this.currentStaffType = result.data.staff_type;
                this.populateForm(result.data);
                this.updateValidationRules(this.currentStaffType);
                this.handleStaffTypeChange(this.currentStaffType);
            }
        } catch (error) {
            console.error('Error loading user profile:', error);
        }
    }
    
    populateForm(data) {
        Object.keys(data).forEach(key => {
            const field = document.getElementById(key);
            if (field && data[key] !== null) {
                if (field.type === 'checkbox') {
                    field.checked = data[key] == 1;
                } else {
                    field.value = data[key];
                }
            }
        });
    }
    
    setupAutoSave() {
        if (!this.autoSaveEnabled) return;
        
        // Load saved data on page load
        this.loadAutoSaveData();
        
        // Save data periodically
        this.scheduleAutoSave();
    }
    
    scheduleAutoSave() {
        if (this.autoSaveTimer) {
            clearTimeout(this.autoSaveTimer);
        }
        
        this.autoSaveTimer = setTimeout(() => {
            this.saveFormData();
        }, this.autoSaveInterval);
    }
    
    saveFormData() {
        const formData = {};
        const formInputs = document.querySelectorAll('input, select, textarea');
        
        formInputs.forEach(input => {
            if (input.name) {
                formData[input.name] = input.value;
            }
        });
        
        localStorage.setItem('profile_form_draft', JSON.stringify(formData));
    }
    
    loadAutoSaveData() {
        const savedData = localStorage.getItem('profile_form_draft');
        if (savedData) {
            try {
                const formData = JSON.parse(savedData);
                
                // Ask user if they want to restore
                if (confirm('Found unsaved changes. Would you like to restore them?')) {
                    this.populateForm(formData);
                }
            } catch (error) {
                console.error('Error loading auto-save data:', error);
            }
        }
    }
    
    clearAutoSaveData() {
        localStorage.removeItem('profile_form_draft');
    }
    
    updateProfileCompletion(percentage) {
        const progressBar = document.querySelector('.profile-completion .progress-bar');
        const progressText = document.querySelector('.profile-completion .completion-text');
        
        if (progressBar) {
            progressBar.style.width = percentage + '%';
            progressBar.setAttribute('aria-valuenow', percentage);
        }
        
        if (progressText) {
            progressText.textContent = `${percentage}% Complete`;
        }
    }
    
    showAlert(message, type = 'info') {
        // Remove existing alerts
        const existingAlerts = document.querySelectorAll('.alert-custom');
        existingAlerts.forEach(alert => alert.remove());
        
        // Create new alert
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show alert-custom`;
        alertDiv.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        // Insert at top of form
        const form = document.getElementById('profileForm');
        if (form) {
            form.insertBefore(alertDiv, form.firstChild);
        }
        
        // Auto-dismiss after 5 seconds
        setTimeout(() => {
            if (alertDiv.parentNode) {
                alertDiv.remove();
            }
        }, 5000);
    }
    
    showLoading(show) {
        const submitBtn = document.querySelector('button[type="submit"]');
        if (!submitBtn) return;
        
        if (show) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Saving...';
        } else {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-save me-1"></i> Save Changes';
        }
    }
    
    initializeValidation() {
        // Add Bootstrap validation classes
        const form = document.getElementById('profileForm');
        if (form) {
            form.classList.add('needs-validation');
            form.noValidate = true;
        }
    }
}

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    window.profileManager = new ProfileManager();
});

// Utility functions for backward compatibility
function showAlert(message, type = 'info') {
    if (window.profileManager) {
        window.profileManager.showAlert(message, type);
    }
}

function previewProfilePicture(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        if (window.profileManager) {
            window.profileManager.previewProfilePicture(file);
        }
    }
}