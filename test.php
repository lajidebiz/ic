<?php
// Simple test page to verify the system is working
define('INCLUDED_FROM_PAGE', true);
require_once 'config/database.php';
require_once 'includes/functions.php';

// Test database connection
try {
    $db = new Database();
    $dbStatus = 'Connected successfully';
    $dbClass = 'success';
    
    // Test if tables exist
    $tables = ['users', 'roles', 'permissions', 'role_permissions'];
    $tableStatus = [];
    
    foreach ($tables as $table) {
        try {
            $result = $db->selectOne("SELECT COUNT(*) as count FROM {$table}");
            $tableStatus[$table] = [
                'status' => 'OK',
                'count' => $result['count'],
                'class' => 'success'
            ];
        } catch (Exception $e) {
            $tableStatus[$table] = [
                'status' => 'Error: ' . $e->getMessage(),
                'count' => 0,
                'class' => 'danger'
            ];
        }
    }
    
} catch (Exception $e) {
    $dbStatus = 'Connection failed: ' . $e->getMessage();
    $dbClass = 'danger';
    $tableStatus = [];
}

// Check if required directories exist
$directories = [
    'config' => 'config/',
    'includes' => 'includes/',
    'assets/css' => 'assets/css/',
    'assets/js' => 'assets/js/',
    'admin' => 'admin/',
    'auth' => 'auth/',
    'uploads' => 'uploads/'
];

$dirStatus = [];
foreach ($directories as $name => $path) {
    $dirStatus[$name] = [
        'exists' => is_dir($path),
        'writable' => is_dir($path) && is_writable($path)
    ];
}

// Check if required files exist
$files = [
    'Database Config' => 'config/database.php',
    'Auth Functions' => 'includes/auth.php',
    'General Functions' => 'includes/functions.php',
    'Header Include' => 'includes/header.php',
    'Footer Include' => 'includes/footer.php',
    'Login Page' => 'auth/login.php',
    'Dashboard' => 'admin/dashboard.php',
    'Users Management' => 'admin/users.php'
];

