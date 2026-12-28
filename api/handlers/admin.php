<?php
declare(strict_types=1);

$me = Auth::requireAuth();
if (($me['role'] ?? 'user') !== 'admin') {
    Response::error('Forbidden: Admin access required', 403);
}

$action = $segments[1] ?? 'overview';
$subId = $segments[2] ?? '';
$subAction = $segments[3] ?? '';
$pdo = Database::pdo();
$input = nms_input();

function nms_admin_log(PDO $pdo, int $adminId, string $action, ?string $targetType = null, ?int $targetId = null, string $details = ''): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO admin_logs (admin_id, action, target_type, target_id, details) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$adminId, $action, $targetType, $targetId, $details]);
}

function nms_admin_fetch_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) {
        Response::error('User not found', 404);
    }
    return $user;
}

function nms_admin_guard_target(array $target, array $me): void
{
    if ((int)$target['id'] === (int)$me['id']) {
        Response::error('You cannot perform this action on your own account', 400);
    }
    if (($target['phone'] ?? '') === Database::MAIN_ADMIN_PHONE) {
        Response::error('Main admin account is protected', 403);
    }
}

function nms_admin_fetch_groups(PDO $pdo): array
{
    $groups = $pdo->query(
        "SELECT c.id, c.title, c.avatar_url, c.created_by, c.created_at,
                u.username AS creator_name,
                (SELECT COUNT(*) FROM conversation_members cm WHERE cm.conversation_id = c.id) AS member_count,
                (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id) AS message_count
         FROM conversations c
         LEFT JOIN users u ON u.id = c.created_by
         WHERE c.type = 'group'
         ORDER BY c.id DESC"
    )->fetchAll();

    $memStmt = $pdo->prepare(
        'SELECT u.id, u.username, u.phone, u.role AS user_role, u.is_banned, cm.role AS group_role, cm.joined_at
         FROM conversation_members cm
         JOIN users u ON u.id = cm.user_id
         WHERE cm.conversation_id = ?
         ORDER BY cm.role ASC, u.username ASC'
    );

    foreach ($groups as &$g) {
        $g['id'] = (int)$g['id'];
        $g['created_by'] = (int)$g['created_by'];
        $g['member_count'] = (int)$g['member_count'];
        $g['message_count'] = (int)$g['message_count'];
        $memStmt->execute([$g['id']]);
        $members = $memStmt->fetchAll();
        foreach ($members as &$m) {
            $m['id'] = (int)$m['id'];
            $m['is_banned'] = (int)$m['is_banned'] === 1;
        }
        $g['members'] = $members;
    }

    return $groups;
}

/* ===========================
   GET /api/admin/overview
   =========================== */
