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

function resolveCandidateImage($candidate, $db) {
    if (!empty($candidate['user_id'])) {
        try {
            $user = $db->users->findOne(['_id' => new ObjectId((string)$candidate['user_id'])]);
            if ($user && !empty($user['profile_photo']) && preg_match('#^https?://#i', $user['profile_photo'])) {
                return $user['profile_photo'];
            }
        } catch (Exception $e) { }
    }

    if (!empty($candidate['profile_photo']) && preg_match('#^https?://#i', $candidate['profile_photo'])) {
        return $candidate['profile_photo'];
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

    $outPosts = [];
    foreach ($posts as $postName) {
        $cursor = $db->contesters->find(
            ['postname' => $postName, 'election_id' => $electionId, 'status' => 'approved'],
            ['sort' => ['votes' => -1, 'name' => 1]]
        );

        $candidates = [];
        $totalVotes = 0;
        foreach ($cursor as $c) {
            $cArr = (array)$c;
            $votes = (int)($cArr['votes'] ?? 0);
            $totalVotes += $votes;
            $candidates[] = [
                'id'      => (string)$cArr['_id'],
                'user_id' => isset($cArr['user_id']) ? (string)$cArr['user_id'] : null,
                'name'    => $cArr['name'],
                'votes'   => $votes,
                'bio'     => $cArr['bio'] ?? '',
                'photo'   => resolveCandidateImage($cArr, $db),
            ];
        }

        $outPosts[] = [
            'postname'    => $postName,
            'total_votes' => $totalVotes,
            'candidates'  => $candidates,
        ];
    }

    echo json_encode([
        'ok'       => true,
        'election' => [
            'id'    => (string)$election['_id'],
            'title' => $election['title'],
        ],
        'posts' => $outPosts,
    ]);

} catch (Exception $e) {
    error_log("Results API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
