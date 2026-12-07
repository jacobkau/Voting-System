<?php
require_once __DIR__ . '/conn.php';

$username = 'WHT'; // Change this to the exact username you are trying

echo "<h1>Debugging Login for: $username</h1>";

$user = $db->users->findOne(['username' => $username]);

if ($user) {
    echo "<p style='color:green;'>✅ User FOUND in MongoDB.</p>";
    echo "<p>Password hash: " . $user['password'] . "</p>";
    
    if (password_verify('YOUR_PASSWORD_HERE', $user['password'])) {
        echo "<p style='color:green;'>✅ Password is VALID.</p>";
    } else {
        echo "<p style='color:red;'>❌ Password is INVALID.</p>";
    }
} else {
    echo "<p style='color:red;'>❌ User NOT FOUND in MongoDB.</p>";
    echo "<h3>All usernames in DB:</h3>";
    foreach ($db->users->find([]) as $u) {
        echo "- '" . $u['username'] . "'<br>";
    }
}
?>
