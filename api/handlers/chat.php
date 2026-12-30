<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$subAction = $segments[2] ?? '';
$thirdSeg = $segments[3] ?? '';
$pdo = Database::pdo();
$input = nms_input();

function nms_assert_member(PDO $pdo, int $convId, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT role, COALESCE(last_read_message_id, 0) AS last_read_message_id
         FROM conversation_members
         WHERE conversation_id = ? AND user_id = ?
         LIMIT 1'
    );
    $stmt->execute([$convId, $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        Response::error('Forbidden: not a member of this conversation', 403);
    }
    return [
        'role' => $row['role'],
        'last_read_message_id' => (int)$row['last_read_message_id'],
    ];
}

function nms_total_unread(PDO $pdo, int $meId): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM messages m
         JOIN conversation_members cm ON cm.conversation_id = m.conversation_id AND cm.user_id = ?
         WHERE m.id > COALESCE(cm.last_read_message_id, 0)
           AND m.sender_id != ?
           AND m.deleted_at IS NULL'
    );
    $stmt->execute([$meId, $meId]);
    return (int)$stmt->fetchColumn();
}

function nms_peer_last_read(PDO $pdo, int $convId, int $meId): int
{
    $stmt = $pdo->prepare(
        'SELECT COALESCE(MAX(last_read_message_id), 0)
         FROM conversation_members
         WHERE conversation_id = ? AND user_id != ?'
    );
    $stmt->execute([$convId, $meId]);
    return (int)$stmt->fetchColumn();
}

function nms_format_message(array $msg): array
{
    $isDeleted = !empty($msg['deleted_at']);
    $replyTo = null;
    if (!empty($msg['reply_to_id'])) {
        $replyDeleted = !empty($msg['reply_deleted_at']);
        $replyTo = [
            'id' => (int)$msg['reply_to_id'],
            'sender_id' => isset($msg['reply_sender_id']) ? (int)$msg['reply_sender_id'] : null,
            'sender_name' => $msg['reply_sender_name'] ?? 'User',
            'message_type' => $msg['reply_message_type'] ?? 'text',
            'content' => $replyDeleted ? null : ($msg['reply_content'] ?? null),
            'is_deleted' => $replyDeleted,
        ];
    }

    return [
        'id' => (int)$msg['id'],
        'conversation_id' => (int)$msg['conversation_id'],
        'sender_id' => (int)$msg['sender_id'],
        'sender_name' => $msg['sender_name'] ?? 'User',
        'sender_avatar' => $msg['sender_avatar'] ?? null,
        'message_type' => $msg['message_type'],
        'content' => $isDeleted ? null : $msg['content'],
        'file_url' => $isDeleted ? null : $msg['file_url'],
        'file_name' => $isDeleted ? null : $msg['file_name'],
        'file_size' => (!$isDeleted && $msg['file_size'] !== null) ? (int)$msg['file_size'] : null,
        'duration_sec' => (!$isDeleted && $msg['duration_sec'] !== null) ? (int)$msg['duration_sec'] : null,
        'reply_to_id' => !empty($msg['reply_to_id']) ? (int)$msg['reply_to_id'] : null,
        'reply_to' => $replyTo,
        'is_deleted' => $isDeleted,
        'deleted_at' => $msg['deleted_at'] ?? null,
        'created_at' => $msg['created_at'],
    ];
}

