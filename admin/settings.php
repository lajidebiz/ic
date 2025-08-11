<?php
define('INCLUDED_FROM_PAGE', true);
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/middleware.php';

// Check if user is logged in and has permission
requireLogin();
requirePermission('system_settings');

// Apply security headers and CSRF protection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfMiddleware();
    rateLimitMiddleware('settings_update', 5, 300); // 5 attempts per 5 minutes
}

// Apply rate limiting for settings access
rateLimitMiddleware('settings_access', 30, 300); // 30 requests per 5 minutes

$currentUser = getCurrentUser();
$pageTitle = 'System Settings';
$db = new Database();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_general':
            $settings = [
                'school_name' => $_POST['school_name'] ?? '',
                'school_address' => $_POST['school_address'] ?? '',
                'school_phone' => $_POST['school_phone'] ?? '',
                'school_email' => $_POST['school_email'] ?? '',
                'theme_color' => $_POST['theme_color'] ?? '#722F37',
                'timezone' => $_POST['timezone'] ?? 'Africa/Lagos',
                'date_format' => $_POST['date_format'] ?? 'Y-m-d',
                'time_format' => $_POST['time_format'] ?? 'H:i:s'
            ];
            
            foreach ($settings as $key => $value) {
                updateSystemSetting($key, $value);
            }
            
            logAuditTrail($currentUser['id'], 'settings_update', 'general', 'Updated general settings');
            $success = 'General settings updated successfully!';
            break;
            
        case 'update_security':
            $settings = [
                'session_timeout' => (int)($_POST['session_timeout'] ?? 3600),
                'max_login_attempts' => (int)($_POST['max_login_attempts'] ?? 5),
                'lockout_duration' => (int)($_POST['lockout_duration'] ?? 900),
                'password_min_length' => (int)($_POST['password_min_length'] ?? 8),
                'require_password_complexity' => isset($_POST['require_password_complexity']) ? 1 : 0,
                'enable_two_factor' => isset($_POST['enable_two_factor']) ? 1 : 0,
                'force_password_change' => (int)($_POST['force_password_change'] ?? 90)
            ];
            
            foreach ($settings as $key => $value) {
                updateSystemSetting($key, $value);
            }
            
            logAuditTrail($currentUser['id'], 'settings_update', 'security', 'Updated security settings');
            $success = 'Security settings updated successfully!';
            break;
            
        case 'update_email':
            $settings = [
                'smtp_host' => $_POST['smtp_host'] ?? '',
                'smtp_port' => (int)($_POST['smtp_port'] ?? 587),
                'smtp_username' => $_POST['smtp_username'] ?? '',
                'smtp_password' => $_POST['smtp_password'] ?? '',
                'smtp_encryption' => $_POST['smtp_encryption'] ?? 'tls',
                'email_from_name' => $_POST['email_from_name'] ?? '',
                'email_from_address' => $_POST['email_from_address'] ?? ''
            ];
            
            foreach ($settings as $key => $value) {
                updateSystemSetting($key, $value);
            }
            
            logAuditTrail($currentUser['id'], 'settings_update', 'email', 'Updated email settings');
            $success = 'Email settings updated successfully!';
            break;
            
        case 'test_email':
            // Test email configuration
            $testResult = testEmailConfiguration();
            if ($testResult['success']) {
                $success = 'Email test successful! Check your inbox.';
            } else {
                $error = 'Email test failed: ' . $testResult['error'];
            }
            break;
    }
}

// Get current settings
$generalSettings = [
    'school_name' => getSystemSetting('school_name', 'EKSU International College'),
    'school_address' => getSystemSetting('school_address', ''),
    'school_phone' => getSystemSetting('school_phone', ''),
    'school_email' => getSystemSetting('school_email', ''),
    'theme_color' => getSystemSetting('theme_color', '#722F37'),
    'timezone' => getSystemSetting('timezone', 'Africa/Lagos'),
    'date_format' => getSystemSetting('date_format', 'Y-m-d'),
    'time_format' => getSystemSetting('time_format', 'H:i:s')
];

