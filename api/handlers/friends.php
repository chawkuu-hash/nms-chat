<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$pdo = Database::pdo();
$input = nms_input();

if ($method === 'GET' && $action === '') {
    // Accepted friends
    $friendsStmt = $pdo->prepare(
        "SELECT u.id, u.username, u.phone, u.avatar_url, u.bio, u.last_seen_at
         FROM friendships f
         JOIN users u ON u.id = CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END
         WHERE f.status = 'accepted' AND (f.requester_id = ? OR f.addressee_id = ?)
         ORDER BY u.username ASC"
    );
    $friendsStmt->execute([$me['id'], $me['id'], $me['id']]);
    $friends = array_map([Auth::class, 'publicUser'], $friendsStmt->fetchAll());

    // Incoming pending requests
    $inStmt = $pdo->prepare(
        "SELECT u.id, u.username, u.phone, u.avatar_url, u.bio, f.created_at AS requested_at
         FROM friendships f
         JOIN users u ON u.id = f.requester_id
         WHERE f.addressee_id = ? AND f.status = 'pending'
         ORDER BY f.created_at DESC"
    );
    $inStmt->execute([$me['id']]);
    $incoming = $inStmt->fetchAll();

    // Outgoing pending requests
    $outStmt = $pdo->prepare(
        "SELECT u.id, u.username, u.phone, u.avatar_url, u.bio, f.created_at AS requested_at
         FROM friendships f
         JOIN users u ON u.id = f.addressee_id
         WHERE f.requester_id = ? AND f.status = 'pending'
         ORDER BY f.created_at DESC"
    );
    $outStmt->execute([$me['id']]);
    $outgoing = $outStmt->fetchAll();

    Response::ok([
        'friends' => $friends,
        'incoming_requests' => $incoming,
        'outgoing_requests' => $outgoing,
    ]);
}

if ($method === 'POST' && $action === 'request') {
    $targetId = isset($input['target_user_id']) ? (int)$input['target_user_id'] : 0;
    if ($targetId <= 0 && !empty($input['phone'])) {
        $phone = Auth::normalizePhone((string)$input['phone']);
        $uStmt = $pdo->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
        $uStmt->execute([$phone]);
        $targetId = (int)($uStmt->fetchColumn() ?: 0);
    }

    if ($targetId <= 0 || $targetId === $me['id']) {
        Response::error('Invalid target user', 422);
    }

    $existsUser = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    $existsUser->execute([$targetId]);
    if (!$existsUser->fetch()) {
        Response::error('User not found', 404);
    }

    // Check existing relationship in either direction
    $stmt = $pdo->prepare(
        'SELECT * FROM friendships
         WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)
         LIMIT 1'
    );
    $stmt->execute([$me['id'], $targetId, $targetId, $me['id']]);
    $existing = $stmt->fetch();

    if ($existing) {
        if ($existing['status'] === 'accepted') {
            Response::ok(['status' => 'accepted', 'message' => 'Already friends']);
        }
        if ($existing['status'] === 'pending' && (int)$existing['addressee_id'] === $me['id']) {
            // Mutual request -> auto accept
            $pdo->prepare("UPDATE friendships SET status = 'accepted', updated_at = datetime('now') WHERE id = ?")
                ->execute([$existing['id']]);
            Response::ok(['status' => 'accepted', 'message' => 'Friend request accepted']);
        }
        if ($existing['status'] === 'pending') {
            Response::ok(['status' => 'pending_sent', 'message' => 'Friend request already sent']);
        }
        // Re-activate rejected request
        $pdo->prepare(
            "UPDATE friendships SET requester_id = ?, addressee_id = ?, status = 'pending', updated_at = datetime('now') WHERE id = ?"
        )->execute([$me['id'], $targetId, $existing['id']]);
        Response::ok(['status' => 'pending_sent']);
    }

    $pdo->prepare(
        "INSERT INTO friendships (requester_id, addressee_id, status) VALUES (?, ?, 'pending')"
    )->execute([$me['id'], $targetId]);

    Response::ok(['status' => 'pending_sent'], 201);
}

if ($method === 'POST' && $action === 'respond') {
    $requesterId = (int)($input['user_id'] ?? $input['requester_id'] ?? 0);
    $respAction = (string)($input['action'] ?? '');

    if ($requesterId <= 0 || !in_array($respAction, ['accept', 'reject'], true)) {
        Response::error('user_id and action (accept|reject) are required', 422);
    }

    $newStatus = $respAction === 'accept' ? 'accepted' : 'rejected';
    $stmt = $pdo->prepare(
        "UPDATE friendships SET status = ?, updated_at = datetime('now')
         WHERE requester_id = ? AND addressee_id = ? AND status = 'pending'"
    );
    $stmt->execute([$newStatus, $requesterId, $me['id']]);

    if ($stmt->rowCount() === 0) {
        Response::error('Pending friend request not found', 404);
    }

    Response::ok(['status' => $newStatus, 'user_id' => $requesterId]);
}

if ($method === 'DELETE' && is_numeric($action)) {
    $otherId = (int)$action;
    $pdo->prepare(
        'DELETE FROM friendships WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)'
    )->execute([$me['id'], $otherId, $otherId, $me['id']]);
    Response::ok(['removed' => true, 'user_id' => $otherId]);
}

Response::error('Friends endpoint not found', 404);
