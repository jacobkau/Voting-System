<?php
error_reporting(0);
require 'conn.php';

if (!isset($conn) && isset($mysqli)) {
    $conn = $mysqli;
}

echo "<h1>Databases and Tables</h1>";

// Get all databases
$dbs = $conn->query("SHOW DATABASES");

if (!$dbs) {
    die("Error: " . $conn->error);
}

while ($db_row = $dbs->fetch_array()) {
    $db_name = $db_row[0];
    
    // Skip system databases
    if (in_array($db_name, ['information_schema', 'mysql', 'performance_schema', 'sys'])) {
        continue;
    }

    echo "<h2>Database: <strong style='color:blue;'>$db_name</strong></h2>";
    
    // Select this database
    $conn->select_db($db_name);
    
    // Show tables in this database
    $tables = $conn->query("SHOW TABLES");
    
    if ($tables && $tables->num_rows > 0) {
        echo "<ul>";
        while ($table_row = $tables->fetch_array()) {
            echo "<li>" . htmlspecialchars($table_row[0]) . "</li>";
        }
        echo "</ul>";
    } else {
        echo "<p><em>No tables in this database.</em></p>";
    }
}
?>
