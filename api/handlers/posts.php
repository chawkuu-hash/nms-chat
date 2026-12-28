<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$pdo = Database::pdo();
$input = nms_input();

if ($method === 'GET' && $action === '') {
    $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    $scope = (string)($_GET['scope'] ?? ($userId > 0 ? 'profile' : 'feed'));
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
    $offset = max(0, (int)($_GET['offset'] ?? 0));

    if ($scope === 'profile') {
        $targetId = $userId > 0 ? $userId : $me['id'];
        $stmt = $pdo->prepare(
            'SELECT p.id, p.user_id, p.content, p.image_url, p.created_at,
                    u.username, u.phone, u.avatar_url
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.user_id = ?
             ORDER BY p.id DESC
             LIMIT ? OFFSET ?'
        );
        $stmt->execute([$targetId, $limit, $offset]);
    } else {
        // Feed: self + accepted friends
        $stmt = $pdo->prepare(
            "SELECT p.id, p.user_id, p.content, p.image_url, p.created_at,
                    u.username, u.phone, u.avatar_url
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.user_id = ?
                OR p.user_id IN (
                    SELECT CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END
                    FROM friendships
                    WHERE status = 'accepted' AND (requester_id = ? OR addressee_id = ?)
                )
             ORDER BY p.id DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->execute([$me['id'], $me['id'], $me['id'], $me['id'], $limit, $offset]);
    }

    $posts = $stmt->fetchAll();
    foreach ($posts as &$post) {
        $post['id'] = (int)$post['id'];
        $post['user_id'] = (int)$post['user_id'];
    }
    Response::ok(['posts' => $posts]);
}

if ($method === 'POST' && $action === '') {
    $content = trim((string)($input['content'] ?? $_POST['content'] ?? ''));
    $imageUrl = null;

    if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploaded = Upload::handle('image', 'posts', 'image');
        $imageUrl = $uploaded['url'];
    }

    if ($content === '' && $imageUrl === null) {
        Response::error('Post must include text content, an image, or both', 422);
    }

    $stmt = $pdo->prepare('INSERT INTO posts (user_id, content, image_url) VALUES (?, ?, ?)');
    $stmt->execute([$me['id'], $content !== '' ? $content : null, $imageUrl]);
    $postId = (int)$pdo->lastInsertId();

    $get = $pdo->prepare(
        'SELECT p.id, p.user_id, p.content, p.image_url, p.created_at,
                u.username, u.phone, u.avatar_url
         FROM posts p
         JOIN users u ON u.id = p.user_id
         WHERE p.id = ?'
    );
    $get->execute([$postId]);
    $post = $get->fetch();
    $post['id'] = (int)$post['id'];
    $post['user_id'] = (int)$post['user_id'];

    Response::ok(['post' => $post], 201);
}

if ($method === 'DELETE' && is_numeric($action)) {
    $postId = (int)$action;
    if (($me['role'] ?? 'user') === 'admin') {
        $stmt = $pdo->prepare('DELETE FROM posts WHERE id = ?');
        $stmt->execute([$postId]);
    } else {
        $stmt = $pdo->prepare('DELETE FROM posts WHERE id = ? AND user_id = ?');
        $stmt->execute([$postId, $me['id']]);
    }
    if ($stmt->rowCount() === 0) {
        Response::error('Post not found or not owned by you', 404);
    }
    Response::ok(['deleted' => true, 'id' => $postId]);
}

Response::error('Posts endpoint not found', 404);
