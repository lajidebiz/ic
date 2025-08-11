<?php
/**
 * 403 Forbidden Error Page
 * EKSU International College Portal
 */

if (!defined('INCLUDED_FROM_PAGE')) {
    session_start();
    require_once '../includes/auth.php';
}

$pageTitle = '403 - Access Forbidden';
$currentUser = getCurrentUser();

if (!defined('INCLUDED_FROM_PAGE')) {
    include '../includes/header.php';
}
?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="text-center">
                <!-- Error Icon -->
                <div class="mb-4">
                    <i class="fas fa-shield-alt text-danger" style="font-size: 6rem;"></i>
                </div>
                
                <!-- Error Message -->
                <h1 class="display-4 text-danger mb-3">403</h1>
                <h2 class="h4 mb-3">Access Forbidden</h2>
                <p class="lead text-muted mb-4">
                    You don't have permission to access this resource. 
                    <?php if ($currentUser): ?>
                        Your current role is <strong><?= htmlspecialchars($currentUser['role_name']) ?></strong>.
                    <?php else: ?>
                        Please log in with appropriate credentials.
                    <?php endif; ?>
                </p>
                
                <!-- Action Buttons -->
                <div class="d-flex justify-content-center gap-3 flex-wrap">
                    <?php if ($currentUser): ?>
                        <a href="/ic/admin/dashboard.php" class="btn btn-primary">
                            <i class="fas fa-home"></i> Go to Dashboard
                        </a>
                        <button onclick="history.back()" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Go Back
                        </button>
                    <?php else: ?>
                        <a href="/ic/auth/login.php" class="btn btn-primary">
                            <i class="fas fa-sign-in-alt"></i> Login
                        </a>
                    <?php endif; ?>
                </div>
                
                <!-- Additional Information -->
                <div class="mt-5">
                    <div class="card border-light">
                        <div class="card-body">
                            <h5 class="card-title">
                                <i class="fas fa-info-circle text-info"></i> Need Access?
                            </h5>
                            <p class="card-text text-muted">
                                If you believe you should have access to this resource, please contact your system administrator.
                            </p>
                            <?php if ($currentUser && $currentUser['role_name'] !== 'Super Admin'): ?>
                                <div class="alert alert-info">
                                    <strong>Your Current Permissions:</strong>
                                    <ul class="mb-0 mt-2">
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
                                            <li>No specific permissions assigned</li>
                                        <?php else: ?>
                                            <?php foreach ($userPermissions as $permission): ?>
                                                <li>
                                                    <strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $permission['permission_name']))) ?></strong>
                                                    <?php if ($permission['permission_description']): ?>
                                                        - <?= htmlspecialchars($permission['permission_description']) ?>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.container-fluid {
    min-height: 70vh;
    display: flex;
    align-items: center;
}

.gap-3 {
    gap: 1rem !important;
}

@media (max-width: 576px) {
    .display-4 {
        font-size: 3rem;
    }
    
    .fas.fa-shield-alt {
        font-size: 4rem !important;
    }
}
</style>

<?php
if (!defined('INCLUDED_FROM_PAGE')) {
    include '../includes/footer.php';
}
?>