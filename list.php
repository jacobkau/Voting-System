<?php
// Turn off strict error reporting to prevent a blank page
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>Aiven Database Inspector</h1>";

// 1. Get the URL from Render Environment Variables
$databaseUrl = getenv('AIVEN_DATABASE_URL');

if (!$databaseUrl) {
    die("<p style='color:red;'>Error: AIVEN_DATABASE_URL environment variable is not set.</p>");
}

// 2. Parse the URL (e.g., mysql://user:pass@host:port/dbname)
$url = parse_url($databaseUrl);

if (!$url || !isset($url['host'])) {
    die("<p style='color:red;'>Error: Could not parse the Database URL. Check if it's a valid mysql:// URI.</p>");
}

$host = $url['host'];
$port = $url['port'] ?? 3306;
$user = $url['user'] ?? '';
$pass = $url['pass'] ?? '';
// Remove the leading slash from the path to get the database name
$dbname = ltrim($url['path'] ?? '', '/');

echo "<p><strong>Connecting to Host:</strong> $host</p>";
echo "<p><strong>Attempting to connect to Database:</strong> <span style='color:blue;'>$dbname</span></p>";

// 3. Connect to MySQL using the CA certificate
$mysqli = new mysqli();
// The ca.pem file must be in the same directory as this script
$mysqli->ssl_set(NULL, NULL, __DIR__ . '/ca.pem', NULL, NULL); 
$mysqli->real_connect($host, $user, $pass, $dbname, $port);

if ($mysqli->connect_error) {
    die("<p style='color:red;'>Connection failed: " . $mysqli->connect_error . "</p>");
}
echo "<p style='color:green;'>Connected successfully!</p>";

// 4. Show Tables
echo "<h2>Tables in database '$dbname':</h2>";
$result = $mysqli->query("SHOW TABLES");

if (!$result) {
    echo "<p style='color:red;'>Error fetching tables: " . $mysqli->error . "</p>";
} else {
    if ($result->num_rows > 0) {
        echo "<ul>";
        while ($row = $result->fetch_array()) {
            echo "<li><strong>" . htmlspecialchars($row[0]) . "</strong></li>";
        }
        echo "</ul>";
        echo "<p>Use these exact names in your <code>migrate.php</code> script.</p>";
    } else {
        echo "<p style='color:orange;'>No tables found in this database.</p>";
    }
}

$mysqli->close();
?>
