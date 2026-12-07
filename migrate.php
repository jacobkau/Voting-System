<?php
require 'vendor/autoload.php';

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
        // Optional: Convert IDs and timestamps if needed
        // $row['id'] = (int)$row['id']; 
        $data[] = $row;
    }

    if (!empty($data)) {
        // Insert into MongoDB. Note: MongoDB handles batching automatically, 
        // but for massive tables, you might want to chunk this.
        $insertResult = $collection->insertMany($data);
        echo "Inserted " . $insertResult->getInsertedCount() . " documents into $table.\n";
    } else {
        echo "No data found in $table.\n";
    }
    
    $result->free();
}

$mysqli->close();
echo "Migration complete!\n";