function nms_hydrate_conversation(PDO $pdo, array $conv, int $meId): array
{
    $convId = (int)$conv['id'];
    $mStmt = $pdo->prepare(
        'SELECT u.id, u.username, u.phone, u.avatar_url, u.last_seen_at,
                cm.role, COALESCE(cm.last_read_message_id, 0) AS last_read_message_id, cm.last_read_at
         FROM conversation_members cm
         JOIN users u ON u.id = cm.user_id
         WHERE cm.conversation_id = ?
         ORDER BY cm.joined_at ASC'
    );
    $mStmt->execute([$convId]);
    $members = $mStmt->fetchAll();

    $myLastReadId = 0;
    $peerLastReadId = 0;
    foreach ($members as &$m) {
        $m['id'] = (int)$m['id'];
        $m['last_read_message_id'] = (int)$m['last_read_message_id'];
        if ($m['id'] === $meId) {
            $myLastReadId = $m['last_read_message_id'];
        } else {
            if ($m['last_read_message_id'] > $peerLastReadId) {
                $peerLastReadId = $m['last_read_message_id'];
            }
        }
    }

    $unreadStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM messages
         WHERE conversation_id = ? AND id > ? AND sender_id != ? AND deleted_at IS NULL'
    );
    $unreadStmt->execute([$convId, $myLastReadId, $meId]);
    $unreadCount = (int)$unreadStmt->fetchColumn();

    $lastStmt = $pdo->prepare(
        'SELECT m.*, u.username AS sender_name, u.avatar_url AS sender_avatar
         FROM messages m
         JOIN users u ON u.id = m.sender_id
         WHERE m.conversation_id = ?
         ORDER BY m.id DESC
         LIMIT 1'
    );
    $lastStmt->execute([$convId]);
    $lastRow = $lastStmt->fetch() ?: null;
    $lastMsg = $lastRow ? nms_format_message($lastRow) : null;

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
        'unread_count' => $unreadCount,
        'my_last_read_id' => $myLastReadId,
        'peer_last_read_id' => $peerLastReadId,
        'last_message' => $lastMsg,
    ];
}

/* GET /api/conversations */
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
    $totalUnread = array_reduce($result, fn($acc, $c) => $acc + (int)$c['unread_count'], 0);
    Response::ok([
        'conversations' => $result,
        'total_unread' => $totalUnread,
    ]);
}

/* POST /api/conversations/direct */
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
        $convId = Database::writeWithRetry(function () use ($pdo, $me, $otherId): int {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO conversations (type, created_by) VALUES ('direct', ?)")
                ->execute([$me['id']]);
            $cid = (int)$pdo->lastInsertId();
            $insMem = $pdo->prepare("INSERT INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, 'member')");
            $insMem->execute([$cid, $me['id']]);
            $insMem->execute([$cid, $otherId]);
            $pdo->commit();
            return $cid;
        });

        $get = $pdo->prepare('SELECT * FROM conversations WHERE id = ?');
        $get->execute([$convId]);
        $conv = $get->fetch();
    }

    Response::ok(['conversation' => nms_hydrate_conversation($pdo, $conv, $me['id'])]);
}

/* POST /api/conversations/group */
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

/* POST /api/conversations/{id}/members */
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

/* POST /api/conversations/{id}/read — Mark conversation messages as read */
if ($method === 'POST' && is_numeric($action) && $subAction === 'read') {
    $convId = (int)$action;
    nms_assert_member($pdo, $convId, $me['id']);

    $maxMsgId = isset($input['message_id']) ? (int)$input['message_id'] : 0;
    if ($maxMsgId <= 0) {
        $q = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM messages WHERE conversation_id = ?');
        $q->execute([$convId]);
        $maxMsgId = (int)$q->fetchColumn();
    }

    if ($maxMsgId > 0) {
        $pdo->prepare(
            "UPDATE conversation_members
             SET last_read_message_id = CASE WHEN COALESCE(last_read_message_id, 0) < ? THEN ? ELSE last_read_message_id END,
                 last_read_at = datetime('now')
             WHERE conversation_id = ? AND user_id = ?"
        )->execute([$maxMsgId, $maxMsgId, $convId, $me['id']]);
    }

    Response::ok([
        'conversation_id' => $convId,
        'last_read_message_id' => $maxMsgId,
        'total_unread' => nms_total_unread($pdo, $me['id']),
    ]);
}

