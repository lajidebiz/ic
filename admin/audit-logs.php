<?php
define('INCLUDED_FROM_PAGE', true);
require_once '../config/database.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';
require_once '../includes/middleware.php';

// Check if user is logged in and has permission
requireLogin();
requirePermission('audit_logs');

// Apply rate limiting for audit logs access
rateLimitMiddleware('audit_access', 50, 300); // 50 requests per 5 minutes

$currentUser = getCurrentUser();
$pageTitle = 'Audit Logs';
$db = new Database();

// Pagination settings
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 25;
$offset = ($page - 1) * $limit;

// Filter settings
$filters = [
    'user_id' => $_GET['user_id'] ?? '',
    'action' => $_GET['action'] ?? '',
    'resource_type' => $_GET['resource_type'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to' => $_GET['date_to'] ?? '',
    'ip_address' => $_GET['ip_address'] ?? ''
];

// Build WHERE clause
$whereConditions = [];
$params = [];

if (!empty($filters['user_id'])) {
    $whereConditions[] = "al.user_id = ?";
    $params[] = $filters['user_id'];
}

if (!empty($filters['action'])) {
    $whereConditions[] = "al.action LIKE ?";
    $params[] = '%' . $filters['action'] . '%';
}

if (!empty($filters['resource_type'])) {
    $whereConditions[] = "al.resource_type = ?";
    $params[] = $filters['resource_type'];
}

if (!empty($filters['date_from'])) {
    $whereConditions[] = "DATE(al.created_at) >= ?";
    $params[] = $filters['date_from'];
}

if (!empty($filters['date_to'])) {
    $whereConditions[] = "DATE(al.created_at) <= ?";
    $params[] = $filters['date_to'];
}

if (!empty($filters['ip_address'])) {
    $whereConditions[] = "al.ip_address LIKE ?";
    $params[] = '%' . $filters['ip_address'] . '%';
}

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Get total count
$countQuery = "SELECT COUNT(*) as total FROM audit_logs al $whereClause";
$totalResult = $db->query($countQuery, $params);
$totalRecords = $totalResult[0]['total'] ?? 0;
$totalPages = ceil($totalRecords / $limit);

// Get audit logs with user information
$query = "
    SELECT 
        al.*,
        CONCAT(u.surname, ' ', u.other_name) as user_name,
        u.username,
        u.email,
        r.name as role_name
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    LEFT JOIN roles r ON u.role_id = r.id
    $whereClause
    ORDER BY al.created_at DESC
    LIMIT ? OFFSET ?
";

$params[] = $limit;
$params[] = $offset;
$auditLogs = $db->query($query, $params);

// Get unique values for filters
$users = $db->query("SELECT id, CONCAT(surname, ' ', other_name) as name, username FROM users WHERE is_active = 1 ORDER BY surname");
$actions = $db->query("SELECT DISTINCT action FROM audit_logs ORDER BY action");
$resourceTypes = $db->query("SELECT DISTINCT resource_type FROM audit_logs WHERE resource_type IS NOT NULL ORDER BY resource_type");

include '../includes/header.php';
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 mb-0">Audit Logs</h1>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item active">Audit Logs</li>
                    </ol>
                </nav>
            </div>
        </div>
    </div>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title">Total Logs</h6>
                            <h3 class="mb-0"><?php echo number_format($totalRecords); ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-clipboard-list fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title">Today's Logs</h6>
                            <?php
                            $todayLogs = $db->query("SELECT COUNT(*) as count FROM audit_logs WHERE DATE(created_at) = CURDATE()");
                            $todayCount = $todayLogs[0]['count'] ?? 0;
                            ?>
                            <h3 class="mb-0"><?php echo number_format($todayCount); ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-calendar-day fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card bg-warning text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title">Failed Logins</h6>
                            <?php
                            $failedLogins = $db->query("SELECT COUNT(*) as count FROM audit_logs WHERE action = 'login_failed' AND DATE(created_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)");
                            $failedCount = $failedLogins[0]['count'] ?? 0;
                            ?>
                            <h3 class="mb-0"><?php echo number_format($failedCount); ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-exclamation-triangle fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title">Active Users</h6>
                            <?php
                            $activeUsers = $db->query("SELECT COUNT(DISTINCT user_id) as count FROM audit_logs WHERE DATE(created_at) = CURDATE()");
                            $activeCount = $activeUsers[0]['count'] ?? 0;
                            ?>
                            <h3 class="mb-0"><?php echo number_format($activeCount); ?></h3>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-users fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="fas fa-filter me-2"></i>Filters
                <button class="btn btn-sm btn-outline-secondary ms-2" type="button" data-bs-toggle="collapse" data-bs-target="#filtersCollapse">
                    <i class="fas fa-chevron-down"></i>
                </button>
            </h5>
        </div>
        <div class="collapse" id="filtersCollapse">
            <div class="card-body">
                <form method="GET" action="">
                    <div class="row">
                        <div class="col-md-2">
                            <label for="user_id" class="form-label">User</label>
                            <select class="form-select" id="user_id" name="user_id">
                                <option value="">All Users</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?php echo $user['id']; ?>" <?php echo $filters['user_id'] == $user['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($user['name'] . ' (' . $user['username'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label for="action" class="form-label">Action</label>
                            <select class="form-select" id="action" name="action">
                                <option value="">All Actions</option>
                                <?php foreach ($actions as $action): ?>
                                    <option value="<?php echo htmlspecialchars($action['action']); ?>" <?php echo $filters['action'] == $action['action'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($action['action']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label for="resource_type" class="form-label">Resource Type</label>
                            <select class="form-select" id="resource_type" name="resource_type">
                                <option value="">All Types</option>
                                <?php foreach ($resourceTypes as $type): ?>
                                    <option value="<?php echo htmlspecialchars($type['resource_type']); ?>" <?php echo $filters['resource_type'] == $type['resource_type'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($type['resource_type']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label for="date_from" class="form-label">From Date</label>
                            <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
                        </div>
                        
                        <div class="col-md-2">
                            <label for="date_to" class="form-label">To Date</label>
                            <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
                        </div>
                        
                        <div class="col-md-2">
                            <label for="ip_address" class="form-label">IP Address</label>
                            <input type="text" class="form-control" id="ip_address" name="ip_address" value="<?php echo htmlspecialchars($filters['ip_address']); ?>" placeholder="IP Address">
                        </div>
                    </div>
                    
                    <div class="row mt-3">
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search me-2"></i>Apply Filters
                            </button>
                            <a href="audit-logs.php" class="btn btn-outline-secondary">
                                <i class="fas fa-times me-2"></i>Clear Filters
                            </a>
                            <button type="button" class="btn btn-success" onclick="exportLogs()">
                                <i class="fas fa-download me-2"></i>Export CSV
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Audit Logs Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="card-title mb-0">
                <i class="fas fa-list me-2"></i>Audit Logs
                <span class="badge bg-secondary ms-2"><?php echo number_format($totalRecords); ?> total</span>
            </h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date/Time</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>Resource</th>
                            <th>IP Address</th>
                            <th>Details</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($auditLogs)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4">
                                    <i class="fas fa-search fa-2x text-muted mb-2"></i>
                                    <p class="text-muted mb-0">No audit logs found matching your criteria.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold"><?php echo date('M j, Y', strtotime($log['created_at'])); ?></div>
                                        <small class="text-muted"><?php echo date('H:i:s', strtotime($log['created_at'])); ?></small>
                                    </td>
                                    <td>
                                        <?php if ($log['user_name']): ?>
                                            <div class="fw-bold"><?php echo htmlspecialchars($log['user_name']); ?></div>
                                            <small class="text-muted"><?php echo htmlspecialchars($log['username']); ?></small>
                                            <?php if ($log['role_name']): ?>
                                                <br><span class="badge bg-info"><?php echo htmlspecialchars($log['role_name']); ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">System</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $actionClass = 'secondary';
                                        $actionIcon = 'fas fa-info-circle';
                                        
                                        switch (true) {
                                            case strpos($log['action'], 'login') !== false:
                                                $actionClass = strpos($log['action'], 'failed') !== false ? 'danger' : 'success';
                                                $actionIcon = 'fas fa-sign-in-alt';
                                                break;
                                            case strpos($log['action'], 'logout') !== false:
                                                $actionClass = 'warning';
                                                $actionIcon = 'fas fa-sign-out-alt';
                                                break;
                                            case strpos($log['action'], 'create') !== false:
                                                $actionClass = 'success';
                                                $actionIcon = 'fas fa-plus';
                                                break;
                                            case strpos($log['action'], 'update') !== false:
                                                $actionClass = 'primary';
                                                $actionIcon = 'fas fa-edit';
                                                break;
                                            case strpos($log['action'], 'delete') !== false:
                                                $actionClass = 'danger';
                                                $actionIcon = 'fas fa-trash';
                                                break;
                                        }
                                        ?>
                                        <span class="badge bg-<?php echo $actionClass; ?>">
                                            <i class="<?php echo $actionIcon; ?> me-1"></i>
                                            <?php echo htmlspecialchars($log['action']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($log['resource_type']): ?>
                                            <div class="fw-bold"><?php echo htmlspecialchars($log['resource_type']); ?></div>
                                            <?php if ($log['resource_id']): ?>
                                                <small class="text-muted">ID: <?php echo htmlspecialchars($log['resource_id']); ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <code><?php echo htmlspecialchars($log['ip_address']); ?></code>
                                    </td>
                                    <td>
                                        <?php if ($log['details']): ?>
                                            <button class="btn btn-sm btn-outline-info" onclick="showDetails('<?php echo htmlspecialchars(addslashes($log['details'])); ?>')">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($log['success']): ?>
                                            <span class="badge bg-success">Success</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Failed</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="card-footer">
                <nav aria-label="Audit logs pagination">
                    <ul class="pagination justify-content-center mb-0">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        
                        for ($i = $startPage; $i <= $endPage; $i++):
                        ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
                
                <div class="text-center mt-2">
                    <small class="text-muted">
                        Showing <?php echo number_format($offset + 1); ?> to <?php echo number_format(min($offset + $limit, $totalRecords)); ?> 
                        of <?php echo number_format($totalRecords); ?> entries
                    </small>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Log Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <pre id="logDetails" class="bg-light p-3 rounded"></pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function showDetails(details) {
    document.getElementById('logDetails').textContent = details;
    new bootstrap.Modal(document.getElementById('detailsModal')).show();
}

function exportLogs() {
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'csv');
    window.location.href = 'export-audit-logs.php?' + params.toString();
}

// Auto-refresh every 30 seconds if on first page with no filters
if (<?php echo $page === 1 && empty(array_filter($filters)) ? 'true' : 'false'; ?>) {
    setTimeout(() => {
        location.reload();
    }, 30000);
}
</script>

<?php include '../includes/footer.php'; ?>