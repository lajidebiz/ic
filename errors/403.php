<?php
/**
 * 403 Forbidden Error Page
 * EKSU International College Portal
 */

if (!isset($_SESSION)) {
    session_start();
}

// Check if this page is being included from another page
// Note: INCLUDED_FROM_PAGE may already be defined by auth.php
if (!defined('INCLUDED_FROM_PAGE')) {
    define('INCLUDED_FROM_PAGE', true);
}

// Include required files
if (!isset($db)) {
    require_once '../config/database.php';
    require_once '../includes/auth.php';
    require_once '../includes/functions.php';
}

// Use global $db or initialize if needed
if (!isset($db) || $db === null) {
    global $db;
    if (!$db) {
        $db = new Database();
    }
}

$pageTitle = '403 - Access Forbidden';
$currentUser = getCurrentUser();

// Get system settings for theme
$schoolName = getSystemSetting('school_name', 'EKSU International College');
$themeColor = getSystemSetting('theme_color', '#722F37');

// Always include header for consistent styling
if (!defined('INCLUDED_FROM_PAGE')) {
    include '../includes/header.php';
} else {
    // When included from another page, we need the CSS variables
    echo '<!DOCTYPE html>';
    echo '<html lang="en">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . htmlspecialchars($pageTitle) . '</title>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">';
    echo '<link href="../assets/css/dashboard.css" rel="stylesheet">';
    echo '<style>:root { --theme-primary: ' . $themeColor . '; }</style>';
    echo '</head>';
    echo '<body>';
}
?>

