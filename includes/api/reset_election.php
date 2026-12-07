<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../conn.php';

header('Content-Type: application/json');

if (empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$electionId = isset($_POST['election_id']) ? $_POST['election_id'] : '';
$confirmText = trim($_POST['confirm_text'] ?? '');
$reason      = trim($_POST['reason'] ?? '');

if (empty($electionId)) {
    echo json_encode(['success' => false, 'message' => 'Invalid election ID']);
    exit;
}

if (strlen($reason) < 5) {
    echo json_encode(['success' => false, 'message' => 'Please provide a reason (at least 5 characters)']);
    exit;
}

try {
    // Fetch the election
    $election = $db->elections->findOne(['_id' => new MongoDB\BSON\ObjectId($electionId)]);

    if (!$election) {
        echo json_encode(['success' => false, 'message' => 'Election not found']);
        exit;
    }

    if ($confirmText !== $election['title']) {
        echo json_encode(['success' => false, 'message' => 'Confirmation text did not match the election title']);
        exit;
    }

    // Count votes before deleting
    $votesRemoved = $db->votes->countDocuments(['election_id' => $electionId]);

    // Delete votes
    $db->votes->deleteMany(['election_id' => $electionId]);

    // Reset contester counters
    $db->contesters->updateMany(
        ['election_id' => $electionId],
        ['$set' => ['votes' => 0]]
    );

    // Audit log
    $db->event_log->insertOne([
        'username' => $_SESSION['username'] ?? 'admin',
        'event_type' => 'Election Reset',
        'event_description' => "Reset election '{$election['title']}' (ID {$electionId}), removed {$votesRemoved} vote(s). Reason: {$reason}",
        'date' => new MongoDB\BSON\UTCDateTime()
    ]);

    echo json_encode([
        'success'       => true,
        'message'       => "Election reset successfully. {$votesRemoved} vote(s) removed.",
        'votes_removed' => $votesRemoved,
    ]);

} catch (Exception $e) {
    error_log("Election reset error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error occurred']);
}
