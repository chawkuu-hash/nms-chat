<?php
declare(strict_types=1);

$me = Auth::requireAuth();
$action = $segments[1] ?? '';
$subAction = $segments[2] ?? '';
$pdo = Database::pdo();
$input = nms_input();

if ($method === 'GET' && $action === 'config') {
    Response::ok(['ice_servers' => NMS_ICE_SERVERS]);
}

if ($method === 'POST' && $action === 'start') {
    $convId = (int)($input['conversation_id'] ?? 0);
    $callType = (string)($input['call_type'] ?? 'voice');

    if ($convId <= 0 || !in_array($callType, ['voice', 'video'], true)) {
        Response::error('conversation_id and call_type (voice|video) are required', 422);
    }

    $mem = $pdo->prepare('SELECT 1 FROM conversation_members WHERE conversation_id = ? AND user_id = ? LIMIT 1');
    $mem->execute([$convId, $me['id']]);
    if (!$mem->fetch()) {
        Response::error('Forbidden: not a member of this conversation', 403);
    }

    // Close any stale ringing calls in this conversation
    $pdo->prepare("UPDATE calls SET status = 'missed', ended_at = datetime('now') WHERE conversation_id = ? AND status = 'ringing'")
        ->execute([$convId]);

    $stmt = $pdo->prepare(
        "INSERT INTO calls (conversation_id, caller_id, call_type, status) VALUES (?, ?, ?, 'ringing')"
    );
    $stmt->execute([$convId, $me['id'], $callType]);
    $callId = (int)$pdo->lastInsertId();

    $get = $pdo->prepare(
        'SELECT c.*, u.username AS caller_name, u.avatar_url AS caller_avatar
         FROM calls c
         JOIN users u ON u.id = c.caller_id
         WHERE c.id = ?'
    );
    $get->execute([$callId]);
    $call = $get->fetch();
    $call['id'] = (int)$call['id'];
    $call['conversation_id'] = (int)$call['conversation_id'];
    $call['caller_id'] = (int)$call['caller_id'];

    Response::ok(['call' => $call, 'ice_servers' => NMS_ICE_SERVERS], 201);
}

if ($method === 'GET' && $action === 'incoming') {
    $stmt = $pdo->prepare(
        "SELECT c.*, u.username AS caller_name, u.avatar_url AS caller_avatar, conv.type AS conversation_type, conv.title AS conversation_title
         FROM calls c
         JOIN conversation_members cm ON cm.conversation_id = c.conversation_id AND cm.user_id = ?
         JOIN users u ON u.id = c.caller_id
         JOIN conversations conv ON conv.id = c.conversation_id
         WHERE c.status = 'ringing'
           AND c.caller_id != ?
           AND c.started_at >= datetime('now', '-90 seconds')
         ORDER BY c.id DESC
         LIMIT 5"
    );
    $stmt->execute([$me['id'], $me['id']]);
    $calls = $stmt->fetchAll();
    foreach ($calls as &$c) {
        $c['id'] = (int)$c['id'];
        $c['conversation_id'] = (int)$c['conversation_id'];
        $c['caller_id'] = (int)$c['caller_id'];
    }
    Response::ok(['calls' => $calls]);
}

if ($method === 'GET' && is_numeric($action) && $subAction === '') {
    $callId = (int)$action;
    $stmt = $pdo->prepare(
        'SELECT c.*, u.username AS caller_name, u.avatar_url AS caller_avatar
         FROM calls c
         JOIN conversation_members cm ON cm.conversation_id = c.conversation_id AND cm.user_id = ?
         JOIN users u ON u.id = c.caller_id
         WHERE c.id = ?
         LIMIT 1'
    );
    $stmt->execute([$me['id'], $callId]);
    $call = $stmt->fetch();
    if (!$call) {
        Response::error('Call not found', 404);
    }
    $call['id'] = (int)$call['id'];
    $call['conversation_id'] = (int)$call['conversation_id'];
    $call['caller_id'] = (int)$call['caller_id'];
    Response::ok(['call' => $call]);
}

