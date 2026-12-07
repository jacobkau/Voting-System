<?php
require_once __DIR__ . '/../conn.php';

header('Content-Type: application/json');

if (empty($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

try {
    // Fetch all elections
    $electionsCursor = $db->elections->find([], ['sort' => ['_id' => -1]]);
    
    $out = [];

    foreach ($electionsCursor as $election) {
        $eId = (string)$election['_id'];
        $electionArr = (array)$election;

        // Overwrite `status` with the derived value
        $electionArr['status'] = effectiveElectionStatus($electionArr);

        // Registered voters count
        $registered = $db->user_elections->countDocuments(['election_id' => $eId]);

        // Turnout — distinct users who actually cast at least one vote
        $distinctVoters = $db->votes->distinct('user_id', ['election_id' => $eId, 'user_id' => ['$ne' => null]]);
        $voted = count($distinctVoters);

        // Total votes cast (individual rows — one per position per user)
        $totalVotesCast = $db->votes->countDocuments(['election_id' => $eId]);

        // Positions and their results
        $posts = [];
        
        // Find distinct postnames in election_posts
        $postRows = $db->election_posts->distinct('postname', ['election_id' => $eId]);

        if (empty($postRows)) {
            // Fall back to contesters
            $postRows = $db->contesters->distinct('postname', ['election_id' => $eId, 'status' => 'approved']);
        }

        sort($postRows); // Match ORDER BY postname

        foreach ($postRows as $postName) {
            
            // Get approved candidates for this post
            $candidatesRaw = $db->contesters->find([
                'election_id' => $eId, 
                'postname' => $postName, 
                'status' => 'approved'
            ])->toArray();

            $candidates = [];
            $postTotal = 0;
            
            foreach ($candidatesRaw as $c) {
                $cArr = (array)$c;
                
                // Count actual votes for this candidate
                $actualVotes = $db->votes->countDocuments([
                    'election_id' => $eId,
                    'postname' => $postName,
                    'candidate_name' => $cArr['name']
                ]);

                $postTotal += $actualVotes;
                
                $candidates[] = [
                    'id'     => (string)$cArr['_id'],
                    'name'   => $cArr['name'],
                    'votes'  => $actualVotes,
                    'stored' => isset($cArr['votes']) ? (int)$cArr['votes'] : 0,
                ];
            }

            // Sort candidates by votes desc, then name asc
            usort($candidates, function($a, $b) {
                if ($a['votes'] == $b['votes']) {
                    return strcmp($a['name'], $b['name']);
                }
                return $b['votes'] <=> $a['votes'];
            });

            // Percentages
            foreach ($candidates as &$cand) {
                $cand['percentage'] = $postTotal > 0 ? round(($cand['votes'] / $postTotal) * 100, 1) : 0.0;
            }
            unset($cand);

            $posts[] = [
                'postname'    => $postName,
                'total_votes' => $postTotal,
                'candidates'  => $candidates,
            ];
        }

        $turnoutPct = $registered > 0 ? round(($voted / $registered) * 100, 1) : 0.0;

        $out[] = [
            'id'             => $eId,
            'title'          => $electionArr['title'] ?? '',
            'status'         => $electionArr['status'],
            'start_date'     => $electionArr['start_date'] ?? null,
            'end_date'       => $electionArr['end_date'] ?? null,
            'registered'     => $registered,
            'voted'          => $voted,
            'turnout_pct'    => $turnoutPct,
            'total_votes_cast' => $totalVotesCast,
            'positions'      => $posts,
        ];
    }

    echo json_encode([
        'ok'         => true,
        'timestamp'  => time(),
        'elections'  => $out,
    ]);

} catch (Exception $e) {
    error_log("Admin results API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