if ($method === 'GET' && $action === 'overview') {
    $q = trim((string)($_GET['q'] ?? ''));
    $filter = (string)($_GET['filter'] ?? 'all');

    $stats = [
        'total_users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'online_users' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE last_seen_at >= datetime('now', '-5 minutes') AND is_banned = 0")->fetchColumn(),
        'banned_users' => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_banned = 1')->fetchColumn(),
        'admin_users' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn(),
        'active_sessions' => (int)$pdo->query("SELECT COUNT(*) FROM auth_tokens WHERE expires_at > datetime('now')")->fetchColumn(),
        'posts' => (int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
        'active_stories' => (int)$pdo->query("SELECT COUNT(*) FROM stories WHERE expires_at > datetime('now')")->fetchColumn(),
        'groups' => (int)$pdo->query("SELECT COUNT(*) FROM conversations WHERE type = 'group'")->fetchColumn(),
        'direct_chats' => (int)$pdo->query("SELECT COUNT(*) FROM conversations WHERE type = 'direct'")->fetchColumn(),
        'messages' => (int)$pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn(),
        'calls' => (int)$pdo->query('SELECT COUNT(*) FROM calls')->fetchColumn(),
        'db_size_bytes' => file_exists(NMS_DB_PATH) ? (int)filesize(NMS_DB_PATH) : 0,
    ];

    $where = ['1=1'];
    $params = [];
    if ($q !== '') {
        $where[] = '(u.username LIKE ? OR u.phone LIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
    if ($filter === 'banned') {
        $where[] = 'u.is_banned = 1';
    } elseif ($filter === 'active') {
        $where[] = 'u.is_banned = 0';
    } elseif ($filter === 'admin') {
        $where[] = "u.role = 'admin'";
    }

    $userSql = "SELECT u.*,
                       (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id) AS post_count,
                       (SELECT COUNT(*) FROM friendships f WHERE f.status = 'accepted' AND (f.requester_id = u.id OR f.addressee_id = u.id)) AS friend_count,
                       (SELECT COUNT(*) FROM auth_tokens t WHERE t.user_id = u.id AND t.expires_at > datetime('now')) AS session_count,
                       (CASE WHEN u.last_seen_at >= datetime('now', '-5 minutes') AND u.is_banned = 0 THEN 1 ELSE 0 END) AS is_online
                FROM users u
                WHERE " . implode(' AND ', $where) . "
                ORDER BY (CASE WHEN u.phone = ? THEN 0 ELSE 1 END), u.id DESC
                LIMIT 300";
    $params[] = Database::MAIN_ADMIN_PHONE;

    $uStmt = $pdo->prepare($userSql);
    $uStmt->execute($params);
    $users = [];
    foreach ($uStmt->fetchAll() as $row) {
        $u = Auth::publicUser($row);
        $u['post_count'] = (int)$row['post_count'];
        $u['friend_count'] = (int)$row['friend_count'];
        $u['session_count'] = (int)$row['session_count'];
        $u['is_online'] = (int)$row['is_online'] === 1;
        $users[] = $u;
    }

    $groups = nms_admin_fetch_groups($pdo);

    $recentPosts = $pdo->query(
        'SELECT p.id, p.user_id, p.content, p.image_url, p.created_at, u.username, u.phone
         FROM posts p
         JOIN users u ON u.id = p.user_id
         ORDER BY p.id DESC
         LIMIT 30'
    )->fetchAll();
    foreach ($recentPosts as &$p) {
        $p['id'] = (int)$p['id'];
        $p['user_id'] = (int)$p['user_id'];
    }

    $recentStories = $pdo->query(
        "SELECT s.id, s.user_id, s.media_url, s.media_type, s.caption, s.expires_at, s.created_at,
                u.username, u.phone,
                (SELECT COUNT(*) FROM story_views sv WHERE sv.story_id = s.id) AS view_count
         FROM stories s
         JOIN users u ON u.id = s.user_id
         WHERE s.expires_at > datetime('now')
         ORDER BY s.id DESC
         LIMIT 30"
    )->fetchAll();
    foreach ($recentStories as &$s) {
        $s['id'] = (int)$s['id'];
        $s['user_id'] = (int)$s['user_id'];
        $s['view_count'] = (int)$s['view_count'];
    }

    $recentCalls = $pdo->query(
        'SELECT c.id, c.conversation_id, c.caller_id, c.call_type, c.status, c.started_at, c.ended_at,
                u.username AS caller_name, u.phone AS caller_phone,
                conv.type AS conv_type, conv.title AS conv_title
         FROM calls c
         JOIN users u ON u.id = c.caller_id
         JOIN conversations conv ON conv.id = c.conversation_id
         ORDER BY c.id DESC
         LIMIT 25'
    )->fetchAll();
    foreach ($recentCalls as &$c) {
        $c['id'] = (int)$c['id'];
        $c['conversation_id'] = (int)$c['conversation_id'];
        $c['caller_id'] = (int)$c['caller_id'];
    }

    $logs = $pdo->query(
        'SELECT l.id, l.admin_id, l.action, l.target_type, l.target_id, l.details, l.created_at,
                u.username AS admin_name
         FROM admin_logs l
         JOIN users u ON u.id = l.admin_id
         ORDER BY l.id DESC
         LIMIT 40'
    )->fetchAll();
    foreach ($logs as &$l) {
        $l['id'] = (int)$l['id'];
        $l['admin_id'] = (int)$l['admin_id'];
        $l['target_id'] = $l['target_id'] !== null ? (int)$l['target_id'] : null;
    }

    $allActiveUsers = $pdo->query(
        'SELECT id, username, phone, role FROM users WHERE is_banned = 0 ORDER BY username ASC LIMIT 500'
    )->fetchAll();
    foreach ($allActiveUsers as &$au) {
        $au['id'] = (int)$au['id'];
        $au['is_admin'] = ($au['role'] ?? 'user') === 'admin';
    }

    Response::ok([
        'stats' => $stats,
        'users' => $users,
        'all_active_users' => $allActiveUsers,
        'groups' => $groups,
        'recent_posts' => $recentPosts,
        'recent_stories' => $recentStories,
        'recent_calls' => $recentCalls,
        'logs' => $logs,
    ]);
}

/* ===========================
   USERS MANAGEMENT
   =========================== */
if ($action === 'users') {
    // POST /api/admin/users — Create user directly
    if ($method === 'POST' && $subId === '') {
        $username = trim((string)($input['username'] ?? ''));
        $phone = Auth::normalizePhone((string)($input['phone'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $role = (string)($input['role'] ?? 'user');

        if ($username === '' || $phone === '' || strlen($password) < 6) {
            Response::error('username, phone, and password (min 6 chars) are required', 422);
        }
        if (!in_array($role, ['user', 'admin'], true)) {
            $role = 'user';
        }

        $exists = $pdo->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
        $exists->execute([$phone]);
        if ($exists->fetch()) {
            Response::error('Phone number is already registered', 409);
        }

        $pdo->prepare('INSERT INTO users (username, phone, password_hash, role) VALUES (?, ?, ?, ?)')
            ->execute([$username, $phone, password_hash($password, PASSWORD_DEFAULT), $role]);
        $newId = (int)$pdo->lastInsertId();

        nms_admin_log($pdo, $me['id'], 'create_user', 'user', $newId, "Created {$username} ({$phone}) as {$role}");
        $created = nms_admin_fetch_user($pdo, $newId);
        Response::ok(['user' => Auth::publicUser($created)], 201);
    }

    if (is_numeric($subId)) {
        $targetId = (int)$subId;
        $target = nms_admin_fetch_user($pdo, $targetId);

        // POST /api/admin/users/{id}/ban
        if ($method === 'POST' && $subAction === 'ban') {
            nms_admin_guard_target($target, $me);
            $reason = trim((string)($input['reason'] ?? 'Violation of rules'));
            $pdo->prepare("UPDATE users SET is_banned = 1, ban_reason = ?, banned_at = datetime('now') WHERE id = ?")
                ->execute([$reason, $targetId]);
            // Immediately revoke all sessions
            $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$targetId]);

            nms_admin_log($pdo, $me['id'], 'ban_user', 'user', $targetId, "Banned {$target['username']} ({$target['phone']}): {$reason}");
            Response::ok(['banned' => true, 'user_id' => $targetId, 'reason' => $reason]);
        }

        // POST /api/admin/users/{id}/unban
        if ($method === 'POST' && $subAction === 'unban') {
            $pdo->prepare('UPDATE users SET is_banned = 0, ban_reason = NULL, banned_at = NULL WHERE id = ?')
                ->execute([$targetId]);
            nms_admin_log($pdo, $me['id'], 'unban_user', 'user', $targetId, "Unbanned {$target['username']} ({$target['phone']})");
            Response::ok(['unbanned' => true, 'user_id' => $targetId]);
        }

        // POST /api/admin/users/{id}/kick — Force logout all active sessions
        if ($method === 'POST' && $subAction === 'kick') {
            nms_admin_guard_target($target, $me);
            $stmt = $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?');
            $stmt->execute([$targetId]);
            $revoked = $stmt->rowCount();

            nms_admin_log($pdo, $me['id'], 'kick_user', 'user', $targetId, "Kicked {$target['username']} ({$target['phone']}) — {$revoked} session(s) revoked");
            Response::ok(['kicked' => true, 'user_id' => $targetId, 'sessions_revoked' => $revoked]);
        }

        // POST /api/admin/users/{id}/role — Promote / Demote
        if ($method === 'POST' && $subAction === 'role') {
            nms_admin_guard_target($target, $me);
            $newRole = (string)($input['role'] ?? '');
            if (!in_array($newRole, ['admin', 'user'], true)) {
                Response::error('role must be admin or user', 422);
            }
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $targetId]);
            nms_admin_log($pdo, $me['id'], 'change_role', 'user', $targetId, "Set {$target['username']} role to {$newRole}");
            Response::ok(['user_id' => $targetId, 'role' => $newRole]);
        }

        // POST /api/admin/users/{id}/reset-password
        if ($method === 'POST' && $subAction === 'reset-password') {
            if (($target['phone'] ?? '') === Database::MAIN_ADMIN_PHONE && (int)$target['id'] !== (int)$me['id']) {
                Response::error('Main admin password cannot be reset by another admin', 403);
            }
            $newPassword = (string)($input['new_password'] ?? '');
            if (strlen($newPassword) < 6) {
                Response::error('new_password must be at least 6 characters', 422);
            }
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $targetId]);
            $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?')->execute([$targetId]);

            nms_admin_log($pdo, $me['id'], 'reset_password', 'user', $targetId, "Reset password for {$target['username']} ({$target['phone']})");
            Response::ok(['reset' => true, 'user_id' => $targetId]);
        }

        // DELETE /api/admin/users/{id}
        if ($method === 'DELETE' && $subAction === '') {
            nms_admin_guard_target($target, $me);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
            nms_admin_log($pdo, $me['id'], 'delete_user', 'user', $targetId, "Deleted user {$target['username']} ({$target['phone']})");
            Response::ok(['deleted' => true, 'user_id' => $targetId]);
        }
    }
}

