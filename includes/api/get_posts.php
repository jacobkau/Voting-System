<?php
require_once __DIR__ . '/conn.php';

if (isset($_GET['election_id']) && !empty($_GET['election_id'])) {
    $election_id = $_GET['election_id'];

    try {
        $posts = $db->election_posts->distinct('postname', ['election_id' => $election_id]);

        echo json_encode($posts);

    } catch (Exception $e) {
        error_log("Error fetching posts: " . $e->getMessage());
        echo json_encode([]);
    }
} else {
    echo json_encode([]);
}
?>
