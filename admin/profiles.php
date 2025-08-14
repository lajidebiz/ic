<?php
session_start();
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/middleware.php';
require_once '../config/database.php';
require_once '../controllers/ProfileController.php';
require_once '../controllers/StudentProfileController.php';
require_once '../controllers/TeacherProfileController.php';
require_once '../controllers/ParentProfileController.php';

// Initialize database connection
$db = new Database();

// Apply middleware
requireLogin();
csrfMiddleware();

// Check permissions
if (!hasPermission('profile_view_own') && !hasPermission('profile_management')) {
    requirePermission('profile_view_own');
}

// Initialize profile controller
$profileController = new ProfileController($db);

// Handle AJAX requests
if (isAjaxRequest()) {
    $action = $_GET['action'] ?? '';
    $userId = $_GET['user_id'] ?? $_SESSION['user_id'];
    
    // Route to appropriate controller based on user role
    $result = $profileController->routeRequest($action, $userId);
    
    header('Content-Type: application/json');
    echo json_encode($result);
    exit;
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'update';
    $userId = $_POST['user_id'] ?? $_SESSION['user_id'];
    
    // Route to appropriate controller based on user role
    $result = $profileController->routeRequest($action, $userId);
    
    if ($result['success']) {
        $_SESSION['success_message'] = $result['message'];
    } else {
        $_SESSION['error_message'] = $result['message'];
    }
    
    header('Location: profiles.php');
    exit;
}

// Get user ID to view/edit
$targetUserId = (int)($_GET['user_id'] ?? $_SESSION['user_id']);
$isOwnProfile = ($targetUserId === $_SESSION['user_id']);

// Check permissions for viewing other profiles
if (!$isOwnProfile && !hasPermission('profile_view_others') && !hasPermission('profile_management')) {
    requirePermission('profile_view_others');
}

// Get user profile data
$userProfile = getUserProfile($db, $targetUserId);
if (!$userProfile) {
    header('Location: users.php?error=user_not_found');
    exit;
}

// Check if user can edit this profile
$canEdit = $isOwnProfile ? hasPermission('profile_edit_own') : 
           (hasPermission('profile_edit_others') || hasPermission('profile_management'));

