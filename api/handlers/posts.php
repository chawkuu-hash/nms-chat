<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$subAction = $segments[2] ?? '';
$thirdSeg = $segments[3] ?? '';
$pdo = Database::pdo();
$input = nms_input();

function nms_format_post(array $p): array
{
    return [
        'id' => (int)$p['id'],
        'user_id' => (int)$p['user_id'],
        'content' => $p['content'],
        'image_url' => $p['image_url'],
        'created_at' => $p['created_at'],
        'username' => $p['username'],
        'phone' => $p['phone'],
        'avatar_url' => $p['avatar_url'],
        'like_count' => isset($p['like_count']) ? (int)$p['like_count'] : 0,
        'liked_by_me' => !empty($p['liked_by_me']),
        'comment_count' => isset($p['comment_count']) ? (int)$p['comment_count'] : 0,
    ];
}

/* GET /api/posts */
if ($method === 'GET' && $action === '') {
    $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    $scope = (string)($_GET['scope'] ?? ($userId > 0 ? 'profile' : 'feed'));
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
    $offset = max(0, (int)($_GET['offset'] ?? 0));

    $selectCols = 'p.id, p.user_id, p.content, p.image_url, p.created_at,
                   u.username, u.phone, u.avatar_url,
                   (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) AS like_count,
                   EXISTS(SELECT 1 FROM post_likes pl WHERE pl.post_id = p.id AND pl.user_id = ?) AS liked_by_me,
                   (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.id) AS comment_count';

    if ($scope === 'profile') {
        $targetId = $userId > 0 ? $userId : $me['id'];
        $stmt = $pdo->prepare(
            "SELECT {$selectCols}
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.user_id = ?
             ORDER BY p.id DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->execute([$me['id'], $targetId, $limit, $offset]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT {$selectCols}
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
        $stmt->execute([$me['id'], $me['id'], $me['id'], $me['id'], $me['id'], $limit, $offset]);
    }

    $posts = array_map('nms_format_post', $stmt->fetchAll());
    Response::ok(['posts' => $posts]);
}

/* POST /api/posts */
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
                u.username, u.phone, u.avatar_url,
                0 AS like_count, 0 AS liked_by_me, 0 AS comment_count
         FROM posts p
         JOIN users u ON u.id = p.user_id
         WHERE p.id = ?'
    );
    $get->execute([$postId]);
    Response::ok(['post' => nms_format_post($get->fetch())], 201);
}

/* POST /api/posts/{id}/like — Toggle Like / Unlike */
if ($method === 'POST' && is_numeric($action) && $subAction === 'like') {
    $postId = (int)$action;
    $pCheck = $pdo->prepare('SELECT id FROM posts WHERE id = ? LIMIT 1');
    $pCheck->execute([$postId]);
    if (!$pCheck->fetch()) {
        Response::error('Post not found', 404);
    }

    $exists = $pdo->prepare('SELECT 1 FROM post_likes WHERE post_id = ? AND user_id = ? LIMIT 1');
    $exists->execute([$postId, $me['id']]);
    if ($exists->fetch()) {
        $pdo->prepare('DELETE FROM post_likes WHERE post_id = ? AND user_id = ?')->execute([$postId, $me['id']]);
        $liked = false;
    } else {
        $pdo->prepare('INSERT OR IGNORE INTO post_likes (post_id, user_id) VALUES (?, ?)')->execute([$postId, $me['id']]);
        $liked = true;
    }

    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM post_likes WHERE post_id = ?');
    $cntStmt->execute([$postId]);
    $likeCount = (int)$cntStmt->fetchColumn();

    Response::ok([
        'post_id' => $postId,
        'liked' => $liked,
        'like_count' => $likeCount,
    ]);
}

/* GET /api/posts/{id}/comments */
if ($method === 'GET' && is_numeric($action) && $subAction === 'comments' && $thirdSeg === '') {
    $postId = (int)$action;
    $stmt = $pdo->prepare(
        'SELECT c.id, c.post_id, c.user_id, c.content, c.created_at,
                u.username, u.avatar_url
         FROM post_comments c
         JOIN users u ON u.id = c.user_id
         WHERE c.post_id = ?
         ORDER BY c.id ASC
         LIMIT 200'
    );
    $stmt->execute([$postId]);
    $comments = $stmt->fetchAll();
    foreach ($comments as &$c) {
        $c['id'] = (int)$c['id'];
        $c['post_id'] = (int)$c['post_id'];
        $c['user_id'] = (int)$c['user_id'];
    }
    Response::ok(['comments' => $comments]);
}

/* POST /api/posts/{id}/comments */
if ($method === 'POST' && is_numeric($action) && $subAction === 'comments' && $thirdSeg === '') {
    $postId = (int)$action;
    $pCheck = $pdo->prepare('SELECT id FROM posts WHERE id = ? LIMIT 1');
    $pCheck->execute([$postId]);
    if (!$pCheck->fetch()) {
        Response::error('Post not found', 404);
    }

    $content = trim((string)($input['content'] ?? ''));
    if ($content === '' || mb_strlen($content) > 1000) {
        Response::error('Comment content is required (max 1000 chars)', 422);
    }

    $pdo->prepare('INSERT INTO post_comments (post_id, user_id, content) VALUES (?, ?, ?)')
        ->execute([$postId, $me['id'], $content]);
    $commentId = (int)$pdo->lastInsertId();

    $get = $pdo->prepare(
        'SELECT c.id, c.post_id, c.user_id, c.content, c.created_at,
                u.username, u.avatar_url
         FROM post_comments c
         JOIN users u ON u.id = c.user_id
         WHERE c.id = ?'
    );
    $get->execute([$commentId]);
    $comment = $get->fetch();
    $comment['id'] = (int)$comment['id'];
    $comment['post_id'] = (int)$comment['post_id'];
    $comment['user_id'] = (int)$comment['user_id'];

    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM post_comments WHERE post_id = ?');
    $cntStmt->execute([$postId]);
    $commentCount = (int)$cntStmt->fetchColumn();

    Response::ok([
        'comment' => $comment,
        'comment_count' => $commentCount,
    ], 201);
}

/* DELETE /api/posts/{id}/comments/{comment_id} */
if ($method === 'DELETE' && is_numeric($action) && $subAction === 'comments' && is_numeric($thirdSeg)) {
    $postId = (int)$action;
    $commentId = (int)$thirdSeg;

    $check = $pdo->prepare(
        'SELECT c.id, c.user_id AS comment_author_id, p.user_id AS post_author_id
         FROM post_comments c
         JOIN posts p ON p.id = c.post_id
         WHERE c.id = ? AND c.post_id = ?
         LIMIT 1'
    );
    $check->execute([$commentId, $postId]);
    $row = $check->fetch();
    if (!$row) {
        Response::error('Comment not found', 404);
    }

    $canDelete = ((int)$row['comment_author_id'] === (int)$me['id'])
        || ((int)$row['post_author_id'] === (int)$me['id'])
        || (($me['role'] ?? 'user') === 'admin');
    if (!$canDelete) {
        Response::error('Forbidden: cannot delete this comment', 403);
    }

    $pdo->prepare('DELETE FROM post_comments WHERE id = ?')->execute([$commentId]);
    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM post_comments WHERE post_id = ?');
    $cntStmt->execute([$postId]);

    Response::ok([
        'deleted' => true,
        'id' => $commentId,
        'post_id' => $postId,
        'comment_count' => (int)$cntStmt->fetchColumn(),
    ]);
}

/* DELETE /api/posts/{id} */
if ($method === 'DELETE' && is_numeric($action) && $subAction === '') {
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