$fileStatus = [];
foreach ($files as $name => $path) {
    $fileStatus[$name] = file_exists($path);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EKSU International College Portal - System Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --wine-primary: #722F37;
            --wine-secondary: #8B4A52;
            --gold-accent: #D4AF37;
        }
        
        body {
            background: linear-gradient(135deg, var(--wine-primary), var(--wine-secondary));
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .test-container {
            padding: 40px 0;
        }
        
        .test-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .test-header {
            background: linear-gradient(135deg, var(--wine-primary), var(--wine-secondary));
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .test-body {
            padding: 30px;
        }
        
        .status-icon {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 12px;
        }
        
        .status-ok {
            background-color: #28a745;
        }
        
        .status-error {
            background-color: #dc3545;
        }
        
        .status-warning {
            background-color: #ffc107;
            color: #000;
        }
        
        .section-title {
            color: var(--wine-primary);
            border-bottom: 2px solid var(--gold-accent);
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        
        .action-buttons {
            background: var(--wine-primary);
            padding: 20px;
            border-radius: 0 0 15px 15px;
        }
        
        .btn-wine {
            background: var(--gold-accent);
            color: var(--wine-primary);
            border: none;
            font-weight: 600;
        }
        
        .btn-wine:hover {
            background: #b8941f;
            color: var(--wine-primary);
        }
    </style>
</head>
<body>
    <div class="container test-container">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="test-card">
                    <div class="test-header">
                        <h1><i class="fas fa-graduation-cap me-3"></i>EKSU International College</h1>
                        <h3>Portal System Test</h3>
                        <p class="mb-0">Verifying system components and database connectivity</p>
                    </div>
                    
                    <div class="test-body">
                        <!-- Database Status -->
                        <div class="mb-4">
                            <h4 class="section-title"><i class="fas fa-database me-2"></i>Database Connection</h4>
                            <div class="alert alert-<?php echo $dbClass; ?> d-flex align-items-center">
                                <div class="status-icon status-<?php echo $dbClass === 'success' ? 'ok' : 'error'; ?> me-3">
                                    <i class="fas fa-<?php echo $dbClass === 'success' ? 'check' : 'times'; ?>"></i>
                                </div>
                                <div>
                                    <strong>Status:</strong> <?php echo $dbStatus; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Tables Status -->
                        <?php if (!empty($tableStatus)): ?>
                        <div class="mb-4">
                            <h4 class="section-title"><i class="fas fa-table me-2"></i>Database Tables</h4>
                            <div class="row">
                                <?php foreach ($tableStatus as $table => $status): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex align-items-center">
                                        <div class="status-icon status-<?php echo $status['class'] === 'success' ? 'ok' : 'error'; ?> me-3">
                                            <i class="fas fa-<?php echo $status['class'] === 'success' ? 'check' : 'times'; ?>"></i>
                                        </div>
                                        <div>
                                            <strong><?php echo ucfirst($table); ?></strong><br>
                                            <small class="text-muted">
                                                <?php echo $status['status']; ?>
                                                <?php if ($status['class'] === 'success'): ?>
                                                    (<?php echo $status['count']; ?> records)
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Directory Status -->
                        <div class="mb-4">
                            <h4 class="section-title"><i class="fas fa-folder me-2"></i>Directory Structure</h4>
                            <div class="row">
                                <?php foreach ($dirStatus as $name => $status): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex align-items-center">
                                        <div class="status-icon status-<?php echo $status['exists'] ? 'ok' : 'error'; ?> me-3">
                                            <i class="fas fa-<?php echo $status['exists'] ? 'check' : 'times'; ?>"></i>
                                        </div>
                                        <div>
                                            <strong><?php echo $name; ?></strong><br>
                                            <small class="text-muted">
                                                <?php if ($status['exists']): ?>
                                                    Exists <?php echo $status['writable'] ? '(Writable)' : '(Read-only)'; ?>
                                                <?php else: ?>
                                                    Missing
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- File Status -->
                        <div class="mb-4">
                            <h4 class="section-title"><i class="fas fa-file-code me-2"></i>Core Files</h4>
                            <div class="row">
                                <?php foreach ($fileStatus as $name => $exists): ?>
                                <div class="col-md-6 mb-2">
                                    <div class="d-flex align-items-center">
                                        <div class="status-icon status-<?php echo $exists ? 'ok' : 'error'; ?> me-3">
                                            <i class="fas fa-<?php echo $exists ? 'check' : 'times'; ?>"></i>
                                        </div>
                                        <div>
                                            <strong><?php echo $name; ?></strong><br>
                                            <small class="text-muted"><?php echo $exists ? 'Available' : 'Missing'; ?></small>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- System Information -->
                        <div class="mb-4">
                            <h4 class="section-title"><i class="fas fa-info-circle me-2"></i>System Information</h4>
                            <div class="row">
                                <div class="col-md-6">
                                    <strong>PHP Version:</strong> <?php echo PHP_VERSION; ?><br>
                                    <strong>Server:</strong> <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?><br>
                                    <strong>Document Root:</strong> <?php echo $_SERVER['DOCUMENT_ROOT']; ?>
                                </div>
                                <div class="col-md-6">
                                    <strong>Current Time:</strong> <?php echo date('Y-m-d H:i:s'); ?><br>
                                    <strong>Timezone:</strong> <?php echo date_default_timezone_get(); ?><br>
                                    <strong>Memory Limit:</strong> <?php echo ini_get('memory_limit'); ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Quick Setup Guide -->
                        <div class="alert alert-info">
                            <h5><i class="fas fa-lightbulb me-2"></i>Quick Setup Guide</h5>
                            <ol class="mb-0">
                                <li>Import the database schema from <code>config/schema.sql</code></li>
                                <li>Update database credentials in <code>config/database.php</code></li>
                                <li>Create the uploads directory: <code>mkdir uploads uploads/profiles</code></li>
                                <li>Set proper permissions: <code>chmod 755 uploads</code></li>
                                <li>Access the login page: <a href="/ic/auth/login.php" class="alert-link">/ic/auth/login.php</a></li>
                            </ol>
                        </div>
                    </div>
                    
                    <div class="action-buttons text-center">
                        <a href="/ic/auth/login.php" class="btn btn-wine btn-lg me-3">
                            <i class="fas fa-sign-in-alt me-2"></i>Go to Login
                        </a>
                        <a href="admin/dashboard.php" class="btn btn-outline-light btn-lg">
                            <i class="fas fa-tachometer-alt me-2"></i>Admin Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>