if ($method === 'POST' && is_numeric($action) && $subAction === 'signal') {
    $callId = (int)$action;
    $signalType = (string)($input['signal_type'] ?? '');
    $payload = $input['payload'] ?? null;
    $targetId = isset($input['target_id']) ? (int)$input['target_id'] : null;

    if (!in_array($signalType, ['offer', 'answer', 'ice'], true) || $payload === null) {
        Response::error('signal_type (offer|answer|ice) and payload are required', 422);
    }

    // Verify user is in call's conversation
    $check = $pdo->prepare(
        'SELECT c.id FROM calls c
         JOIN conversation_members cm ON cm.conversation_id = c.conversation_id AND cm.user_id = ?
         WHERE c.id = ? LIMIT 1'
    );
    $check->execute([$me['id'], $callId]);
    if (!$check->fetch()) {
        Response::error('Call not found or forbidden', 404);
    }

    $payloadJson = is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE);
    $stmt = $pdo->prepare(
        'INSERT INTO call_signals (call_id, sender_id, target_id, signal_type, payload) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$callId, $me['id'], $targetId, $signalType, $payloadJson]);

    Response::ok(['signal_id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'GET' && is_numeric($action) && $subAction === 'signals') {
    $callId = (int)$action;
    $afterId = max(0, (int)($_GET['after_id'] ?? 0));

    $check = $pdo->prepare(
        'SELECT c.id FROM calls c
         JOIN conversation_members cm ON cm.conversation_id = c.conversation_id AND cm.user_id = ?
         WHERE c.id = ? LIMIT 1'
    );
    $check->execute([$me['id'], $callId]);
    if (!$check->fetch()) {
        Response::error('Call not found or forbidden', 404);
    }

    $stmt = $pdo->prepare(
        'SELECT id, call_id, sender_id, target_id, signal_type, payload, created_at
         FROM call_signals
         WHERE call_id = ? AND id > ? AND sender_id != ? AND (target_id IS NULL OR target_id = ?)
         ORDER BY id ASC'
    );
    $stmt->execute([$callId, $afterId, $me['id'], $me['id']]);
    $signals = $stmt->fetchAll();

    foreach ($signals as &$sig) {
        $sig['id'] = (int)$sig['id'];
        $sig['call_id'] = (int)$sig['call_id'];
        $sig['sender_id'] = (int)$sig['sender_id'];
        $sig['target_id'] = $sig['target_id'] !== null ? (int)$sig['target_id'] : null;
        $decoded = json_decode($sig['payload'], true);
        if ($decoded !== null) {
            $sig['payload'] = $decoded;
        }
    }

    Response::ok(['signals' => $signals]);
}

if ($method === 'POST' && is_numeric($action) && $subAction === 'status') {
    $callId = (int)$action;
    $status = (string)($input['status'] ?? '');
    if (!in_array($status, ['active', 'rejected', 'ended', 'missed'], true)) {
        Response::error('Invalid call status', 422);
    }

    $check = $pdo->prepare(
        'SELECT c.id FROM calls c
         JOIN conversation_members cm ON cm.conversation_id = c.conversation_id AND cm.user_id = ?
         WHERE c.id = ? LIMIT 1'
    );
    $check->execute([$me['id'], $callId]);
    if (!$check->fetch()) {
        Response::error('Call not found or forbidden', 404);
    }

    if ($status === 'active') {
        $pdo->prepare("UPDATE calls SET status = 'active' WHERE id = ?")->execute([$callId]);
    } else {
        $pdo->prepare("UPDATE calls SET status = ?, ended_at = datetime('now') WHERE id = ?")->execute([$status, $callId]);
    }

    Response::ok(['call_id' => $callId, 'status' => $status]);
}

Response::error('Calls endpoint not found', 404);