/* GET /api/conversations/{id}/messages */
if ($method === 'GET' && is_numeric($action) && $subAction === 'messages' && $thirdSeg === '') {
    $convId = (int)$action;
    $membership = nms_assert_member($pdo, $convId, $me['id']);
    $myLastReadId = $membership['last_read_message_id'];

    $afterId = max(0, (int)($_GET['after_id'] ?? 0));
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
    $markRead = (string)($_GET['mark_read'] ?? '1') !== '0';

    $baseSelect = 'SELECT m.*,
                          u.username AS sender_name, u.avatar_url AS sender_avatar,
                          rm.sender_id AS reply_sender_id, ru.username AS reply_sender_name,
                          rm.message_type AS reply_message_type, rm.content AS reply_content, rm.deleted_at AS reply_deleted_at
                   FROM messages m
                   JOIN users u ON u.id = m.sender_id
                   LEFT JOIN messages rm ON rm.id = m.reply_to_id
                   LEFT JOIN users ru ON ru.id = rm.sender_id';

    if ($afterId > 0) {
        $stmt = $pdo->prepare("{$baseSelect} WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id ASC LIMIT ?");
        $stmt->execute([$convId, $afterId, $limit]);
        $rows = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare("{$baseSelect} WHERE m.conversation_id = ? ORDER BY m.id DESC LIMIT ?");
        $stmt->execute([$convId, $limit]);
        $rows = array_reverse($stmt->fetchAll());
    }

    $messages = array_map('nms_format_message', $rows);

    // Only write to SQLite when there are actually unread messages above myLastReadId
    if ($markRead) {
        $latestStmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM messages WHERE conversation_id = ?');
        $latestStmt->execute([$convId]);
        $latestId = (int)$latestStmt->fetchColumn();
        if ($latestId > $myLastReadId) {
            try {
                Database::writeWithRetry(function () use ($pdo, $latestId, $convId, $me) {
                    $pdo->prepare(
                        "UPDATE conversation_members
                         SET last_read_message_id = CASE WHEN COALESCE(last_read_message_id, 0) < ? THEN ? ELSE last_read_message_id END,
                             last_read_at = datetime('now')
                         WHERE conversation_id = ? AND user_id = ?"
                    )->execute([$latestId, $latestId, $convId, $me['id']]);
                });
            } catch (Throwable $_) {}
        }
    }

    $delStmt = $pdo->prepare('SELECT id FROM messages WHERE conversation_id = ? AND deleted_at IS NOT NULL ORDER BY id DESC LIMIT 100');
    $delStmt->execute([$convId]);
    $deletedIds = array_map('intval', $delStmt->fetchAll(PDO::FETCH_COLUMN));

    Response::ok([
        'messages' => $messages,
        'peer_last_read_id' => nms_peer_last_read($pdo, $convId, $me['id']),
        'deleted_ids' => $deletedIds,
        'total_unread' => nms_total_unread($pdo, $me['id']),
    ]);
}

