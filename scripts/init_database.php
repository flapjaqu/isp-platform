<?php
/**
 * Database Initialization Script
 * 
 * This script initializes the database and creates all necessary tables
 * based on the schema defined in database/schema.sql
 */

require_once __DIR__ . '/../config/database.php';

// Read the schema file
$schemaFile = __DIR__ . '/../database/schema.sql';
if (!file_exists($schemaFile)) {
    die("Error: Database schema file not found at $schemaFile\n");
}

$sql = file_get_contents($schemaFile);

// Remove comments and split into individual statements
$sql = preg_replace("/--.*?\n/", "", $sql);
$queries = array_filter(
    array_map('trim', 
        preg_split("/;/", $sql, -1, PREG_SPLIT_NO_EMPTY)
    )
);

try {
    $db = Database::getInstance()->getConnection();
    
    // Start transaction
    $db->beginTransaction();
    
    // Execute each query
    foreach ($queries as $query) {
        if (!empty($query)) {
            $db->exec($query);
        }
    }
    
    // Commit transaction
    $db->commit();
    
    echo "Database initialized successfully!\n";
    
} catch (PDOException $e) {
    // Roll back the transaction if something failed
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    
    die("Error initializing database: " . $e->getMessage() . "\n");
}
