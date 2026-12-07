<?php
session_start();
require_once __DIR__ . '/../conn.php';
require_once __DIR__ . '/../cloudinary.php';

use MongoDB\BSON\ObjectId;

header('Content-Type: application/json');

if (empty($_SESSION["username"])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$electionId = isset($_GET['election_id']) ? trim($_GET['election_id']) : '';
if (empty($electionId)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid election_id']);
    exit;
}

function resolveContesterImage($contester, $db) {
    if (!empty($contester['user_id'])) {
        try {
            $user = $db->users->findOne(['_id' => new ObjectId((string)$contester['user_id'])]);
            if ($user && !empty($user['profile_photo']) && preg_match('#^https?://#i', $user['profile_photo'])) {
                return $user['profile_photo'];
            }
        } catch (Exception $e) { }
    }

    if (!empty($contester['profile_photo']) && preg_match('#^https?://#i', $contester['profile_photo'])) {
        return $contester['profile_photo'];
    }

    return defaultAvatarUrl();
}

try {
    $election = $db->elections->findOne(['_id' => new ObjectId($electionId)]);

    if (!$election) {
        http_response_code(404);
        echo json_encode(['error' => 'Election not found']);
        exit;
    }

    $posts = $db->election_posts->distinct('postname', ['election_id' => $electionId]);
    
    if (empty($posts)) {
        $posts = $db->contesters->distinct('postname', ['election_id' => $electionId, 'status' => 'approved']);
    }
    
    sort($posts);

    $outPositions = [];
    foreach ($posts as $postName) {
        $cursor = $db->contesters->find(
            ['election_id' => $electionId, 'postname' => $postName, 'status' => 'approved'],
            ['sort' => ['votes' => -1, 'name' => 1]]
        );

        $candidates = [];
        foreach ($cursor as $r) {
            $rArr = (array)$r;
            $candidates[] = [
                'id'    => (string)$rArr['_id'],
                'name'  => $rArr['name'],
                'bio'   => $rArr['bio'] ?? '',
                'votes' => (int)($rArr['votes'] ?? 0),
                'photo' => resolveContesterImage($rArr, $db),
            ];
        }

        $outPositions[] = [
            'postname'   => $postName,
            'candidates' => $candidates,
        ];
    }

    echo json_encode([
        'ok'        => true,
        'election'  => [
            'id'    => (string)$election['_id'],
            'title' => $election['title'],
        ],
        'positions' => $outPositions,
    ]);

} catch (Exception $e) {
    error_log("Contestants API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
