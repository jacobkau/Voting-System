<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../conn.php'; 

// Cloudinary helpers (uploadToCloudinary, extractPublicIdFromUrl, Configuration)
require_once __DIR__ . '/../cloudinary.php';

// Validate user ID (MongoDB uses string ObjectIds, but we check if it's a valid string)
$userId = isset($_GET['id']) ? $_GET['id'] : null;
if (!$userId) {
    echo json_encode(["error" => "Invalid user ID"]);
    exit;
}

// Helper: build a displayable image URL from either a Cloudinary URL or a legacy filename
function resolveImageUrl($value, $folder = 'faces', $default = 'faces/default.png') {
    if (empty($value)) {
        return $default;
    }
    if (preg_match('#^https?://#i', $value)) {
        return $value;
    }
    return $folder . '/' . $value;
}

try {
    // Fetch user details using MongoDB ObjectId
    $user = $db->users->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);

    if (!$user) {
        echo json_encode(["error" => "User not found"]);
        exit;
    }
    
    $user = (array)$user;

    // Fetch election registrations
    $registrations = [];
    $ueCursor = $db->user_elections->find(['user_id' => $userId]);
    foreach ($ueCursor as $ue) {
        $election = $db->elections->findOne(['_id' => new MongoDB\BSON\ObjectId((string)$ue['election_id'])]);
        if ($election) {
            $registrations[] = $election['title'];
        }
    }

    // Fetch voted elections
    $votes = [];
    $votesCursor = $db->votes->find(['username' => $user['username']]);
    foreach ($votesCursor as $v) {
        $election = $db->elections->findOne(['_id' => new MongoDB\BSON\ObjectId((string)$v['election_id'])]);
        if ($election) {
            $votes[] = [
                'title' => $election['title'],
                'date' => $v['vote_timestamp'] ?? null
            ];
        }
    }

    // Fetch contested posts
    $contests = [];
    $contestsCursor = $db->contesters->find(['name' => $user['username']]);
    foreach ($contestsCursor as $c) {
        $c = (array)$c;
        $election = $db->elections->findOne(['_id' => new MongoDB\BSON\ObjectId((string)$c['election_id'])]);
        if ($election) {
            $contests[] = [
                'election' => $election['title'],
                'postname' => $c['postname'],
                'contester_photo' => $c['profile_photo'] ?? null
            ];
        }
    }

    // Resolve profile photo
    $profilePhotoRaw = $user['profile_photo'] ?? null;
    if (!empty($contests) && !empty($contests[0]['contester_photo'])) {
        $profilePhotoRaw = $contests[0]['contester_photo'];
    }

    // Normalize contester photos in the contests array too
    foreach ($contests as &$c) {
        $c['contester_photo'] = resolveImageUrl($c['contester_photo'], 'faces', 'faces/default.png');
    }
    unset($c);

    // Build final display URL
    $profilePhotoUrl = resolveImageUrl($profilePhotoRaw, 'faces', 'faces/default.png');

    // Prepare JSON response
    $userData = [
        "username" => $user['username'],
        "fullname" => $user['name'] ?? '', 
        "email" => $user['email'],
        "registrations" => $registrations,
        "votes" => $votes,
        "contests" => $contests,
        "profile_photo" => $profilePhotoUrl,
    ];

    echo json_encode($userData);

} catch (Exception $e) {
    error_log("Error fetching user info: " . $e->getMessage());
    echo json_encode(["error" => "Error fetching user details"]);
}
