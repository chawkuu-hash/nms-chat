<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$subAction = $segments[2] ?? '';
$pdo = Database::pdo();
$input = nms_input();

function nms_assert_member(PDO $pdo, int $convId, int $userId): void
{
    $stmt = $pdo->prepare('SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$convId, $userId]);
    if (!$stmt->fetch()) {
        Response::error('Forbidden: not a member of this conversation', 403);
    }
}

function nms_hydrate_conversation(PDO $pdo, array $conv, int $meId): array
{
    $convId = (int)$conv['id'];
    $mStmt = $pdo->prepare(
        'SELECT u.id, u.username, u.phone, u.avatar_url, u.last_seen_at, cm.role
         FROM conversation_members cm
         JOIN users u ON u.id = cm.user_id
         WHERE cm.conversation_id = ?
         ORDER BY cm.joined_at ASC'
    );
    $mStmt->execute([$convId]);
    $members = $mStmt->fetchAll();
    foreach ($members as &$m) {
        $m['id'] = (int)$m['id'];
    }

    $lastStmt = $pdo->prepare(
        'SELECT m.*, u.username AS sender_name
         FROM messages m
         JOIN users u ON u.id = m.sender_id
         WHERE m.conversation_id = ?
         ORDER BY m.id DESC
         LIMIT 1'
    );
    $lastStmt->execute([$convId]);
    $lastMsg = $lastStmt->fetch() ?: null;
    if ($lastMsg) {
        $lastMsg['id'] = (int)$lastMsg['id'];
        $lastMsg['conversation_id'] = (int)$lastMsg['conversation_id'];
        $lastMsg['sender_id'] = (int)$lastMsg['sender_id'];
    }

    $peer = null;
    if ($conv['type'] === 'direct') {
        foreach ($members as $m) {
            if ($m['id'] !== $meId) {
                $peer = $m;
                break;
            }
        }
    }

    return [
        'id' => $convId,
        'type' => $conv['type'],
        'title' => $conv['type'] === 'direct' ? ($peer['username'] ?? 'Direct Chat') : $conv['title'],
        'avatar_url' => $conv['type'] === 'direct' ? ($peer['avatar_url'] ?? null) : $conv['avatar_url'],
        'created_by' => (int)$conv['created_by'],
        'created_at' => $conv['created_at'],
        'peer' => $peer,
        'members' => $members,
        'last_message' => $lastMsg,
    ];
}

if ($method === 'GET' && $action === '') {
    $stmt = $pdo->prepare(
        'SELECT c.*
         FROM conversations c
         JOIN conversation_members cm ON cm.conversation_id = c.id
         WHERE cm.user_id = ?
         ORDER BY COALESCE((SELECT MAX(m.id) FROM messages m WHERE m.conversation_id = c.id), 0) DESC, c.id DESC'
    );
    $stmt->execute([$me['id']]);
    $convs = $stmt->fetchAll();

    $result = array_map(fn($c) => nms_hydrate_conversation($pdo, $c, $me['id']), $convs);
    Response::ok(['conversations' => $result]);
}

if ($method === 'POST' && $action === 'direct') {
    $otherId = (int)($input['user_id'] ?? 0);
    if ($otherId <= 0 || $otherId === $me['id']) {
        Response::error('Valid user_id is required', 422);
    }

    $uCheck = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    $uCheck->execute([$otherId]);
    if (!$uCheck->fetch()) {
        Response::error('Target user not found', 404);
    }

    // Check if direct conversation already exists
    $find = $pdo->prepare(
        "SELECT c.*
         FROM conversations c
         JOIN conversation_members m1 ON m1.conversation_id = c.id AND m1.user_id = ?
         JOIN conversation_members m2 ON m2.conversation_id = c.id AND m2.user_id = ?
         WHERE c.type = 'direct'
         LIMIT 1"
    );
    $find->execute([$me['id'], $otherId]);
    $conv = $find->fetch();

    if (!$conv) {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO conversations (type, created_by) VALUES ('direct', ?)")
            ->execute([$me['id']]);
        $convId = (int)$pdo->lastInsertId();
        $insMem = $pdo->prepare("INSERT INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, 'member')");
        $insMem->execute([$convId, $me['id']]);
        $insMem->execute([$convId, $otherId]);
        $pdo->commit();

        $get = $pdo->prepare('SELECT * FROM conversations WHERE id = ?');
        $get->execute([$convId]);
        $conv = $get->fetch();
    }

    Response::ok(['conversation' => nms_hydrate_conversation($pdo, $conv, $me['id'])]);
}

if ($method === 'POST' && $action === 'group') {
    $title = trim((string)($input['title'] ?? ''));
    $memberIds = $input['member_ids'] ?? [];
    if ($title === '' || !is_array($memberIds)) {
        Response::error('title and member_ids array are required', 422);
    }

    $uniqueIds = array_values(array_unique(array_filter(array_map('intval', $memberIds), fn($id) => $id > 0 && $id !== $me['id'])));

    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO conversations (type, title, created_by) VALUES ('group', ?, ?)")
        ->execute([$title, $me['id']]);
    $convId = (int)$pdo->lastInsertId();

    $insMem = $pdo->prepare('INSERT OR IGNORE INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, ?)');
    $insMem->execute([$convId, $me['id'], 'admin']);
    foreach ($uniqueIds as $uid) {
        $insMem->execute([$convId, $uid, 'member']);
    }
    $pdo->commit();

    $get = $pdo->prepare('SELECT * FROM conversations WHERE id = ?');
    $get->execute([$convId]);
    Response::ok(['conversation' => nms_hydrate_conversation($pdo, $get->fetch(), $me['id'])], 201);
}

if ($method === 'POST' && is_numeric($action) && $subAction === 'members') {
    $convId = (int)$action;
    nms_assert_member($pdo, $convId, $me['id']);

    $convStmt = $pdo->prepare('SELECT * FROM conversations WHERE id = ?');
    $convStmt->execute([$convId]);
    $conv = $convStmt->fetch();
    if (!$conv || $conv['type'] !== 'group') {
        Response::error('Group conversation not found', 404);
    }

    $memberAction = (string)($input['action'] ?? 'add');
    $targetId = (int)($input['user_id'] ?? 0);
    if ($targetId <= 0) {
        Response::error('Valid user_id is required', 422);
    }

    if ($memberAction === 'add') {
        $pdo->prepare("INSERT OR IGNORE INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, 'member')")
            ->execute([$convId, $targetId]);
    } elseif ($memberAction === 'remove') {
        if ($targetId !== $me['id'] && (int)$conv['created_by'] !== $me['id']) {
            Response::error('Only group creator can remove other members', 403);
        }
        $pdo->prepare('DELETE FROM conversation_members WHERE conversation_id = ? AND user_id = ?')
            ->execute([$convId, $targetId]);
    } else {
        Response::error('action must be add or remove', 422);
    }

    Response::ok(['conversation' => nms_hydrate_conversation($pdo, $conv, $me['id'])]);
}

if ($method === 'GET' && is_numeric($action) && $subAction === 'messages') {
    $convId = (int)$action;
    nms_assert_member($pdo, $convId, $me['id']);

    $afterId = max(0, (int)($_GET['after_id'] ?? 0));
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));

    if ($afterId > 0) {
        $stmt = $pdo->prepare(
            'SELECT m.*, u.username AS sender_name, u.avatar_url AS sender_avatar
             FROM messages m
             JOIN users u ON u.id = m.sender_id
             WHERE m.conversation_id = ? AND m.id > ?
             ORDER BY m.id ASC
             LIMIT ?'
        );
        $stmt->execute([$convId, $afterId, $limit]);
        $messages = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare(
            'SELECT m.*, u.username AS sender_name, u.avatar_url AS sender_avatar
             FROM messages m
             JOIN users u ON u.id = m.sender_id
             WHERE m.conversation_id = ?
             ORDER BY m.id DESC
             LIMIT ?'
        );
        $stmt->execute([$convId, $limit]);
        $messages = array_reverse($stmt->fetchAll());
    }

    foreach ($messages as &$msg) {
        $msg['id'] = (int)$msg['id'];
        $msg['conversation_id'] = (int)$msg['conversation_id'];
        $msg['sender_id'] = (int)$msg['sender_id'];
        $msg['file_size'] = $msg['file_size'] !== null ? (int)$msg['file_size'] : null;
    }

    Response::ok(['messages' => $messages]);
}