// Get all users for admin profile management
$allUsers = [];
if (hasPermission('profile_management')) {
    $allUsers = $db->select("SELECT u.user_id, u.username, u.surname, u.other_name, u.email, r.role_name 
                               FROM users u 
                               JOIN roles r ON u.role_id = r.role_id 
                               WHERE u.is_active = 1 
                               ORDER BY u.surname, u.other_name");
}

function handleProfileAjaxRequest($db) {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    
    switch ($action) {
        case 'get_profile':
            $userId = (int)($_GET['user_id'] ?? 0);
            $isOwnProfile = ($userId === $_SESSION['user_id']);
            
            // Check permissions
            if (!$isOwnProfile && !hasPermission('profile_view_others') && !hasPermission('profile_management')) {
                echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
                return;
            }
            
            $profile = getUserProfile($db, $userId);
            if ($profile) {
                echo json_encode(['success' => true, 'profile' => $profile]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Profile not found']);
            }
            break;
            
        case 'update_profile':
            $userId = (int)($_POST['user_id'] ?? 0);
            $isOwnProfile = ($userId === $_SESSION['user_id']);
            
            // Check permissions
            if (!$isOwnProfile && !hasPermission('profile_edit_others') && !hasPermission('profile_management')) {
                echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
                return;
            }
            
            $result = updateUserProfile($db, $userId, $_POST);
            echo json_encode($result);
            break;
            
        case 'upload_profile_picture':
            $userId = (int)($_POST['user_id'] ?? 0);
            $isOwnProfile = ($userId === $_SESSION['user_id']);
            
            // Check permissions
            if (!$isOwnProfile && !hasPermission('profile_edit_others') && !hasPermission('profile_management')) {
                echo json_encode(['success' => false, 'message' => 'Insufficient permissions']);
                return;
            }
            
            $result = handleProfilePictureUpload($db, $userId);
            echo json_encode($result);
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}

function handleProfilePostRequest($db) {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_profile':
            $userId = (int)($_POST['user_id'] ?? 0);
            $isOwnProfile = ($userId === $_SESSION['user_id']);
            
            // Check permissions
            if (!$isOwnProfile && !hasPermission('profile_edit_others') && !hasPermission('profile_management')) {
                header('Location: profiles.php?error=insufficient_permissions');
                return;
            }
            
            $result = updateUserProfile($db, $userId, $_POST);
            
            if ($result['success']) {
                header('Location: profiles.php?user_id=' . $userId . '&success=profile_updated');
            } else {
                header('Location: profiles.php?user_id=' . $userId . '&error=' . urlencode($result['message']));
            }
            break;
            
        default:
            header('Location: profiles.php?error=invalid_action');
    }
}

function getUserProfile($db, $userId) {
    return $db->selectOne("
        SELECT u.*, r.role_name, s.admission_number, s.class_id, c.class_name
        FROM users u
        LEFT JOIN roles r ON u.role_id = r.role_id
        LEFT JOIN students s ON u.user_id = s.user_id
        LEFT JOIN classes c ON s.class_id = c.class_id
        WHERE u.user_id = ?
    ", [$userId]);
}

function updateUserProfile($db, $userId, $data) {
    try {
        // Validate required fields
        $surname = trim($data['surname'] ?? '');
        $otherName = trim($data['other_name'] ?? '');
        $email = trim($data['email'] ?? '');
        $phone = trim($data['phone'] ?? '');
        
        if (empty($surname) || empty($otherName) || empty($email)) {
            return ['success' => false, 'message' => 'Surname, other name, and email are required'];
        }
        
        // Validate email format
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email format'];
        }
        
        // Check if email is already taken by another user
        $existingUser = $db->selectOne("SELECT user_id FROM users WHERE email = ? AND user_id != ?", [$email, $userId]);
        if ($existingUser) {
            return ['success' => false, 'message' => 'Email address is already in use'];
        }
        
        $db->beginTransaction();
        
        // Update basic user information
        $updateFields = [
            'surname' => $surname,
            'other_name' => $otherName,
            'email' => $email,
            'phone' => $phone,
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => !empty($data['date_of_birth']) ? $data['date_of_birth'] : null,
            'address' => trim($data['address'] ?? ''),
            'city' => trim($data['city'] ?? ''),
            'state' => trim($data['state'] ?? ''),
            'country' => trim($data['country'] ?? 'Nigeria'),
            'alternate_phone' => trim($data['alternate_phone'] ?? ''),
            'emergency_contact_name' => trim($data['emergency_contact_name'] ?? ''),
            'emergency_contact_phone' => trim($data['emergency_contact_phone'] ?? ''),
            'bio' => trim($data['bio'] ?? ''),
            'qualifications' => trim($data['qualifications'] ?? ''),
            'department' => trim($data['department'] ?? ''),
            'position' => trim($data['position'] ?? ''),
            'nationality' => trim($data['nationality'] ?? 'Nigerian'),
            'religion' => trim($data['religion'] ?? ''),
            'blood_group' => trim($data['blood_group'] ?? ''),
            'marital_status' => $data['marital_status'] ?? null,
            'profile_visibility' => $data['profile_visibility'] ?? 'Limited'
        ];
        
        // Calculate profile completion percentage
        $completedFields = 0;
        $totalFields = 0;
        foreach ($updateFields as $key => $value) {
            if ($key !== 'profile_completion_percentage') {
                $totalFields++;
                if (!empty($value)) {
                    $completedFields++;
                }
            }
        }
        $updateFields['profile_completion_percentage'] = round(($completedFields / $totalFields) * 100);
        
        // Build update query
        $setClause = [];
        $values = [];
        foreach ($updateFields as $field => $value) {
            $setClause[] = "$field = ?";
            $values[] = $value;
        }
        $values[] = $userId;
        
        $sql = "UPDATE users SET " . implode(', ', $setClause) . " WHERE user_id = ?";
        $result = $db->update($sql, $values);
        
        if ($result) {
            $db->commit();
            
            // Log the action
            logAuditTrail($_SESSION['user_id'], 'profile_updated', 'users', $userId, null, $updateFields);
            
            return ['success' => true, 'message' => 'Profile updated successfully'];
        } else {
            $db->rollback();
            return ['success' => false, 'message' => 'Failed to update profile'];
        }
        
    } catch (Exception $e) {
        $db->rollback();
        error_log('Profile update error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'An error occurred while updating the profile'];
    }
}

function handleProfilePictureUpload($db, $userId) {
    if (!isset($_FILES['profile_picture']) || $_FILES['profile_picture']['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'No file uploaded or upload error'];
    }
    
    $file = $_FILES['profile_picture'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    // Validate file type
    if (!in_array($file['type'], $allowedTypes)) {
        return ['success' => false, 'message' => 'Invalid file type. Only JPEG, PNG, and GIF are allowed'];
    }
    
    // Validate file size
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => 'File size too large. Maximum 5MB allowed'];
    }
    
    // Create upload directory if it doesn't exist
    $uploadDir = '../assets/images/profiles/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    
    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'profile_' . $userId . '_' . time() . '.' . $extension;
    $filepath = $uploadDir . $filename;
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        // Update database
        $relativePath = 'assets/images/profiles/' . $filename;
        $result = $db->update("UPDATE users SET profile_picture = ? WHERE user_id = ?", [$relativePath, $userId]);
        
        if ($result) {
            logAuditTrail($_SESSION['user_id'], 'profile_picture_updated', 'users', $userId, null, ['profile_picture' => $relativePath]);
            return ['success' => true, 'message' => 'Profile picture updated successfully', 'image_url' => $relativePath];
        } else {
            unlink($filepath); // Remove uploaded file if database update fails
            return ['success' => false, 'message' => 'Failed to update profile picture in database'];
        }
    } else {
        return ['success' => false, 'message' => 'Failed to upload file'];
    }
}

$pageTitle = 'Profile Management';
include '../includes/header.php';
?>

<div class="dashboard-container">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col">
                <h1 class="page-title">
                    <i class="fas fa-user-circle me-3"></i>
                    <?php echo $isOwnProfile ? 'My Profile' : 'Profile Management'; ?>
                </h1>
                <p class="page-subtitle">
                    <?php echo $isOwnProfile ? 'Manage your personal information' : 'Viewing profile: ' . htmlspecialchars($userProfile['surname'] . ' ' . $userProfile['other_name']); ?>
                </p>
            </div>
            <div class="col-auto">
                <div class="page-actions">
                    <?php if (hasPermission('profile_management')): ?>
                    <div class="btn-group">
                        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                            <i class="fas fa-users me-2"></i>Switch Profile
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" style="min-width: 300px;">
                            <li class="px-3 py-2">
                                <input type="text" class="form-control form-control-sm" id="userSearchInput" 
                                       placeholder="Search users..." autocomplete="off">
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <div id="userDropdownList">
                                <?php foreach ($allUsers as $user): ?>
                                <li class="user-item" data-search="<?php echo htmlspecialchars(strtolower($user['surname'] . ' ' . $user['other_name'] . ' ' . $user['username'] . ' ' . $user['role_name'])); ?>">
                                    <a class="dropdown-item <?php echo $user['user_id'] == $targetUserId ? 'active' : ''; ?>" 
                                       href="profiles.php?user_id=<?php echo $user['user_id']; ?>">
                                        <?php echo htmlspecialchars($user['surname'] . ' ' . $user['other_name']); ?>
                                        <small class="text-muted d-block"><?php echo htmlspecialchars($user['username'] . ' • ' . $user['role_name']); ?></small>
                                    </a>
                                </li>
                                <?php endforeach; ?>
                            </div>
                            <li id="noUsersFound" class="px-3 py-2 text-muted" style="display: none;">
                                <small>No users found</small>
                            </li>
                        </ul>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                
                <div class="card-body">
                    <!-- Alert Messages -->
                    <div id="alertContainer"></div>
                    
                    <?php if (isset($_GET['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php 
                        switch ($_GET['success']) {
                            case 'profile_updated':
                                echo 'Profile updated successfully!';
                                break;
                            default:
                                echo 'Operation completed successfully!';
                        }
                        ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (isset($_GET['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?php 
                        switch ($_GET['error']) {
                            case 'insufficient_permissions':
                                echo 'You do not have permission to perform this action.';
                                break;
                            case 'user_not_found':
                                echo 'User not found.';
                                break;
                            case 'invalid_action':
                                echo 'Invalid action specified.';
                                break;
                            default:
                                echo htmlspecialchars(urldecode($_GET['error']));
                        }
                        ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <!-- Profile Picture Section -->
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-body text-center">
                                    <div class="profile-picture-container mb-3">
                                        <img id="profilePicture" 
                                             src="<?php echo !empty($userProfile['profile_picture']) ? '../' . $userProfile['profile_picture'] : '../assets/images/default-avatar.png'; ?>" 
                                             alt="Profile Picture" 
                                             class="rounded-circle" 
                                             style="width: 150px; height: 150px; object-fit: cover;">
                                    </div>
                                    
                                    <?php if ($canEdit): ?>
                                    <form id="profilePictureForm" enctype="multipart/form-data">
                                        <input type="hidden" name="action" value="upload_profile_picture">
                                        <input type="hidden" name="user_id" value="<?php echo $targetUserId; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                        
                                        <div class="mb-3">
                                            <input type="file" class="form-control" id="profilePictureInput" name="profile_picture" accept="image/*">
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <i class="fas fa-upload me-1"></i> Update Picture
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    
                                    <div class="mt-3">
                                        <h6><?php echo htmlspecialchars($userProfile['surname'] . ' ' . $userProfile['other_name']); ?></h6>
                                        <p class="text-muted mb-1"><?php echo htmlspecialchars($userProfile['role_name']); ?></p>
                                        <p class="text-muted small"><?php echo htmlspecialchars($userProfile['email']); ?></p>
                                        
                                        <!-- Profile Completion -->
                                        <div class="mt-3">
                                            <small class="text-muted">Profile Completion</small>
                                            <div class="progress mt-1" style="height: 8px;">
                                                <div class="progress-bar" 
                                                     style="width: <?php echo $userProfile['profile_completion_percentage'] ?? 0; ?>%"
                                                     aria-valuenow="<?php echo $userProfile['profile_completion_percentage'] ?? 0; ?>" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100">
                                                </div>
                                            </div>
                                            <small class="text-muted"><?php echo $userProfile['profile_completion_percentage'] ?? 0; ?>% Complete</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Profile Information Section -->
                        <div class="col-md-8">
                            <form id="profileForm" method="POST">
                                <input type="hidden" name="action" value="update_profile">
                                <input type="hidden" name="user_id" value="<?php echo $targetUserId; ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                
                                <!-- Basic Information -->
                                <div class="card mb-3">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-user me-2"></i>Basic Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="surname" class="form-label">Surname <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control" id="surname" name="surname" 
                                                       value="<?php echo htmlspecialchars($userProfile['surname'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?> required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="other_name" class="form-label">Other Names <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control" id="other_name" name="other_name" 
                                                       value="<?php echo htmlspecialchars($userProfile['other_name'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?> required>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                                <input type="email" class="form-control" id="email" name="email" 
                                                       value="<?php echo htmlspecialchars($userProfile['email'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?> required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="phone" class="form-label">Phone Number</label>
                                                <input type="tel" class="form-control" id="phone" name="phone" 
                                                       value="<?php echo htmlspecialchars($userProfile['phone'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="gender" class="form-label">Gender</label>
                                                <select class="form-select" id="gender" name="gender" <?php echo $canEdit ? '' : 'disabled'; ?>>
                                                    <option value="">Select Gender</option>
                                                    <option value="Male" <?php echo ($userProfile['gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                                                    <option value="Female" <?php echo ($userProfile['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                                                    <option value="Other" <?php echo ($userProfile['gender'] ?? '') === 'Other' ? 'selected' : ''; ?>>Other</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="date_of_birth" class="form-label">Date of Birth</label>
                                                <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" 
                                                       value="<?php echo $userProfile['date_of_birth'] ?? ''; ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Contact Information -->
                                <div class="card mb-3">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-address-book me-2"></i>Contact Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <label for="address" class="form-label">Address</label>
                                            <textarea class="form-control" id="address" name="address" rows="2" 
                                                      <?php echo $canEdit ? '' : 'readonly'; ?>><?php echo htmlspecialchars($userProfile['address'] ?? ''); ?></textarea>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label for="city" class="form-label">City</label>
                                                <input type="text" class="form-control" id="city" name="city" 
                                                       value="<?php echo htmlspecialchars($userProfile['city'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="state" class="form-label">State</label>
                                                <input type="text" class="form-control" id="state" name="state" 
                                                       value="<?php echo htmlspecialchars($userProfile['state'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="country" class="form-label">Country</label>
                                                <input type="text" class="form-control" id="country" name="country" 
                                                       value="<?php echo htmlspecialchars($userProfile['country'] ?? 'Nigeria'); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="alternate_phone" class="form-label">Alternate Phone</label>
                                                <input type="tel" class="form-control" id="alternate_phone" name="alternate_phone" 
                                                       value="<?php echo htmlspecialchars($userProfile['alternate_phone'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="nationality" class="form-label">Nationality</label>
                                                <input type="text" class="form-control" id="nationality" name="nationality" 
                                                       value="<?php echo htmlspecialchars($userProfile['nationality'] ?? 'Nigerian'); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Emergency Contact -->
                                <div class="card mb-3">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-phone-alt me-2"></i>Emergency Contact</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="emergency_contact_name" class="form-label">Contact Name</label>
                                                <input type="text" class="form-control" id="emergency_contact_name" name="emergency_contact_name" 
                                                       value="<?php echo htmlspecialchars($userProfile['emergency_contact_name'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="emergency_contact_phone" class="form-label">Contact Phone</label>
                                                <input type="tel" class="form-control" id="emergency_contact_phone" name="emergency_contact_phone" 
                                                       value="<?php echo htmlspecialchars($userProfile['emergency_contact_phone'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Professional Information -->
                                <div class="card mb-3">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-briefcase me-2"></i>Professional Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="department" class="form-label">Department</label>
                                                <input type="text" class="form-control" id="department" name="department" 
                                                       value="<?php echo htmlspecialchars($userProfile['department'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="position" class="form-label">Position</label>
                                                <input type="text" class="form-control" id="position" name="position" 
                                                       value="<?php echo htmlspecialchars($userProfile['position'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="qualifications" class="form-label">Qualifications</label>
                                            <textarea class="form-control" id="qualifications" name="qualifications" rows="3" 
                                                      <?php echo $canEdit ? '' : 'readonly'; ?>><?php echo htmlspecialchars($userProfile['qualifications'] ?? ''); ?></textarea>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="bio" class="form-label">Bio</label>
                                            <textarea class="form-control" id="bio" name="bio" rows="4" 
                                                      <?php echo $canEdit ? '' : 'readonly'; ?>><?php echo htmlspecialchars($userProfile['bio'] ?? ''); ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Additional Information -->
                                <div class="card mb-3">
                                    <div class="card-header">
                                        <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Additional Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label for="religion" class="form-label">Religion</label>
                                                <input type="text" class="form-control" id="religion" name="religion" 
                                                       value="<?php echo htmlspecialchars($userProfile['religion'] ?? ''); ?>" 
                                                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                                            </div>
                                            <div class="col-md-4 mb-3">
                                                <label for="blood_group" class="form-label">Blood Group</label>
                                                <select class="form-select" id="blood_group" name="blood_group" <?php echo $canEdit ? '' : 'disabled'; ?>>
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
                                            <div class="col-md-4 mb-3">
                                                <label for="marital_status" class="form-label">Marital Status</label>
                                                <select class="form-select" id="marital_status" name="marital_status" <?php echo $canEdit ? '' : 'disabled'; ?>>
                                                    <option value="">Select Status</option>
                                                    <option value="Single" <?php echo ($userProfile['marital_status'] ?? '') === 'Single' ? 'selected' : ''; ?>>Single</option>
                                                    <option value="Married" <?php echo ($userProfile['marital_status'] ?? '') === 'Married' ? 'selected' : ''; ?>>Married</option>
                                                    <option value="Divorced" <?php echo ($userProfile['marital_status'] ?? '') === 'Divorced' ? 'selected' : ''; ?>>Divorced</option>
                                                    <option value="Widowed" <?php echo ($userProfile['marital_status'] ?? '') === 'Widowed' ? 'selected' : ''; ?>>Widowed</option>
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="profile_visibility" class="form-label">Profile Visibility</label>
                                            <select class="form-select" id="profile_visibility" name="profile_visibility" <?php echo $canEdit ? '' : 'disabled'; ?>>
                                                <option value="Limited" <?php echo ($userProfile['profile_visibility'] ?? 'Limited') === 'Limited' ? 'selected' : ''; ?>>Limited (Role-based access)</option>
                                                <option value="Private" <?php echo ($userProfile['profile_visibility'] ?? '') === 'Private' ? 'selected' : ''; ?>>Private (Only me)</option>
                                                <option value="Public" <?php echo ($userProfile['profile_visibility'] ?? '') === 'Public' ? 'selected' : ''; ?>>Public (Everyone)</option>
                                            </select>
                                            <div class="form-text">Control who can view your profile information</div>
                                        </div>
                                    </div>
                                </div>
                                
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
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Include the dynamic profile form -->
<div class="container-fluid mt-4">
    <div class="row">
        <div class="col-12">
            <form id="profileForm" method="POST" enctype="multipart/form-data">
                <?php include '../views/profile_form.php'; ?>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/profile_management.js"></script>

<script>
// User search functionality for Switch Profile dropdown
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('userSearchInput');
    const userItems = document.querySelectorAll('.user-item');
    const noUsersFound = document.getElementById('noUsersFound');
    
    if (searchInput) {
        // Prevent dropdown from closing when clicking on search input
        searchInput.addEventListener('click', function(e) {
            e.stopPropagation();
        });
        
        // Handle search input
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            let visibleCount = 0;
            
            userItems.forEach(function(item) {
                const searchData = item.getAttribute('data-search');
                const isMatch = searchData.includes(searchTerm);
                
                item.style.display = isMatch ? 'block' : 'none';
                if (isMatch) visibleCount++;
            });
            
            // Show/hide "no users found" message
            noUsersFound.style.display = visibleCount === 0 && searchTerm !== '' ? 'block' : 'none';
        });
        
        // Clear search when dropdown is hidden
        const dropdown = document.querySelector('.dropdown-menu');
        if (dropdown) {
            dropdown.addEventListener('hidden.bs.dropdown', function() {
                searchInput.value = '';
                userItems.forEach(function(item) {
                    item.style.display = 'block';
                });
                noUsersFound.style.display = 'none';
            });
        }
        
        // Focus search input when dropdown is shown
        const dropdownToggle = document.querySelector('[data-bs-toggle="dropdown"]');
        if (dropdownToggle) {
            dropdownToggle.addEventListener('shown.bs.dropdown', function() {
                setTimeout(function() {
                    searchInput.focus();
                }, 100);
            });
        }
    }
});
</script>

<?php include '../includes/footer.php'; ?>