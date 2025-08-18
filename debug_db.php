<?php
/**
 * Debug Database Connection and Users Table
 */

require_once 'config/database.php';

try {
    echo "<h2>Database Connection Test</h2>";
    echo "<p>Database Host: " . DB_HOST . ":" . DB_PORT . "</p>";
    echo "<p>Database Name: " . DB_NAME . "</p>";
    echo "<p>Database User: " . DB_USER . "</p>";
    
    // Test connection
    $testQuery = "SELECT 1 as test";
    $result = $db->selectOne($testQuery);
    if ($result) {
        echo "<p style='color: green;'>✓ Database connection successful</p>";
    } else {
        echo "<p style='color: red;'>✗ Database connection failed</p>";
    }
    
    // Check if users table exists
    echo "<h3>Users Table Check</h3>";
    $tableCheck = $db->selectOne("SHOW TABLES LIKE 'users'");
    if ($tableCheck) {
        echo "<p style='color: green;'>✓ Users table exists</p>";
        
        // Get table structure
        echo "<h4>Table Structure:</h4>";
        $structure = $db->select("DESCRIBE users");
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
        foreach ($structure as $column) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($column['Field']) . "</td>";
            echo "<td>" . htmlspecialchars($column['Type']) . "</td>";
            echo "<td>" . htmlspecialchars($column['Null']) . "</td>";
            echo "<td>" . htmlspecialchars($column['Key']) . "</td>";
            echo "<td>" . htmlspecialchars($column['Default']) . "</td>";
            echo "<td>" . htmlspecialchars($column['Extra']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        // Count users
        $countResult = $db->selectOne("SELECT COUNT(*) as total FROM users");
        $userCount = $countResult ? $countResult['total'] : 0;
        echo "<p><strong>Total users in database: " . $userCount . "</strong></p>";
        
        // Show sample users
        if ($userCount > 0) {
            echo "<h4>Sample Users:</h4>";
            $users = $db->select("SELECT user_id, username, email, surname, other_name, role_id, is_active, created_at FROM users LIMIT 10");
            echo "<table border='1' style='border-collapse: collapse;'>";
            echo "<tr><th>ID</th><th>Username</th><th>Email</th><th>Name</th><th>Role ID</th><th>Active</th><th>Created</th></tr>";
            foreach ($users as $user) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($user['user_id']) . "</td>";
                echo "<td>" . htmlspecialchars($user['username']) . "</td>";
                echo "<td>" . htmlspecialchars($user['email']) . "</td>";
                echo "<td>" . htmlspecialchars($user['surname'] . ' ' . $user['other_name']) . "</td>";
                echo "<td>" . htmlspecialchars($user['role_id']) . "</td>";
                echo "<td>" . htmlspecialchars($user['is_active']) . "</td>";
                echo "<td>" . htmlspecialchars($user['created_at']) . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        } else {
            echo "<p style='color: orange;'>⚠ No users found in database</p>";
        }
        
    } else {
        echo "<p style='color: red;'>✗ Users table does not exist</p>";
        
        // Show available tables
        echo "<h4>Available Tables:</h4>";
        $tables = $db->select("SHOW TABLES");
        if ($tables) {
            echo "<ul>";
            foreach ($tables as $table) {
                $tableName = array_values($table)[0];
                echo "<li>" . htmlspecialchars($tableName) . "</li>";
            }
            echo "</ul>";
        } else {
            echo "<p>No tables found in database</p>";
        }
    }
    
    // Check roles table
    echo "<h3>Roles Table Check</h3>";
    $rolesCheck = $db->selectOne("SHOW TABLES LIKE 'roles'");
    if ($rolesCheck) {
        echo "<p style='color: green;'>✓ Roles table exists</p>";
        $rolesCount = $db->selectOne("SELECT COUNT(*) as total FROM roles");
        echo "<p>Total roles: " . ($rolesCount ? $rolesCount['total'] : 0) . "</p>";
        
        $roles = $db->select("SELECT * FROM roles LIMIT 10");
        if ($roles) {
            echo "<table border='1' style='border-collapse: collapse;'>";
            echo "<tr><th>Role ID</th><th>Role Name</th><th>Description</th></tr>";
            foreach ($roles as $role) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($role['role_id']) . "</td>";
                echo "<td>" . htmlspecialchars($role['role_name']) . "</td>";
                echo "<td>" . htmlspecialchars($role['description'] ?? '') . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
    } else {
        echo "<p style='color: red;'>✗ Roles table does not exist</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Stack trace:</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}
?>