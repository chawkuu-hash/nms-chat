<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$subAction = $segments[2] ?? '';
$pdo = Database::pdo();
$input = nms_input();

if ($method === 'GET' && $action === '') {
    $stmt = $pdo->prepare(
        "SELECT s.id, s.user_id, s.media_url, s.media_type, s.caption, s.expires_at, s.created_at,
                u.username, u.avatar_url,
                EXISTS(SELECT 1 FROM story_views sv WHERE sv.story_id = s.id AND sv.viewer_id = ?) AS viewed_by_me,
                (SELECT COUNT(*) FROM story_views sv WHERE sv.story_id = s.id) AS view_count
         FROM stories s
         JOIN users u ON u.id = s.user_id
         WHERE s.expires_at > datetime('now')
           AND (
               s.user_id = ?
               OR s.user_id IN (
                   SELECT CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END
                   FROM friendships
                   WHERE status = 'accepted' AND (requester_id = ? OR addressee_id = ?)
               )
           )
         ORDER BY s.id DESC"
    );
    $stmt->execute([$me['id'], $me['id'], $me['id'], $me['id'], $me['id']]);
    $stories = $stmt->fetchAll();

    foreach ($stories as &$s) {
        $s['id'] = (int)$s['id'];
        $s['user_id'] = (int)$s['user_id'];
        $s['viewed_by_me'] = (bool)$s['viewed_by_me'];
        $s['view_count'] = (int)$s['view_count'];
    }
    Response::ok(['stories' => $stories]);
}

if ($method === 'POST' && $action === '') {
    $caption = trim((string)($input['caption'] ?? $_POST['caption'] ?? ''));
    $mediaUrl = null;
    $mediaType = 'text';

    if (isset($_FILES['media']) && ($_FILES['media']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploaded = Upload::handle('media', 'stories', 'media');
        $mediaUrl = $uploaded['url'];
        $mediaType = $uploaded['type'];
    }

    if ($mediaUrl === null && $caption === '') {
        Response::error('Story must include media or text caption', 422);
    }

    $expiresAt = gmdate('Y-m-d H:i:s', time() + 86400);
    $stmt = $pdo->prepare(
        'INSERT INTO stories (user_id, media_url, media_type, caption, expires_at) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$me['id'], $mediaUrl, $mediaType, $caption, $expiresAt]);
    $storyId = (int)$pdo->lastInsertId();

    $get = $pdo->prepare(
        'SELECT s.*, u.username, u.avatar_url FROM stories s JOIN users u ON u.id = s.user_id WHERE s.id = ?'
    );
    $get->execute([$storyId]);
    $story = $get->fetch();
    $story['id'] = (int)$story['id'];
    $story['user_id'] = (int)$story['user_id'];
    $story['viewed_by_me'] = false;
    $story['view_count'] = 0;

    Response::ok(['story' => $story], 201);
}

if ($method === 'POST' && is_numeric($action) && $subAction === 'view') {
    $storyId = (int)$action;
    $pdo->prepare('INSERT OR IGNORE INTO story_views (story_id, viewer_id) VALUES (?, ?)')
        ->execute([$storyId, $me['id']]);
    Response::ok(['viewed' => true, 'story_id' => $storyId]);
}

Response::error('Stories endpoint not found', 404);
