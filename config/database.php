<?php
/**
 * Database Configuration
 * EKSU International College Portal
 */

// Database configuration
define('DB_HOST', 'localhost');
define('DB_PORT', '3308');
define('DB_NAME', 'eksu_portal');
define('DB_USER', 'root');
define('DB_PASS', '01jendor');
define('DB_CHARSET', 'utf8mb4');

// Performance and stability options
define('DB_POOL_SIZE', 5);
define('DB_TIMEOUT', 30);
define('DB_RETRY_ATTEMPTS', 3);

// Create database connection with improved robustness and fallbacks
$pdo = null;
$portsToTry = array_values(array_unique([DB_PORT, '3306']));

$baseOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_PERSISTENT => true,  // Enable persistent connections
    PDO::ATTR_TIMEOUT => DB_TIMEOUT,
    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
    PDO::MYSQL_ATTR_COMPRESS => true,  // Enable compression
    PDO::ATTR_STRINGIFY_FETCHES => false,
    PDO::MYSQL_ATTR_LOCAL_INFILE => false,  // Security enhancement
];

$optionVariants = [];
// 1) Full options with INIT_COMMAND
$opt1 = $baseOptions;
$opt1[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))";
$optionVariants[] = $opt1;
// 2) Without INIT_COMMAND (fallback if init command not allowed)
$opt2 = $baseOptions;
unset($opt2[PDO::MYSQL_ATTR_INIT_COMMAND]);
$optionVariants[] = $opt2;
// 3) Without PERSISTENT (if persistent not supported in environment)
$opt3 = $opt2;
$opt3[PDO::ATTR_PERSISTENT] = false;
$optionVariants[] = $opt3;

$lastError = null;
foreach ($portsToTry as $port) {
    foreach ($optionVariants as $opts) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . $port . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
            // Connected successfully; break out of both loops
            $lastError = null;
            break 2;
        } catch (PDOException $e) {
            $lastError = $e->getMessage();
            error_log("DB connect attempt failed on port {$port}: " . $lastError);
            // Continue trying other option variants and ports
        }
    }
}

if (!$pdo) {
    // Log error and show user-friendly message
    if ($lastError) {
        error_log("Database connection failed: " . $lastError);
    }
    die("Database connection failed. Please contact system administrator.");
}

// Optimize MySQL session settings for performance (best-effort; ignore if unsupported)
try { $pdo->exec("SET SESSION query_cache_type = ON"); } catch (PDOException $e) { error_log("Ignored DB session setting error (query_cache_type): " . $e->getMessage()); }
try { $pdo->exec("SET SESSION query_cache_size = 64M"); } catch (PDOException $e) { error_log("Ignored DB session setting error (query_cache_size): " . $e->getMessage()); }
try { $pdo->exec("SET SESSION innodb_buffer_pool_size = 128M"); } catch (PDOException $e) { error_log("Ignored DB session setting error (innodb_buffer_pool_size): " . $e->getMessage()); }

/**
 * Database utility class for CRUD operations
 */
class Database {
    private $pdo;
    
    public function __construct() {
        global $pdo;
        $this->pdo = $pdo;
    }
    
    /**
     * Execute a SELECT query
     */
    public function select($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Select query failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Execute a SELECT query and return single row
     */
    public function selectOne($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Select one query failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Execute an INSERT query
     */
    public function insert($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute($params);
            return $result ? $this->pdo->lastInsertId() : false;
        } catch (PDOException $e) {
            error_log("Insert query failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Execute an UPDATE query
     */
    public function update($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Update query failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Execute a DELETE query
     */
    public function delete($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Delete query failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Begin transaction
     */
    public function beginTransaction() {
        return $this->pdo->beginTransaction();
    }
    
    /**
     * Check if a transaction is active
     */
    public function inTransaction() {
        return $this->pdo->inTransaction();
    }
    
    /**
     * Commit transaction
     */
    public function commit() {
        if ($this->pdo->inTransaction()) {
            return $this->pdo->commit();
        }
        return false;
    }
    
    /**
     * Rollback transaction
     */
    public function rollback() {
        if ($this->pdo->inTransaction()) {
            return $this->pdo->rollback();
        }
        return false;
    }
}

// Initialize database instance
$db = new Database();
?>