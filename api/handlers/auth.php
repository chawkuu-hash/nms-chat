<?php
declare(strict_types=1);

$action = $segments[1] ?? '';
$pdo = Database::pdo();
$input = nms_input();

if ($method === 'POST' && $action === 'register') {
    $username = trim((string)($input['username'] ?? ''));
    $phone = Auth::normalizePhone((string)($input['phone'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $deviceName = isset($input['device_name']) ? trim((string)$input['device_name']) : null;
    $fcmToken = isset($input['fcm_token']) ? trim((string)$input['fcm_token']) : null;

    if ($username === '' || $phone === '' || $password === '') {
        Response::error('username, phone, and password are required', 422);
    }
    if (mb_strlen($username) > 60) {
        Response::error('username must be 60 characters or fewer', 422);
    }
    if (strlen($phone) < 6 || strlen($phone) > 20) {
        Response::error('Invalid phone number', 422);
    }
    if (strlen($password) < 6) {
        Response::error('password must be at least 6 characters', 422);
    }

    $exists = $pdo->prepare('SELECT id FROM users WHERE phone = ? LIMIT 1');
    $exists->execute([$phone]);
    if ($exists->fetch()) {
        Response::error('Phone number is already registered', 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO users (username, phone, password_hash) VALUES (?, ?, ?)');
    $stmt->execute([$username, $phone, $hash]);
    $userId = (int)$pdo->lastInsertId();

    $token = Auth::createToken($userId, $deviceName, $fcmToken);

    $userStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $userStmt->execute([$userId]);
    $user = $userStmt->fetch();

    Response::ok([
        'token' => $token,
        'user' => Auth::publicUser($user),
    ], 201);
}

if ($method === 'POST' && $action === 'login') {
    $phone = Auth::normalizePhone((string)($input['phone'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $deviceName = isset($input['device_name']) ? trim((string)$input['device_name']) : null;
    $fcmToken = isset($input['fcm_token']) ? trim((string)$input['fcm_token']) : null;

    if ($phone === '' || $password === '') {
        Response::error('phone and password are required', 422);
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE phone = ? LIMIT 1');
    $stmt->execute([$phone]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        Response::error('Invalid phone number or password', 401);
    }

    if ((int)($user['is_banned'] ?? 0) === 1) {
        $reason = trim((string)($user['ban_reason'] ?? ''));
        Response::error('Your account has been banned' . ($reason !== '' ? ': ' . $reason : ''), 403);
    }

    $token = Auth::createToken((int)$user['id'], $deviceName, $fcmToken);
    Response::ok([
        'token' => $token,
        'user' => Auth::publicUser($user),
    ]);
}

if ($method === 'POST' && $action === 'logout') {
    $me = Auth::requireAuth();
    $token = Auth::getBearerToken();
    if ($token !== null) {
        $pdo->prepare('DELETE FROM auth_tokens WHERE token_hash = ?')
            ->execute([hash('sha256', $token)]);
    }
    Response::ok(['logged_out' => true, 'user_id' => $me['id']]);
}

if ($method === 'GET' && $action === 'me') {
    $me = Auth::requireAuth();
    Response::ok(['user' => Auth::publicUser($me)]);
}

if ($method === 'POST' && $action === 'fcm') {
    Auth::requireAuth();
    $fcmToken = trim((string)($input['fcm_token'] ?? ''));
    $token = Auth::getBearerToken();
    if ($token !== null && $fcmToken !== '') {
        $pdo->prepare('UPDATE auth_tokens SET fcm_token = ? WHERE token_hash = ?')
            ->execute([$fcmToken, hash('sha256', $token)]);
    }
    Response::ok(['updated' => true]);
}

if ($method === 'POST' && $action === 'change-password') {
    $me = Auth::requireAuth();
    $currentPassword = (string)($input['current_password'] ?? '');
    $newPassword = (string)($input['new_password'] ?? '');

    if ($currentPassword === '' || strlen($newPassword) < 6) {
        Response::error('current_password and new_password (min 6 chars) are required', 422);
    }

    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$me['id']]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
        Response::error('Current password is incorrect', 401);
    }

    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($newPassword, PASSWORD_DEFAULT), $me['id']]);
    Response::ok(['changed' => true]);
}

Response::error('Auth endpoint not found', 404);