<div class="dashboard-container">
    <!-- Page Header -->
    <div class="page-header error-page-header">
        <div class="row justify-content-center">
            <div class="col-lg-8 col-xl-6">
                <div class="text-center">
                    <!-- Error Icon -->
                    <div class="error-icon-container mb-4">
                        <div class="error-icon-bg">
                            <i class="fas fa-shield-alt error-icon"></i>
                        </div>
                    </div>
                    
                    <!-- Error Message -->
                    <h1 class="error-code">403</h1>
                    <h2 class="error-title">Access Forbidden</h2>
                    <p class="error-description">
                        You don't have permission to access this resource. 
                        <?php if ($currentUser): ?>
                            Your current role is <span class="role-badge"><?= htmlspecialchars($currentUser['role_name']) ?></span>.
                        <?php else: ?>
                            Please log in with appropriate credentials.
                        <?php endif; ?>
                    </p>
                    
                    <!-- Action Buttons -->
                    <div class="error-actions">
                        <?php if ($currentUser): ?>
                            <a href="/ic/admin/dashboard.php" class="btn btn-primary btn-lg me-3">
                                <i class="fas fa-home me-2"></i>Go to Dashboard
                            </a>
                            <button onclick="history.back()" class="btn btn-outline-secondary btn-lg">
                                <i class="fas fa-arrow-left me-2"></i>Go Back
                            </button>
                        <?php else: ?>
                            <a href="/ic/auth/login.php" class="btn btn-primary btn-lg">
                                <i class="fas fa-sign-in-alt me-2"></i>Login
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Additional Information -->
    <div class="row justify-content-center mt-5">
        <div class="col-lg-8 col-xl-6">
            <div class="error-info-card">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-info-circle me-2"></i>Need Access?
                    </h5>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3">
                        If you believe you should have access to this resource, please contact your system administrator.
                    </p>
                    
                    <?php if ($currentUser && $currentUser['role_name'] !== 'Super Admin'): ?>
                        <div class="permissions-section">
                            <h6 class="permissions-title">
                                <i class="fas fa-key me-2"></i>Your Current Permissions
                            </h6>
                            <div class="permissions-list">
                                <?php
                                // Get user's permissions
                                $userPermissions = $db->select(
                                    "SELECT p.permission_name, p.permission_description 
                                     FROM permissions p
                                     JOIN role_permissions rp ON p.permission_id = rp.permission_id
                                     WHERE rp.role_id = ?
                                     ORDER BY p.module_name, p.permission_name",
                                    [$currentUser['role_id']]
                                );
                                
                                if (empty($userPermissions)): ?>
                                    <div class="no-permissions">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        No specific permissions assigned
                                    </div>
                                <?php else: ?>
                                    <ul class="permission-items">
                                        <?php foreach ($userPermissions as $permission): ?>
                                            <li class="permission-item">
                                                <span class="permission-name">
                                                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $permission['permission_name']))) ?>
                                                </span>
                                                <?php if ($permission['permission_description']): ?>
                                                    <span class="permission-desc">
                                                        <?= htmlspecialchars($permission['permission_description']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
:root {
    --wine-primary: <?php echo $themeColor; ?>;
    --wine-secondary: #8B4A52;
    --wine-dark: #5A2E33;
    --wine-light: #A66B73;
    --wine-lighter: #D4B5B9;
    --wine-lightest: #F8F5F6;
    --gray-600: #6B7280;
    --navbar-height: 70px;
    --footer-height: 60px;
}

/* Error Page Styling - Wine Theme */
.dashboard-container {
    min-height: calc(100vh - var(--navbar-height) - var(--footer-height));
    padding: 2rem 1rem;
    background: linear-gradient(135deg, var(--wine-lightest) 0%, #f0e6e8 100%);
}

.error-page-header {
    background: linear-gradient(135deg, var(--wine-lightest), var(--wine-lighter));
    border-radius: 15px;
    padding: 3rem 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 8px 25px rgba(114, 47, 55, 0.1);
    text-align: center;
}

.error-icon-container {
    position: relative;
    display: inline-block;
}

.error-icon-bg {
    width: 120px;
    height: 120px;
    background: linear-gradient(135deg, var(--wine-primary), var(--wine-secondary));
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
    box-shadow: 0 10px 30px rgba(114, 47, 55, 0.3);
    position: relative;
}

.error-icon-bg::before {
    content: '';
    position: absolute;
    top: -5px;
    left: -5px;
    right: -5px;
    bottom: -5px;
    background: linear-gradient(135deg, var(--wine-light), var(--wine-lighter));
    border-radius: 50%;
    z-index: -1;
    opacity: 0.5;
}

.error-icon {
    font-size: 3.5rem;
    color: white;
    text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
}

.error-code {
    font-size: 5rem;
    font-weight: 700;
    color: var(--wine-primary);
    margin: 1.5rem 0 0.5rem;
    text-shadow: 2px 2px 4px rgba(114, 47, 55, 0.1);
}

.error-title {
    font-size: 2.5rem;
    font-weight: 600;
    color: var(--wine-dark);
    margin-bottom: 1rem;
}

.error-description {
    font-size: 1.2rem;
    color: var(--gray-600);
    margin-bottom: 2rem;
    line-height: 1.6;
    max-width: 600px;
    margin-left: auto;
    margin-right: auto;
}

.role-badge {
    background: var(--wine-primary);
    color: white;
    padding: 0.3rem 0.8rem;
    border-radius: 20px;
    font-weight: 600;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.error-actions {
    margin-top: 2rem;
    display: flex;
    gap: 1rem;
    justify-content: center;
    flex-wrap: wrap;
}

.error-actions .btn {
    border-radius: 25px;
    padding: 0.8rem 2rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: all 0.3s ease;
}

.error-actions .btn-primary {
    background: linear-gradient(135deg, var(--wine-primary), var(--wine-secondary));
    border: none;
    box-shadow: 0 4px 15px rgba(114, 47, 55, 0.3);
}

.error-actions .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(114, 47, 55, 0.4);
    background: linear-gradient(135deg, var(--wine-secondary), var(--wine-dark));
}

.error-actions .btn-outline-secondary {
    border: 2px solid var(--wine-primary);
    color: var(--wine-primary);
}

.error-actions .btn-outline-secondary:hover {
    background: var(--wine-primary);
    border-color: var(--wine-primary);
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(114, 47, 55, 0.3);
}

.error-info-card {
    background: white;
    border-radius: 15px;
    box-shadow: 0 8px 25px rgba(114, 47, 55, 0.1);
    border: none;
    overflow: hidden;
    border-left: 4px solid var(--wine-primary);
}

.error-info-card .card-header {
    background: linear-gradient(135deg, var(--wine-primary), var(--wine-secondary));
    color: white;
    border: none;
    padding: 1.5rem 2rem;
}

.error-info-card .card-header h5 {
    font-weight: 600;
    font-size: 1.3rem;
}

.error-info-card .card-body {
    padding: 2rem;
}

.permissions-section {
    background: var(--wine-lightest);
    border-radius: 10px;
    padding: 1.5rem;
    border-left: 4px solid var(--wine-primary);
}

.permissions-title {
    color: var(--wine-dark);
    font-weight: 600;
    margin-bottom: 1rem;
    font-size: 1.1rem;
}

.permission-items {
    list-style: none;
    padding: 0;
    margin: 0;
}

.permission-item {
    background: white;
    border-radius: 8px;
    padding: 1rem;
    margin-bottom: 0.8rem;
    border-left: 3px solid var(--wine-light);
    box-shadow: 0 2px 8px rgba(114, 47, 55, 0.05);
    transition: all 0.3s ease;
}

.permission-item:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 12px rgba(114, 47, 55, 0.1);
}

.permission-name {
    font-weight: 600;
    color: var(--wine-dark);
    display: block;
    margin-bottom: 0.3rem;
}

.permission-desc {
    color: var(--gray-600);
    font-size: 0.9rem;
    line-height: 1.4;
}

.no-permissions {
    background: #fff3cd;
    color: #856404;
    padding: 1rem;
    border-radius: 8px;
    border: 1px solid #ffeaa7;
    text-align: center;
    font-weight: 500;
}

/* Responsive Design */
@media (max-width: 768px) {
    .error-page-header {
        padding: 2rem 1rem;
    }
    
    .error-code {
        font-size: 3.5rem;
    }
    
    .error-title {
        font-size: 2rem;
    }
    
    .error-description {
        font-size: 1.1rem;
    }
    
    .error-actions {
        flex-direction: column;
        align-items: center;
    }
    
    .error-actions .btn {
        width: 200px;
        margin-bottom: 1rem;
    }
    
    .error-info-card .card-body {
        padding: 1.5rem;
    }
}

@media (max-width: 576px) {
    .dashboard-container {
        padding: 1rem 0.5rem;
    }
    
    .error-icon-bg {
        width: 100px;
        height: 100px;
    }
    
    .error-icon {
        font-size: 3rem;
    }
    
    .error-code {
        font-size: 3rem;
    }
    
    .error-info-card {
        margin: 0 1rem;
    }
}

@media (max-width: 320px) {
    .error-code {
        font-size: 2rem;
    }
    
    .error-title {
        font-size: 1.1rem;
    }
    
    .error-icon {
        font-size: 2rem;
    }
    
    .error-icon-bg {
        width: 80px;
        height: 80px;
    }
}

@media (min-width: 1200px) {
    .error-code {
        font-size: 4rem !important;
    }
}
</style>

<?php
if (!defined('INCLUDED_FROM_PAGE')) {
    include '../includes/footer.php';
} else {
    // Close the HTML structure when included
    echo '</body>';
    echo '</html>';
}
?>