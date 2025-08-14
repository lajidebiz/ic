<?php
/**
 * Admin Dashboard
 * EKSU International College Portal
 */

session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/middleware.php';

// Require login and admin permission
requireLogin();
requirePermission('user_management');

// Apply rate limiting for dashboard access
rateLimitMiddleware('dashboard_access', 100, 300); // 100 requests per 5 minutes

$currentUser = getCurrentUser();
$pageTitle = 'Admin Dashboard';

// Get dashboard statistics
$stats = [];

// Total users
$result = $db->selectOne("SELECT COUNT(*) as count FROM users WHERE is_active = 1");
$stats['total_users'] = $result['count'];

// Total students
$result = $db->selectOne("SELECT COUNT(*) as count FROM students s JOIN users u ON s.user_id = u.user_id WHERE u.is_active = 1");
$stats['total_students'] = $result['count'];

// Recent logins (last 24 hours)
$result = $db->selectOne("SELECT COUNT(*) as count FROM login_history WHERE login_time >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND login_status = 'success'");
$stats['recent_logins'] = $result['count'];

// Active sessions
$result = $db->selectOne("SELECT COUNT(DISTINCT user_id) as count FROM login_history WHERE logout_time IS NULL AND login_time >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
$stats['active_sessions'] = $result['count'];

// Get recent activities
$recentActivities = $db->select(
    "SELECT al.*, u.surname, u.other_name 
     FROM audit_logs al 
     LEFT JOIN users u ON al.user_id = u.user_id 
     ORDER BY al.created_at DESC 
     LIMIT 10"
);

// Get recent user registrations
$recentUsers = $db->select(
    "SELECT u.*, r.role_name 
     FROM users u 
     LEFT JOIN roles r ON u.role_id = r.role_id 
     ORDER BY u.created_at DESC 
     LIMIT 5"
);

include '../includes/header.php';
?>

<div class="dashboard-container">
    <!-- Page Header -->
    <div class="page-header">
        <div class="row align-items-center">
            <div class="col">
                <h1 class="page-title">
                    <i class="fas fa-tachometer-alt me-3"></i>
                    Admin Dashboard
                </h1>
                <p class="page-subtitle">Welcome back, <?php echo htmlspecialchars(isset($currentUser['surname']) ? $currentUser['surname'] : 'User'); ?>!</p>
            </div>
            <div class="col-auto">
                <div class="page-actions">
                    <a href="users.php" class="btn btn-primary">
                        <i class="fas fa-users me-2"></i>Manage Users
                    </a>
                    <a href="profiles.php" class="btn btn-outline-primary">
                        <i class="fas fa-user-cog me-2"></i>Manage Profiles
                    </a>
                    <a href="roles.php" class="btn btn-outline-secondary">
                        <i class="fas fa-shield-alt me-2"></i>Manage Roles
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card stat-card-primary">
                <div class="stat-card-body">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-content">
                        <h3 class="stat-number"><?php echo number_format($stats['total_users']); ?></h3>
                        <p class="stat-label">Total Users</p>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card stat-card-success">
                <div class="stat-card-body">
                    <div class="stat-icon">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <div class="stat-content">
                        <h3 class="stat-number"><?php echo number_format($stats['total_students']); ?></h3>
                        <p class="stat-label">Total Students</p>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card stat-card-info">
                <div class="stat-card-body">
                    <div class="stat-icon">
                        <i class="fas fa-sign-in-alt"></i>
                    </div>
                    <div class="stat-content">
                        <h3 class="stat-number"><?php echo number_format($stats['recent_logins']); ?></h3>
                        <p class="stat-label">Recent Logins (24h)</p>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card stat-card-warning">
                <div class="stat-card-body">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-content">
                        <h3 class="stat-number"><?php echo number_format($stats['active_sessions']); ?></h3>
                        <p class="stat-label">Active Sessions</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Recent Activities -->
        <div class="col-lg-8 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-history me-2"></i>
                        Recent Activities
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($recentActivities)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-history fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No recent activities found</p>
                        </div>
                    <?php else: ?>
                        <div class="activity-timeline">
                            <?php foreach ($recentActivities as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-icon">
                                        <?php
                                        $iconClass = 'fas fa-circle';
                                        switch ($activity['action']) {
                                            case 'login':
                                                $iconClass = 'fas fa-sign-in-alt text-success';
                                                break;
                                            case 'logout':
                                                $iconClass = 'fas fa-sign-out-alt text-info';
                                                break;
                                            case 'user_registration':
                                                $iconClass = 'fas fa-user-plus text-primary';
                                                break;
                                            case 'profile_update':
                                                $iconClass = 'fas fa-user-edit text-warning';
                                                break;
                                            default:
                                                $iconClass = 'fas fa-circle text-secondary';
                                        }
                                        ?>
                                        <i class="<?php echo $iconClass; ?>"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-header">
                                            <strong>
                                                <?php echo (isset($activity['surname']) ? $activity['surname'] : '') ? htmlspecialchars((isset($activity['surname']) ? $activity['surname'] : '') . ' ' . (isset($activity['other_name']) ? $activity['other_name'] : '')) : 'System'; ?>
                                            </strong>
                                            <span class="activity-action"><?php echo ucwords(str_replace('_', ' ', $activity['action'])); ?></span>
                                        </div>
                                        <div class="activity-time">
                                            <?php echo timeAgo($activity['created_at']); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Recent Users -->
        <div class="col-lg-4 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-user-plus me-2"></i>
                        Recent Users
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($recentUsers)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-users fa-3x text-muted mb-3"></i>
                            <p class="text-muted">No users found</p>
                        </div>
                    <?php else: ?>
                        <div class="user-list">
                            <?php foreach ($recentUsers as $user): ?>
                                <div class="user-item">
                                    <div class="user-avatar">
                                        <?php if ($user['profile_picture']): ?>
                                            <img src="../uploads/profiles/<?php echo htmlspecialchars($user['profile_picture']); ?>" alt="Profile">
                                        <?php else: ?>
                                            <div class="avatar-placeholder">
                                                <?php echo strtoupper(substr(isset($user['surname']) ? $user['surname'] : '', 0, 1) . substr(isset($user['other_name']) ? $user['other_name'] : '', 0, 1)); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="user-info">
                                        <div class="user-name">
                                            <?php echo htmlspecialchars((isset($user['surname']) ? $user['surname'] : '') . ' ' . (isset($user['other_name']) ? $user['other_name'] : '')); ?>
                                        </div>
                                        <div class="user-role">
                                            <?php echo htmlspecialchars($user['role_name']); ?>
                                        </div>
                                        <div class="user-date">
                                            <?php echo formatDate($user['created_at']); ?>
                                        </div>
                                    </div>
                                    <div class="user-actions">
                                        <a href="users.php?edit=<?php echo $user['user_id']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="text-center mt-3">
                            <a href="users.php" class="btn btn-outline-primary btn-sm">
                                View All Users
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-bolt me-2"></i>
                        Quick Actions
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-lg-3 col-md-6 mb-3">
                            <a href="users.php" class="quick-action-card">
                                <div class="quick-action-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="quick-action-content">
                                    <h6>Manage Users</h6>
                                    <p>Add, edit, or remove users</p>
                                </div>
                            </a>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-3">
                            <a href="roles.php" class="quick-action-card">
                                <div class="quick-action-icon">
                                    <i class="fas fa-user-shield"></i>
                                </div>
                                <div class="quick-action-content">
                                    <h6>Roles & Permissions</h6>
                                    <p>Configure access control</p>
                                </div>
                            </a>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-3">
                            <a href="settings.php" class="quick-action-card">
                                <div class="quick-action-icon">
                                    <i class="fas fa-cogs"></i>
                                </div>
                                <div class="quick-action-content">
                                    <h6>System Settings</h6>
                                    <p>Configure portal settings</p>
                                </div>
                            </a>
                        </div>
                        <div class="col-lg-3 col-md-6 mb-3">
                            <a href="audit-logs.php" class="quick-action-card">
                                <div class="quick-action-icon">
                                    <i class="fas fa-clipboard-list"></i>
                                </div>
                                <div class="quick-action-content">
                                    <h6>Audit Logs</h6>
                                    <p>View system activity logs</p>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>



<?php include '../includes/footer.php'; ?>