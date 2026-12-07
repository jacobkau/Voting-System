<?php
require 'vendor/autoload.php';

use MongoDB\BSON\Binary;

// 1. Connect to Aiven MySQL
$mysqli = new mysqli();
$mysqli->ssl_set(NULL, NULL, __DIR__ . '/ca.pem', NULL, NULL); // Load ca.pem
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
$db = $client->voting_system_db; // Change to your desired DB name
echo "Connected to MongoDB Atlas successfully.\n";

// 3. Define your tables to migrate
$tables = ['users', 'elections', 'candidates', 'votes', 'posts', 'applications', 'admins'];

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
        
        // --- NEW CODE: Handle Binary Data (BLOBs) ---
        foreach ($row as $key => $value) {
            // If the value is a string and contains invalid UTF-8 (like an image)
            if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
                // Convert it to a MongoDB Binary object
                $row[$key] = new Binary($value, Binary::TYPE_GENERIC);
            }
        }
        // --------------------------------------------

        $data[] = $row;
    }

    if (!empty($data)) {
        // Insert into MongoDB
        $insertResult = $collection->insertMany($data);
        echo "Inserted " . $insertResult->getInsertedCount() . " documents into $table.\n";
    } else {
        echo "No data found in $table.\n";
    }
    
    $result->free();
}

$mysqli->close();
echo "Migration complete!\n";
