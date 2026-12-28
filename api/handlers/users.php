<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$pdo = Database::pdo();
$input = nms_input();

function nms_friendship_status(PDO $pdo, int $meId, int $otherId): string
{
    if ($meId === $otherId) {
        return 'self';
    }
    $stmt = $pdo->prepare(
        'SELECT requester_id, addressee_id, status FROM friendships
         WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)
         LIMIT 1'
    );
    $stmt->execute([$meId, $otherId, $otherId, $meId]);
    $row = $stmt->fetch();
    if (!$row) {
        return 'none';
    }
    if ($row['status'] === 'accepted') {
        return 'accepted';
    }
    if ($row['status'] === 'pending') {
        return ((int)$row['requester_id'] === $meId) ? 'pending_sent' : 'pending_received';
    }
    return 'none';
}

if ($method === 'GET' && $action === 'profile') {
    $targetId = isset($_GET['id']) ? (int)$_GET['id'] : $me['id'];
    if ($targetId <= 0) {
        $targetId = $me['id'];
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$targetId]);
    $user = $stmt->fetch();
    if (!$user) {
        Response::error('User not found', 404);
    }

    $postCountStmt = $pdo->prepare('SELECT COUNT(*) FROM posts WHERE user_id = ?');
    $postCountStmt->execute([$targetId]);
    $postCount = (int)$postCountStmt->fetchColumn();

    $friendCountStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM friendships WHERE status = 'accepted' AND (requester_id = ? OR addressee_id = ?)"
    );
    $friendCountStmt->execute([$targetId, $targetId]);
    $friendCount = (int)$friendCountStmt->fetchColumn();

    Response::ok([
        'user' => Auth::publicUser($user),
        'post_count' => $postCount,
        'friend_count' => $friendCount,
        'friendship_status' => nms_friendship_status($pdo, $me['id'], $targetId),
    ]);
}

if ($method === 'POST' && $action === 'profile') {
    $username = trim((string)($input['username'] ?? $me['username']));
    $bio = trim((string)($input['bio'] ?? $me['bio']));

    if ($username === '' || mb_strlen($username) > 60) {
        Response::error('Invalid username', 422);
    }
    if (mb_strlen($bio) > 300) {
        Response::error('Bio must be 300 characters or fewer', 422);
    }

    $pdo->prepare('UPDATE users SET username = ?, bio = ? WHERE id = ?')
        ->execute([$username, $bio, $me['id']]);

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$me['id']]);
    Response::ok(['user' => Auth::publicUser($stmt->fetch())]);
}

if ($method === 'POST' && $action === 'avatar') {
    $uploaded = Upload::handle('avatar', 'avatars', 'image');
    $pdo->prepare('UPDATE users SET avatar_url = ? WHERE id = ?')
        ->execute([$uploaded['url'], $me['id']]);

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$me['id']]);
    Response::ok([
        'avatar_url' => $uploaded['url'],
        'user' => Auth::publicUser($stmt->fetch()),
    ]);
}

if ($method === 'GET' && $action === 'search') {
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q === '') {
        Response::ok(['users' => []]);
    }
    $like = '%' . $q . '%';
    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE id != ? AND (username LIKE ? OR phone LIKE ?) ORDER BY username ASC LIMIT 30'
    );
    $stmt->execute([$me['id'], $like, $like]);
    $rows = $stmt->fetchAll();

    $result = [];
    foreach ($rows as $row) {
        $u = Auth::publicUser($row);
        $u['friendship_status'] = nms_friendship_status($pdo, $me['id'], (int)$row['id']);
        $result[] = $u;
    }
    Response::ok(['users' => $result]);
}

Response::error('Users endpoint not found', 404);