/* ===========================
   GROUPS MANAGEMENT
   =========================== */
if ($action === 'groups') {
    // GET /api/admin/groups
    if ($method === 'GET' && $subId === '') {
        Response::ok(['groups' => nms_admin_fetch_groups($pdo)]);
    }

    // POST /api/admin/groups — Create group with any users
    if ($method === 'POST' && $subId === '') {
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

        $ins = $pdo->prepare('INSERT OR IGNORE INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, ?)');
        $ins->execute([$convId, $me['id'], 'admin']);
        foreach ($uniqueIds as $uid) {
            $ins->execute([$convId, $uid, 'member']);
        }
        $pdo->commit();

        nms_admin_log($pdo, $me['id'], 'create_group', 'group', $convId, "Created group '{$title}' with " . (count($uniqueIds) + 1) . ' member(s)');
        Response::ok(['group_id' => $convId, 'title' => $title], 201);
    }

    if (is_numeric($subId)) {
        $groupId = (int)$subId;
        $gStmt = $pdo->prepare("SELECT * FROM conversations WHERE id = ? AND type = 'group' LIMIT 1");
        $gStmt->execute([$groupId]);
        $group = $gStmt->fetch();
        if (!$group) {
            Response::error('Group not found', 404);
        }

        // POST /api/admin/groups/{id}/members — add or kick member
        if ($method === 'POST' && $subAction === 'members') {
            $memAction = (string)($input['action'] ?? '');
            $targetUserId = (int)($input['user_id'] ?? 0);
            if ($targetUserId <= 0 || !in_array($memAction, ['add', 'kick', 'remove'], true)) {
                Response::error('user_id and action (add|kick) are required', 422);
            }

            $targetUser = nms_admin_fetch_user($pdo, $targetUserId);
            if ($memAction === 'add') {
                $pdo->prepare("INSERT OR IGNORE INTO conversation_members (conversation_id, user_id, role) VALUES (?, ?, 'member')")
                    ->execute([$groupId, $targetUserId]);
                nms_admin_log($pdo, $me['id'], 'group_add_member', 'group', $groupId, "Added {$targetUser['username']} to '{$group['title']}'");
                Response::ok(['added' => true, 'group_id' => $groupId, 'user_id' => $targetUserId]);
            } else {
                $pdo->prepare('DELETE FROM conversation_members WHERE conversation_id = ? AND user_id = ?')
                    ->execute([$groupId, $targetUserId]);
                nms_admin_log($pdo, $me['id'], 'group_kick_member', 'group', $groupId, "Kicked {$targetUser['username']} from '{$group['title']}'");
                Response::ok(['kicked' => true, 'group_id' => $groupId, 'user_id' => $targetUserId]);
            }
        }

        // DELETE /api/admin/groups/{id}
        if ($method === 'DELETE' && $subAction === '') {
            $pdo->prepare('DELETE FROM conversations WHERE id = ?')->execute([$groupId]);
            nms_admin_log($pdo, $me['id'], 'delete_group', 'group', $groupId, "Deleted group '{$group['title']}'");
            Response::ok(['deleted' => true, 'group_id' => $groupId]);
        }
    }
}

