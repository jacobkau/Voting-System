<?php
session_start();
require_once __DIR__ . '/../conn.php';

use MongoDB\BSON\ObjectId;

header('Content-Type: application/json');

if (empty($_SESSION["username"])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$username = $_SESSION["username"];

$user = $db->users->findOne(['username' => $username]);

if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'User not found']);
    exit;
}

$userId = (string)$user['_id'];

try {
    $electionsCursor = $db->elections->find([], ['sort' => ['start_date' => 1]]);
    
    $out = [];
    foreach ($electionsCursor as $e) {
        $eArr = (array)$e;
        $eId = (string)$eArr['_id'];
        
        $derived = effectiveElectionStatus($eArr);
        
        if (!in_array($derived, ['active', 'upcoming'], true)) {
            continue;
        }
        
        $request = $db->election_registration_requests->findOne([
            'election_id' => $eId,
            'user_id' => $userId
        ]);
        
        $approvedReg = $db->user_elections->findOne([
            'election_id' => $eId,
            'user_id' => $userId
        ]);
        
        $regStatus = 'none';
        $rejectionReason = null;
        
        if ($approvedReg) {
            $regStatus = 'approved';
        } elseif ($request) {
            $regStatus = $request['status'] ?? 'none';
            $rejectionReason = $request['rejection_reason'] ?? null;
        }
        
        $votesCast = $db->votes->countDocuments([
            'user_id' => $userId,
            'election_id' => $eId
        ]);

        $out[] = [
            'election_id'      => $eId,
            'election_status'  => $derived,
            'reg_status'       => $regStatus,
            'rejection_reason' => $rejectionReason,
            'votes_cast'       => $votesCast,
        ];
    }

    echo json_encode([
        'ok'        => true,
        'timestamp' => time(),
        'elections' => $out,
    ]);

} catch (Exception $e) {
    error_log("Status API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