$securitySettings = [
    'session_timeout' => getSystemSetting('session_timeout', 3600),
    'max_login_attempts' => getSystemSetting('max_login_attempts', 5),
    'lockout_duration' => getSystemSetting('lockout_duration', 900),
    'password_min_length' => getSystemSetting('password_min_length', 8),
    'require_password_complexity' => getSystemSetting('require_password_complexity', 0),
    'enable_two_factor' => getSystemSetting('enable_two_factor', 0),
    'force_password_change' => getSystemSetting('force_password_change', 90)
];

$emailSettings = [
    'smtp_host' => getSystemSetting('smtp_host', ''),
    'smtp_port' => getSystemSetting('smtp_port', 587),
    'smtp_username' => getSystemSetting('smtp_username', ''),
    'smtp_password' => getSystemSetting('smtp_password', ''),
    'smtp_encryption' => getSystemSetting('smtp_encryption', 'tls'),
    'email_from_name' => getSystemSetting('email_from_name', ''),
    'email_from_address' => getSystemSetting('email_from_address', '')
];

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 mb-0">System Settings</h1>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Settings</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
    
    <?php if (isset($success)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <!-- Settings Tabs -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="settingsTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="general-tab" data-bs-toggle="tab" data-bs-target="#general" type="button" role="tab">
                                <i class="fas fa-cog me-2"></i>General
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#security" type="button" role="tab">
                                <i class="fas fa-shield-alt me-2"></i>Security
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="email-tab" data-bs-toggle="tab" data-bs-target="#email" type="button" role="tab">
                                <i class="fas fa-envelope me-2"></i>Email
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="backup-tab" data-bs-toggle="tab" data-bs-target="#backup" type="button" role="tab">
                                <i class="fas fa-database me-2"></i>Backup
                            </button>
                        </li>
                    </ul>
                </div>
                
                <div class="card-body">
                    <div class="tab-content" id="settingsTabContent">
                        <!-- General Settings -->
                        <div class="tab-pane fade show active" id="general" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_general">
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="school_name" class="form-label">School Name</label>
                                            <input type="text" class="form-control" id="school_name" name="school_name" 
                                                   value="<?php echo htmlspecialchars($generalSettings['school_name']); ?>" required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="school_phone" class="form-label">Phone Number</label>
                                            <input type="tel" class="form-control" id="school_phone" name="school_phone" 
                                                   value="<?php echo htmlspecialchars($generalSettings['school_phone']); ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="theme_color" class="form-label">Theme Color</label>
                                            <input type="color" class="form-control form-control-color" id="theme_color" name="theme_color" 
                                                   value="<?php echo htmlspecialchars($generalSettings['theme_color']); ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="date_format" class="form-label">Date Format</label>
                                            <select class="form-select" id="date_format" name="date_format">
                                                <option value="Y-m-d" <?php echo $generalSettings['date_format'] === 'Y-m-d' ? 'selected' : ''; ?>>YYYY-MM-DD</option>
                                                <option value="d/m/Y" <?php echo $generalSettings['date_format'] === 'd/m/Y' ? 'selected' : ''; ?>>DD/MM/YYYY</option>
                                                <option value="m/d/Y" <?php echo $generalSettings['date_format'] === 'm/d/Y' ? 'selected' : ''; ?>>MM/DD/YYYY</option>
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="school_address" class="form-label">School Address</label>
                                            <textarea class="form-control" id="school_address" name="school_address" rows="3"><?php echo htmlspecialchars($generalSettings['school_address']); ?></textarea>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="school_email" class="form-label">Email Address</label>
                                            <input type="email" class="form-control" id="school_email" name="school_email" 
                                                   value="<?php echo htmlspecialchars($generalSettings['school_email']); ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="timezone" class="form-label">Timezone</label>
                                            <select class="form-select" id="timezone" name="timezone">
                                                <option value="Africa/Lagos" <?php echo $generalSettings['timezone'] === 'Africa/Lagos' ? 'selected' : ''; ?>>Africa/Lagos</option>
                                                <option value="UTC" <?php echo $generalSettings['timezone'] === 'UTC' ? 'selected' : ''; ?>>UTC</option>
                                                <option value="America/New_York" <?php echo $generalSettings['timezone'] === 'America/New_York' ? 'selected' : ''; ?>>America/New_York</option>
                                            </select>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="time_format" class="form-label">Time Format</label>
                                            <select class="form-select" id="time_format" name="time_format">
                                                <option value="H:i:s" <?php echo $generalSettings['time_format'] === 'H:i:s' ? 'selected' : ''; ?>>24 Hour (HH:MM:SS)</option>
                                                <option value="h:i:s A" <?php echo $generalSettings['time_format'] === 'h:i:s A' ? 'selected' : ''; ?>>12 Hour (HH:MM:SS AM/PM)</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save me-2"></i>Save General Settings
                                    </button>
                                </div>
                            </form>
                        </div>
                        
                        <!-- Security Settings -->
                        <div class="tab-pane fade" id="security" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_security">
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="session_timeout" class="form-label">Session Timeout (seconds)</label>
                                            <input type="number" class="form-control" id="session_timeout" name="session_timeout" 
                                                   value="<?php echo $securitySettings['session_timeout']; ?>" min="300" max="86400">
                                            <div class="form-text">How long before inactive sessions expire (300-86400 seconds)</div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="max_login_attempts" class="form-label">Max Login Attempts</label>
                                            <input type="number" class="form-control" id="max_login_attempts" name="max_login_attempts" 
                                                   value="<?php echo $securitySettings['max_login_attempts']; ?>" min="3" max="10">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="password_min_length" class="form-label">Minimum Password Length</label>
                                            <input type="number" class="form-control" id="password_min_length" name="password_min_length" 
                                                   value="<?php echo $securitySettings['password_min_length']; ?>" min="6" max="20">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="enable_two_factor" name="enable_two_factor" 
                                                       <?php echo $securitySettings['enable_two_factor'] ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="enable_two_factor">
                                                    Enable Two-Factor Authentication
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="lockout_duration" class="form-label">Account Lockout Duration (seconds)</label>
                                            <input type="number" class="form-control" id="lockout_duration" name="lockout_duration" 
                                                   value="<?php echo $securitySettings['lockout_duration']; ?>" min="300" max="3600">
                                            <div class="form-text">How long accounts are locked after max attempts</div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="force_password_change" class="form-label">Force Password Change (days)</label>
                                            <input type="number" class="form-control" id="force_password_change" name="force_password_change" 
                                                   value="<?php echo $securitySettings['force_password_change']; ?>" min="30" max="365">
                                            <div class="form-text">Force users to change passwords after this many days</div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="require_password_complexity" name="require_password_complexity" 
                                                       <?php echo $securitySettings['require_password_complexity'] ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="require_password_complexity">
                                                    Require Password Complexity
                                                </label>
                                                <div class="form-text">Require uppercase, lowercase, numbers, and special characters</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-end">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-shield-alt me-2"></i>Save Security Settings
                                    </button>
                                </div>
                            </form>
                        </div>
                        
                        <!-- Email Settings -->
                        <div class="tab-pane fade" id="email" role="tabpanel">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_email">
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="smtp_host" class="form-label">SMTP Host</label>
                                            <input type="text" class="form-control" id="smtp_host" name="smtp_host" 
                                                   value="<?php echo htmlspecialchars($emailSettings['smtp_host']); ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="smtp_username" class="form-label">SMTP Username</label>
                                            <input type="text" class="form-control" id="smtp_username" name="smtp_username" 
                                                   value="<?php echo htmlspecialchars($emailSettings['smtp_username']); ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="email_from_name" class="form-label">From Name</label>
                                            <input type="text" class="form-control" id="email_from_name" name="email_from_name" 
                                                   value="<?php echo htmlspecialchars($emailSettings['email_from_name']); ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="smtp_port" class="form-label">SMTP Port</label>
                                            <input type="number" class="form-control" id="smtp_port" name="smtp_port" 
                                                   value="<?php echo $emailSettings['smtp_port']; ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="smtp_password" class="form-label">SMTP Password</label>
                                            <input type="password" class="form-control" id="smtp_password" name="smtp_password" 
                                                   value="<?php echo htmlspecialchars($emailSettings['smtp_password']); ?>">
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="email_from_address" class="form-label">From Email Address</label>
                                            <input type="email" class="form-control" id="email_from_address" name="email_from_address" 
                                                   value="<?php echo htmlspecialchars($emailSettings['email_from_address']); ?>">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="smtp_encryption" class="form-label">Encryption</label>
                                    <select class="form-select" id="smtp_encryption" name="smtp_encryption">
                                        <option value="tls" <?php echo $emailSettings['smtp_encryption'] === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                        <option value="ssl" <?php echo $emailSettings['smtp_encryption'] === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                        <option value="none" <?php echo $emailSettings['smtp_encryption'] === 'none' ? 'selected' : ''; ?>>None</option>
                                    </select>
                                </div>
                                
                                <div class="d-flex justify-content-between">
                                    <button type="button" class="btn btn-outline-primary" onclick="testEmail()">
                                        <i class="fas fa-paper-plane me-2"></i>Test Email Configuration
                                    </button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-envelope me-2"></i>Save Email Settings
                                    </button>
                                </div>
                            </form>
                        </div>
                        
                        <!-- Backup Settings -->
                        <div class="tab-pane fade" id="backup" role="tabpanel">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="card">
                                        <div class="card-header">
                                            <h5 class="card-title mb-0">
                                                <i class="fas fa-download me-2"></i>Database Backup
                                            </h5>
                                        </div>
                                        <div class="card-body">
                                            <p class="card-text">Create a backup of your database to protect your data.</p>
                                            <button type="button" class="btn btn-success" onclick="createBackup()">
                                                <i class="fas fa-download me-2"></i>Create Backup
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="card">
                                        <div class="card-header">
                                            <h5 class="card-title mb-0">
                                                <i class="fas fa-upload me-2"></i>Restore Database
                                            </h5>
                                        </div>
                                        <div class="card-body">
                                            <p class="card-text">Restore your database from a backup file.</p>
                                            <div class="mb-3">
                                                <input type="file" class="form-control" id="backup_file" accept=".sql">
                                            </div>
                                            <button type="button" class="btn btn-warning" onclick="restoreBackup()">
                                                <i class="fas fa-upload me-2"></i>Restore Backup
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function testEmail() {
    const form = new FormData();
    form.append('action', 'test_email');
    form.append('csrf_token', '<?php echo generateCSRFToken(); ?>');
    
    fetch('', {
        method: 'POST',
        body: form
    })
    .then(response => response.text())
    .then(data => {
        location.reload();
    })
    .catch(error => {
        alert('Error testing email configuration');
    });
}

function createBackup() {
    if (confirm('Are you sure you want to create a database backup?')) {
        window.location.href = 'backup.php?action=create';
    }
}

function restoreBackup() {
    const fileInput = document.getElementById('backup_file');
    if (!fileInput.files[0]) {
        alert('Please select a backup file first.');
        return;
    }
    
    if (confirm('WARNING: This will overwrite your current database. Are you sure?')) {
        const formData = new FormData();
        formData.append('backup_file', fileInput.files[0]);
        formData.append('action', 'restore');
        formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');
        
        fetch('backup.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Database restored successfully!');
                location.reload();
            } else {
                alert('Error restoring database: ' + data.error);
            }
        })
        .catch(error => {
            alert('Error restoring database');
        });
    }
}
</script>

<?php include '../includes/footer.php'; ?>