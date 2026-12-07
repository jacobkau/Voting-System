<?php
session_start();
require_once __DIR__ . '/conn.php';

header('Content-Type: text/html; charset=utf-8');

if (!isset($_GET['election_id']) || empty($_GET['election_id'])) {
    echo '<option value="">Invalid Election ID</option>';
    exit();
}

$electionId = trim($_GET['election_id']);

try {
    $posts = $db->election_posts->distinct('postname', ['election_id' => $electionId]);
    
    if (count($posts) > 0) {
        sort($posts);
        echo '<option value="">-- Select Position --</option>';
        foreach ($posts as $post) {
            echo '<option value="' . htmlspecialchars($post) . '">' . htmlspecialchars($post) . '</option>';
        }
    } else {
        $contesterPosts = $db->contesters->distinct('postname', ['election_id' => $electionId]);
        
        if (count($contesterPosts) > 0) {
            sort($contesterPosts);
            echo '<option value="">-- Select Position --</option>';
            foreach ($contesterPosts as $post) {
                echo '<option value="' . htmlspecialchars($post) . '">' . htmlspecialchars($post) . '</option>';
            }
        } else {
            echo '<option value="">No positions available for this election</option>';
        }
    }
} catch (Exception $e) {
    error_log("Error in get_posts.php: " . $e->getMessage());
    echo '<option value="">Error loading positions</option>';
}
?>
