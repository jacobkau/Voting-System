<?php
require 'vendor/autoload.php';

use MongoDB\BSON\Binary;

// 1. Connect to Aiven MySQL
$mysqli = new mysqli();
$mysqli->ssl_set(NULL, NULL, __DIR__ . '/ca.pem', NULL, NULL); 
$mysqli->real_connect(
    getenv('AIVEN_DB_HOST'), 
    getenv('AIVEN_DB_USER'), 
    getenv('AIVEN_DB_PASS'), 
    getenv('AIVEN_DB_NAME'), 
    getenv('AIVEN_DB_PORT')
);

if ($mysqli->connect_error) {
    die("MySQL Connection failed: " . $mysqli->connect_error);
}
echo "Connected to Aiven MySQL successfully.\n";

// 2. Connect to MongoDB Atlas
$client = new MongoDB\Client(getenv('MONGO_URI'));
$db = $client->voting_system_db; 
echo "Connected to MongoDB Atlas successfully.\n";

// 3. Define your ACTUAL tables to migrate
$tables = [
    'admin',
    'contesters',
    'election_posts',
    'election_registration_requests',
    'election_types',
    'elections',
    'event_log',
    'password_reset_attempts',
    'password_reset_tokens',
    'posts',
    'user_elections',
    'users',
    'votes'
];

foreach ($tables as $table) {
    echo "Migrating table: $table...\n";
    
    // Fetch data from MySQL
    $result = $mysqli->query("SELECT * FROM $table");
    if (!$result) {
        echo "Error reading $table: " . $mysqli->error . "\n";
        continue;
    }

    $collection = $db->$table;
    $data = [];
    
    // Convert MySQL rows to PHP arrays (MongoDB documents)
    while ($row = $result->fetch_assoc()) {
        
        // Handle Binary Data (BLOBs) like profile photos
        foreach ($row as $key => $value) {
            if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
                $row[$key] = new Binary($value, Binary::TYPE_GENERIC);
            }
        }

        $data[] = $row;
    }

    if (!empty($data)) {
        $insertResult = $collection->insertMany($data);
        echo "Inserted " . $insertResult->getInsertedCount() . " documents into $table.\n";
    } else {
        echo "No data found in $table.\n";
    }
    
    $result->free();
}

$mysqli->close();
echo "Migration complete!\n";