if ($method === 'POST' && is_numeric($action) && $subAction === 'messages') {
    $convId = (int)$action;
    nms_assert_member($pdo, $convId, $me['id']);

    $content = trim((string)($input['content'] ?? $_POST['content'] ?? ''));
    $msgType = 'text';
    $fileUrl = null;
    $fileName = null;
    $fileSize = null;

    if (isset($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploaded = Upload::handle('file', 'chat', 'any');
        $msgType = $uploaded['type']; // image | video | file
        $fileUrl = $uploaded['url'];
        $fileName = $uploaded['name'];
        $fileSize = $uploaded['size'];
    }

    if ($content === '' && $fileUrl === null) {
        Response::error('Message must include text content or a file', 422);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO messages (conversation_id, sender_id, message_type, content, file_url, file_name, file_size)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $convId,
        $me['id'],
        $msgType,
        $content !== '' ? $content : null,
        $fileUrl,
        $fileName,
        $fileSize,
    ]);
    $msgId = (int)$pdo->lastInsertId();

    $get = $pdo->prepare(
        'SELECT m.*, u.username AS sender_name, u.avatar_url AS sender_avatar
         FROM messages m
         JOIN users u ON u.id = m.sender_id
         WHERE m.id = ?'
    );
    $get->execute([$msgId]);
    $msg = $get->fetch();
    $msg['id'] = (int)$msg['id'];
    $msg['conversation_id'] = (int)$msg['conversation_id'];
    $msg['sender_id'] = (int)$msg['sender_id'];
    $msg['file_size'] = $msg['file_size'] !== null ? (int)$msg['file_size'] : null;

    Response::ok(['message' => $msg], 201);
}

Response::error('Chat endpoint not found', 404);
