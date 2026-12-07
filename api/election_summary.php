<?php
session_start();
require_once __DIR__ . '/../conn.php';

header('Content-Type: application/json');

if (empty($_SESSION["username"])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

try {
    $electionsCursor = $db->elections->find([], ['projection' => ['_id' => 1]]);
    
    $out = [];
    foreach ($electionsCursor as $e) {
        $eId = (string)$e['_id'];
        $votesCount = $db->votes->countDocuments(['election_id' => $eId]);
        
        $out[] = [
            'election_id' => $eId,
            'votes_count' => $votesCount,
        ];
    }

    echo json_encode([
        'ok'        => true,
        'timestamp' => time(),
        'elections' => $out,
    ]);
} catch (Exception $e) {
    error_log("Summary API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