/* POST /api/conversations/{id}/messages (text, image, video, audio voice note, file, with optional reply_to_id) */
if ($method === 'POST' && is_numeric($action) && $subAction === 'messages' && $thirdSeg === '') {
    $convId = (int)$action;
    nms_assert_member($pdo, $convId, $me['id']);

    $content = trim((string)($input['content'] ?? $_POST['content'] ?? ''));
    $hintType = trim((string)($input['message_type'] ?? $_POST['message_type'] ?? ''));
    $durationSec = isset($input['duration_sec']) ? (int)$input['duration_sec'] : (isset($_POST['duration_sec']) ? (int)$_POST['duration_sec'] : null);
    if ($durationSec !== null && $durationSec <= 0) {
        $durationSec = null;
    }

    $replyToId = isset($input['reply_to_id']) ? (int)$input['reply_to_id'] : (isset($_POST['reply_to_id']) ? (int)$_POST['reply_to_id'] : 0);
    if ($replyToId > 0) {
        $rCheck = $pdo->prepare('SELECT id FROM messages WHERE id = ? AND conversation_id = ? LIMIT 1');
        $rCheck->execute([$replyToId, $convId]);
        if (!$rCheck->fetch()) {
            $replyToId = 0;
        }
    }

    $msgType = 'text';
    $fileUrl = null;
    $fileName = null;
    $fileSize = null;

    if (isset($_FILES['file']) && ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $uploaded = Upload::handle('file', 'chat', 'any', $hintType !== '' ? $hintType : null);
        $msgType = $uploaded['type']; // image | video | audio | file
        $fileUrl = $uploaded['url'];
        $fileName = $uploaded['name'];
        $fileSize = $uploaded['size'];
    }

    if ($content === '' && $fileUrl === null) {
        Response::error('Message must include text content or a file', 422);
    }

    $msgId = Database::writeWithRetry(function () use ($pdo, $convId, $me, $msgType, $content, $fileUrl, $fileName, $fileSize, $durationSec, $replyToId): int {
        $stmt = $pdo->prepare(
            'INSERT INTO messages (conversation_id, sender_id, message_type, content, file_url, file_name, file_size, duration_sec, reply_to_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $convId,
            $me['id'],
            $msgType,
            $content !== '' ? $content : null,
            $fileUrl,
            $fileName,
            $fileSize,
            $durationSec,
            $replyToId > 0 ? $replyToId : null,
        ]);
        $id = (int)$pdo->lastInsertId();

        // Advance sender's own read pointer
        $pdo->prepare(
            "UPDATE conversation_members
             SET last_read_message_id = CASE WHEN COALESCE(last_read_message_id, 0) < ? THEN ? ELSE last_read_message_id END,
                 last_read_at = datetime('now')
             WHERE conversation_id = ? AND user_id = ?"
        )->execute([$id, $id, $convId, $me['id']]);

        return $id;
    });

    $get = $pdo->prepare(
        'SELECT m.*,
                u.username AS sender_name, u.avatar_url AS sender_avatar,
                rm.sender_id AS reply_sender_id, ru.username AS reply_sender_name,
                rm.message_type AS reply_message_type, rm.content AS reply_content, rm.deleted_at AS reply_deleted_at
         FROM messages m
         JOIN users u ON u.id = m.sender_id
         LEFT JOIN messages rm ON rm.id = m.reply_to_id
         LEFT JOIN users ru ON ru.id = rm.sender_id
         WHERE m.id = ?'
    );
    $get->execute([$msgId]);
    $msg = nms_format_message($get->fetch());

    Response::ok(['message' => $msg], 201);
}

/* DELETE /api/conversations/{id}/messages/{msg_id} — Soft delete a message */
if ($method === 'DELETE' && is_numeric($action) && $subAction === 'messages' && is_numeric($thirdSeg)) {
    $convId = (int)$action;
    $msgId = (int)$thirdSeg;
    nms_assert_member($pdo, $convId, $me['id']);

    $check = $pdo->prepare('SELECT id, sender_id FROM messages WHERE id = ? AND conversation_id = ? LIMIT 1');
    $check->execute([$msgId, $convId]);
    $row = $check->fetch();
    if (!$row) {
        Response::error('Message not found', 404);
    }

    if ((int)$row['sender_id'] !== (int)$me['id'] && ($me['role'] ?? 'user') !== 'admin') {
        Response::error('Forbidden: you can only delete your own messages', 403);
    }

    $pdo->prepare(
        "UPDATE messages
         SET deleted_at = datetime('now'), content = NULL, file_url = NULL, file_name = NULL, file_size = NULL, duration_sec = NULL
         WHERE id = ?"
    )->execute([$msgId]);

    Response::ok(['deleted' => true, 'id' => $msgId, 'conversation_id' => $convId]);
}

Response::error('Chat endpoint not found', 404);
