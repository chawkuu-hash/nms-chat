<?php
declare(strict_types=1);

final class Auth
{
    public static function normalizePhone(string $phone): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', trim($phone));
        return $cleaned ?? '';
    }

    public static function createToken(int $userId, ?string $deviceName = null, ?string $fcmToken = null): string
    {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 60 * 60 * 24 * 90); // 90 days

        $stmt = Database::pdo()->prepare(
            'INSERT INTO auth_tokens (user_id, token_hash, device_name, fcm_token, expires_at) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $tokenHash, $deviceName, $fcmToken, $expiresAt]);

        return $rawToken;
    }

    public static function getBearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($header === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            foreach ($headers as $k => $v) {
                if (strcasecmp($k, 'Authorization') === 0) {
                    $header = $v;
                    break;
                }
            }
        }

        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($header), $m)) {
            return $m[1];
        }
        return null;
    }

    public static function authenticate(): ?array
    {
        $token = self::getBearerToken();
        if ($token === null) {
            return null;
        }

        $tokenHash = hash('sha256', $token);
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT u.id, u.username, u.phone, u.role, u.is_banned, u.ban_reason, u.banned_at,
                    u.avatar_url, u.bio, u.last_seen_at, u.created_at
             FROM auth_tokens t
             JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.expires_at > datetime('now')
             LIMIT 1"
        );
        $stmt->execute([$tokenHash]);
        $user = $stmt->fetch();

        if (!$user) {
            return null;
        }

        if ((int)($user['is_banned'] ?? 0) === 1) {
            $reason = trim((string)($user['ban_reason'] ?? ''));
            Response::error('Account is banned' . ($reason !== '' ? ': ' . $reason : ''), 403);
        }

        // Throttle last_seen_at writes to at most once every 60 seconds to avoid SQLite write locks during polling
        $lastSeenTs = !empty($user['last_seen_at']) ? strtotime($user['last_seen_at'] . ' UTC') : 0;
        if (!$lastSeenTs || (time() - $lastSeenTs) >= 60) {
            try {
                $pdo->prepare("UPDATE users SET last_seen_at = datetime('now') WHERE id = ?")
                    ->execute([$user['id']]);
                $user['last_seen_at'] = gmdate('Y-m-d H:i:s');
            } catch (Throwable $_) {
                // Non-critical presence update; never block user requests if DB is momentarily busy
            }
        }

        $user['id'] = (int)$user['id'];
        $user['is_banned'] = false;
        return $user;
    }

    public static function requireAuth(): array
    {
        $user = self::authenticate();
        if ($user === null) {
            Response::error('Unauthorized', 401);
        }
        return $user;
    }

    public static function publicUser(array $u): array
    {
        $role = $u['role'] ?? 'user';
        $isBanned = (int)($u['is_banned'] ?? 0) === 1;
        return [
            'id' => (int)$u['id'],
            'username' => $u['username'],
            'phone' => $u['phone'],
            'role' => $role,
            'is_admin' => $role === 'admin',
            'is_main_admin' => ($u['phone'] ?? '') === Database::MAIN_ADMIN_PHONE,
            'is_banned' => $isBanned,
            'ban_reason' => $u['ban_reason'] ?? null,
            'banned_at' => $u['banned_at'] ?? null,
            'avatar_url' => $u['avatar_url'] ?? null,
            'bio' => $u['bio'] ?? '',
            'last_seen_at' => $u['last_seen_at'] ?? null,
            'created_at' => $u['created_at'] ?? null,
        ];
    }
}
