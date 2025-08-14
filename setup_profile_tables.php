<?php
/**
 * Setup script to create profile tables
 */

require_once 'config/database.php';

try {
    // Read the SQL file
    $sqlFile = 'config/profile_tables.sql';
    $sql = file_get_contents($sqlFile);
    
    if ($sql === false) {
        throw new Exception('Could not read SQL file: ' . $sqlFile);
    }
    
    // Split SQL statements by semicolon and execute each one
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    echo "<h2>Setting up Profile Tables...</h2>\n";
    echo "<pre>\n";
    
    $successCount = 0;
    $errorCount = 0;
    
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0 || strpos($statement, 'DELIMITER') === 0) {
            continue; // Skip empty statements and comments
        }
        
        try {
            $pdo->exec($statement);
            echo "✓ Executed: " . substr($statement, 0, 50) . "...\n";
            $successCount++;
        } catch (PDOException $e) {
            // Check if it's a "table already exists" or "column already exists" error
            if (strpos($e->getMessage(), 'already exists') !== false || 
                strpos($e->getMessage(), 'Duplicate column') !== false ||
                strpos($e->getMessage(), 'Duplicate key') !== false) {
                echo "⚠ Skipped (already exists): " . substr($statement, 0, 50) . "...\n";
            } else {
                echo "✗ Error: " . $e->getMessage() . "\n";
                echo "   Statement: " . substr($statement, 0, 100) . "...\n";
                $errorCount++;
            }
        }
    }
    
    echo "\n=== Summary ===\n";
    echo "Successful operations: $successCount\n";
    echo "Errors: $errorCount\n";
    
    if ($errorCount === 0) {
        echo "\n🎉 Profile tables setup completed successfully!\n";
        
        // Verify tables were created
        echo "\n=== Verifying Tables ===\n";
        $tables = ['teachers', 'parents'];
        
        foreach ($tables as $table) {
            try {
                $stmt = $pdo->query("DESCRIBE $table");
                $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
                echo "✓ Table '$table' exists with " . count($columns) . " columns\n";
            } catch (PDOException $e) {
                echo "✗ Table '$table' verification failed: " . $e->getMessage() . "\n";
            }
        }
        
        // Check if profile_completion_percentage column was added
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_completion_percentage'");
            if ($stmt->rowCount() > 0) {
                echo "✓ Column 'profile_completion_percentage' added to users table\n";
            } else {
                echo "⚠ Column 'profile_completion_percentage' not found in users table\n";
            }
        } catch (PDOException $e) {
            echo "✗ Error checking profile_completion_percentage column: " . $e->getMessage() . "\n";
        }
        
    } else {
        echo "\n⚠ Setup completed with some errors. Please review the errors above.\n";
    }
    
    echo "</pre>\n";
    
} catch (Exception $e) {
    echo "<h2>Setup Failed</h2>\n";
    echo "<pre>Error: " . $e->getMessage() . "</pre>\n";
}

echo "<br><a href='admin/profiles.php'>Go to Profiles</a> | <a href='admin/dashboard.php'>Go to Dashboard</a>";
?>