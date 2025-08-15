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

// Create database connection
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    // Log error and show user-friendly message
    error_log("Database connection failed: " . $e->getMessage());
    die("Database connection failed. Please contact system administrator.");
}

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