/* ===========================
   CONTENT MODERATION
   =========================== */
if ($action === 'posts' && $method === 'DELETE' && is_numeric($subId)) {
    $postId = (int)$subId;
    $stmt = $pdo->prepare('DELETE FROM posts WHERE id = ?');
    $stmt->execute([$postId]);
    if ($stmt->rowCount() === 0) {
        Response::error('Post not found', 404);
    }
    nms_admin_log($pdo, $me['id'], 'delete_post', 'post', $postId, "Deleted post #{$postId}");
    Response::ok(['deleted' => true, 'id' => $postId]);
}

if ($action === 'stories' && $method === 'DELETE' && is_numeric($subId)) {
    $storyId = (int)$subId;
    $stmt = $pdo->prepare('DELETE FROM stories WHERE id = ?');
    $stmt->execute([$storyId]);
    if ($stmt->rowCount() === 0) {
        Response::error('Story not found', 404);
    }
    nms_admin_log($pdo, $me['id'], 'delete_story', 'story', $storyId, "Deleted story #{$storyId}");
    Response::ok(['deleted' => true, 'id' => $storyId]);
}

/* ===========================
   BROADCAST / ANNOUNCEMENT
   =========================== */
if ($action === 'broadcast' && $method === 'POST') {
    $mode = (string)($input['mode'] ?? 'groups');
    $content = trim((string)($input['content'] ?? ''));
    if ($content === '') {
        Response::error('content is required', 422);
    }

    $sentCount = 0;
    if ($mode === 'groups') {
        $groupIds = $pdo->query("SELECT id FROM conversations WHERE type = 'group'")->fetchAll(PDO::FETCH_COLUMN);
        $ins = $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, message_type, content) VALUES (?, ?, 'text', ?)");
        foreach ($groupIds as $gid) {
            $ins->execute([(int)$gid, $me['id'], "[Announcement] " . $content]);
            $sentCount++;
        }
    } elseif ($mode === 'post') {
        $pdo->prepare('INSERT INTO posts (user_id, content) VALUES (?, ?)')
            ->execute([$me['id'], "[Admin Announcement]\n" . $content]);
        $sentCount = 1;
    } else {
        Response::error('mode must be groups or post', 422);
    }

    nms_admin_log($pdo, $me['id'], 'broadcast', $mode, null, "Sent broadcast ({$mode}) to {$sentCount} target(s)");
    Response::ok(['sent' => $sentCount, 'mode' => $mode], 201);
}

Response::error('Admin endpoint not found', 404);
