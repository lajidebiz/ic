<?php
if (!defined('INCLUDED_FROM_PAGE')) {
    define('INCLUDED_FROM_PAGE', true);
}

// Get current user if not already set
if (!isset($currentUser)) {
    $currentUser = getCurrentUser();
}

// Get system settings
$schoolName = getSystemSetting('school_name', 'EKSU International College');
$themeColor = getSystemSetting('theme_color', '#722F37');
$logoUrl = getSystemSetting('logo_url', 'assets/images/logo.png');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - ' : ''; ?><?php echo htmlspecialchars($schoolName); ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom CSS -->
    <link href="../assets/css/dashboard.css" rel="stylesheet">
    
    <style>
        :root {
            --theme-primary: <?php echo $themeColor; ?>;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top">
        <div class="container-fluid">
            <!-- Brand -->
            <a class="navbar-brand" href="../index.php">
                <?php if (!empty($logoUrl) && file_exists('../' . $logoUrl)): ?>
                    <img src="../<?php echo $logoUrl; ?>" alt="School Logo" class="navbar-logo">
                <?php else: ?>
                    <div class="logo-placeholder">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                <?php endif; ?>
                <span class="brand-text">EKSU International College, Ado-Ekiti</span>
            </a>
            
            <!-- Mobile toggle -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <!-- Navigation items -->
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <?php if (hasPermission('user_management')): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-users me-1"></i> Users
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="users.php"><i class="fas fa-list me-2"></i>All Users</a></li>
                            <li><a class="dropdown-item" href="users.php?action=add"><i class="fas fa-user-plus me-2"></i>Add User</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="roles.php"><i class="fas fa-user-shield me-2"></i>Roles & Permissions</a></li>
                        </ul>
                    </li>
                    <?php endif; ?>
                    
                    <?php if (hasPermission('academic_management')): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-graduation-cap me-1"></i> Academic
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="students.php"><i class="fas fa-user-graduate me-2"></i>Students</a></li>
                            <li><a class="dropdown-item" href="teachers.php"><i class="fas fa-chalkboard-teacher me-2"></i>Teachers</a></li>
                            <li><a class="dropdown-item" href="classes.php"><i class="fas fa-school me-2"></i>Classes</a></li>
                            <li><a class="dropdown-item" href="subjects.php"><i class="fas fa-book me-2"></i>Subjects</a></li>
                        </ul>
                    </li>
                    <?php endif; ?>
                    
                    <?php if (hasPermission('finance_management')): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-money-bill-wave me-1"></i> Finance
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="fees.php"><i class="fas fa-receipt me-2"></i>Fee Management</a></li>
                            <li><a class="dropdown-item" href="payments.php"><i class="fas fa-credit-card me-2"></i>Payments</a></li>
                            <li><a class="dropdown-item" href="invoices.php"><i class="fas fa-file-invoice me-2"></i>Invoices</a></li>
                        </ul>
                    </li>
                    <?php endif; ?>
                    
                    <?php if (hasPermission('report_generation')): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-chart-bar me-1"></i> Reports
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="reports.php"><i class="fas fa-chart-line me-2"></i>Analytics</a></li>
                            <li><a class="dropdown-item" href="audit-logs.php"><i class="fas fa-clipboard-list me-2"></i>Audit Logs</a></li>
                        </ul>
                    </li>
                    <?php endif; ?>
                </ul>
                
                <!-- Right side navigation -->
                <ul class="navbar-nav">
                    <!-- Messages -->
                    <li class="nav-item dropdown">
                        <a class="nav-link" href="#" role="button" data-bs-toggle="dropdown" title="Messages">
                            <i class="fas fa-envelope"></i>
                            <span class="badge bg-primary notification-badge">2</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end notification-dropdown">
                            <li class="dropdown-header">Messages</li>
                            <li><a class="dropdown-item" href="#">
                                <div class="notification-item">
                                    <i class="fas fa-user text-primary"></i>
                                    <div class="notification-content">
                                        <div class="notification-title">New message from John Doe</div>
                                        <div class="notification-time">5 minutes ago</div>
                                    </div>
                                </div>
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center" href="messages.php">View all messages</a></li>
                        </ul>
                    </li>
                    
                    <!-- Notifications -->
                    <li class="nav-item dropdown">
                        <a class="nav-link" href="#" role="button" data-bs-toggle="dropdown" title="Notifications">
                            <i class="fas fa-bell"></i>
                            <span class="badge bg-danger notification-badge">3</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end notification-dropdown">
                            <li class="dropdown-header">Notifications</li>
                            <li><a class="dropdown-item" href="#">
                                <div class="notification-item">
                                    <i class="fas fa-user-plus text-primary"></i>
                                    <div class="notification-content">
                                        <div class="notification-title">New user registered</div>
                                        <div class="notification-time">2 minutes ago</div>
                                    </div>
                                </div>
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center" href="notifications.php">View all notifications</a></li>
                        </ul>
                    </li>
                    
                    <!-- User menu -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <?php if (!empty($currentUser['profile_picture']) && file_exists('../uploads/profiles/' . $currentUser['profile_picture'])): ?>
                                <img src="../uploads/profiles/<?php echo htmlspecialchars($currentUser['profile_picture']); ?>" 
                                     alt="Profile" class="user-avatar">
                            <?php else: ?>
                                <div class="user-avatar-placeholder">
                                    <?php 
                                    // Get first letter of surname and first name with null coalescing
                                    $surname_initial = !empty($currentUser['surname'] ?? '') ? strtoupper(substr($currentUser['surname'], 0, 1)) : '';
                                    $firstname_initial = !empty($currentUser['first_name'] ?? '') ? strtoupper(substr($currentUser['first_name'], 0, 1)) : '';
                                    
                                    // If surname exists, show surname + first name initials, otherwise just first name
                                    if ($surname_initial) {
                                        echo $surname_initial . $firstname_initial;
                                    } else {
                                        echo $firstname_initial ?: 'U'; // Default to 'U' for User if no name available
                                    }
                                    ?>
                                </div>
                            <?php endif; ?>
                            <span class="user-name"><?php echo htmlspecialchars($currentUser['first_name'] ?? 'User'); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li class="dropdown-header">
                                <?php echo htmlspecialchars(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? '')); ?>
                                <br><small class="text-muted"><?php echo htmlspecialchars($currentUser['role_name'] ?? 'User'); ?></small>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="profile.php">
                                <i class="fas fa-user me-2"></i>My Profile
                            </a></li>
                            <li><a class="dropdown-item" href="settings.php">
                                <i class="fas fa-cog me-2"></i>Settings
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="../auth/logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    
    <!-- Main content wrapper -->
    <div class="main-wrapper">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-content">
                <div class="sidebar-header">
                    <h6 class="sidebar-title">Navigation</h6>
                </div>
                
                <nav class="sidebar-nav">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                                <i class="fas fa-tachometer-alt"></i>
                                <span>Dashboard</span>
                            </a>
                        </li>
                        
                        <?php if (hasPermission('user_management')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'users.php' ? 'active' : ''; ?>" href="users.php">
                                <i class="fas fa-users"></i>
                                <span>Users</span>
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (hasPermission('role_management')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'roles.php' ? 'active' : ''; ?>" href="roles.php">
                                <i class="fas fa-user-shield"></i>
                                <span>Roles & Permissions</span>
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (hasPermission('academic_management')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="#academicSubmenu" data-bs-toggle="collapse">
                                <i class="fas fa-graduation-cap"></i>
                                <span>Academic</span>
                                <i class="fas fa-chevron-down ms-auto"></i>
                            </a>
                            <div class="collapse" id="academicSubmenu">
                                <ul class="nav flex-column ms-3">
                                    <li class="nav-item">
                                        <a class="nav-link" href="students.php">
                                            <i class="fas fa-user-graduate"></i>
                                            <span>Students</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a class="nav-link" href="teachers.php">
                                            <i class="fas fa-chalkboard-teacher"></i>
                                            <span>Teachers</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (hasPermission('system_settings')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'settings.php' ? 'active' : ''; ?>" href="settings.php">
                                <i class="fas fa-cogs"></i>
                                <span>Settings</span>
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (hasPermission('audit_logs')): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo basename($_SERVER['PHP_SELF']) == 'audit-logs.php' ? 'active' : ''; ?>" href="audit-logs.php">
                                <i class="fas fa-clipboard-list"></i>
                                <span>Audit Logs</span>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>
        </aside>
        
        <!-- Main content -->
        <main class="main-content">
            <div class="content-wrapper">