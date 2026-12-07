<?php
// Turn off error reporting for warnings, we only want the output
error_reporting(0);

// Include your existing connection file
require 'conn.php';

// Check if $conn exists (assuming your conn.php uses $conn or $mysqli)
// If your conn.php uses a different variable name, change it below.
if (!isset($conn) && isset($mysqli)) {
    $conn = $mysqli;
}

echo "<h1>Tables in Aiven Database</h1>";

// Run the SHOW TABLES query
$result = $conn->query("SHOW TABLES");

if (!$result) {
    die("Error fetching tables: " . $conn->error);
}

echo "<ul>";
while ($row = $result->fetch_array()) {
    // The table name will be the first element in the array
    echo "<li><strong>" . htmlspecialchars($row[0]) . "</strong></li>";
}
echo "</ul>";

echo "<p>Copy the exact spelling of these tables and put them in your <code>migrate.php</code> <code>\$tables</code> array.</p>";
?>
