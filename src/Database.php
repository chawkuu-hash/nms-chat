<?php
declare(strict_types=1);

final class Database
{
    public const MAIN_ADMIN_PHONE = '09968987800';
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $dir = dirname(NMS_DB_PATH);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $pdo = new PDO('sqlite:' . NMS_DB_PATH, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 15,
        ]);

        // Enable WAL mode, normal sync, and 15s busy timeout for concurrent chat/call polling
        $pdo->exec('PRAGMA busy_timeout = 15000;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
        $pdo->exec('PRAGMA foreign_keys = ON;');

        self::$pdo = $pdo;
        return self::$pdo;
    }

    public static function writeWithRetry(callable $fn, int $maxAttempts = 4)
    {
        $attempt = 0;
        while (true) {
            try {
                return $fn();
            } catch (PDOException $e) {
                $attempt++;
                $msg = strtolower($e->getMessage());
                $isLocked = strpos($msg, 'database is locked') !== false || strpos($msg, 'database table is locked') !== false;
                if (!$isLocked || $attempt >= $maxAttempts) {
                    throw $e;
                }
                if (self::$pdo !== null && self::$pdo->inTransaction()) {
                    try { self::$pdo->rollBack(); } catch (Throwable $_) {}
                }
                usleep(random_int(60000, 180000) * $attempt);
            }
        }
    }

    public static function migrate(): void
    {
        $pdo = self::pdo();

        $schema = <<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL,
    phone TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'user')),
    is_banned INTEGER NOT NULL DEFAULT 0,
    ban_reason TEXT DEFAULT NULL,
    banned_at TEXT DEFAULT NULL,
    avatar_url TEXT DEFAULT NULL,
    bio TEXT DEFAULT '',
    last_seen_at TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS auth_tokens (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    device_name TEXT DEFAULT NULL,
    fcm_token TEXT DEFAULT NULL,
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS friendships (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    requester_id INTEGER NOT NULL,
    addressee_id INTEGER NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('pending', 'accepted', 'rejected')),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (requester_id, addressee_id),
    FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (addressee_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    content TEXT DEFAULT NULL,
    image_url TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS post_likes (
    post_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (post_id, user_id),
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS post_comments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    content TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS stories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    media_url TEXT DEFAULT NULL,
    media_type TEXT NOT NULL CHECK (media_type IN ('image', 'video', 'text')),
    caption TEXT DEFAULT '',
    expires_at TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS story_views (
    story_id INTEGER NOT NULL,
    viewer_id INTEGER NOT NULL,
    viewed_at TEXT NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (story_id, viewer_id),
    FOREIGN KEY (story_id) REFERENCES stories(id) ON DELETE CASCADE,
    FOREIGN KEY (viewer_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS conversations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    type TEXT NOT NULL CHECK (type IN ('direct', 'group')),
    title TEXT DEFAULT NULL,
    avatar_url TEXT DEFAULT NULL,
    created_by INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS conversation_members (
    conversation_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    role TEXT NOT NULL DEFAULT 'member' CHECK (role IN ('admin', 'member')),
    last_read_message_id INTEGER NOT NULL DEFAULT 0,
    last_read_at TEXT DEFAULT NULL,
    joined_at TEXT NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (conversation_id, user_id),
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_id INTEGER NOT NULL,
    sender_id INTEGER NOT NULL,
    message_type TEXT NOT NULL CHECK (message_type IN ('text', 'image', 'video', 'audio', 'file')),
    content TEXT DEFAULT NULL,
    file_url TEXT DEFAULT NULL,
    file_name TEXT DEFAULT NULL,
    file_size INTEGER DEFAULT NULL,
    duration_sec INTEGER DEFAULT NULL,
    reply_to_id INTEGER DEFAULT NULL,
    deleted_at TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reply_to_id) REFERENCES messages(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS calls (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_id INTEGER NOT NULL,
    caller_id INTEGER NOT NULL,
    call_type TEXT NOT NULL CHECK (call_type IN ('voice', 'video')),
    status TEXT NOT NULL CHECK (status IN ('ringing', 'active', 'ended', 'rejected', 'missed')),
    started_at TEXT NOT NULL DEFAULT (datetime('now')),
    ended_at TEXT DEFAULT NULL,
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (caller_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS call_signals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    call_id INTEGER NOT NULL,
    sender_id INTEGER NOT NULL,
    target_id INTEGER DEFAULT NULL,
    signal_type TEXT NOT NULL CHECK (signal_type IN ('offer', 'answer', 'ice')),
    payload TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (call_id) REFERENCES calls(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS admin_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    admin_id INTEGER NOT NULL,
    action TEXT NOT NULL,
    target_type TEXT DEFAULT NULL,
    target_id INTEGER DEFAULT NULL,
    details TEXT DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_posts_user_created ON posts(user_id, created_at DESC);
CREATE INDEX IF NOT EXISTS idx_post_comments_post_id ON post_comments(post_id, id);
CREATE INDEX IF NOT EXISTS idx_stories_expires ON stories(expires_at);
CREATE INDEX IF NOT EXISTS idx_messages_conv_id ON messages(conversation_id, id);
CREATE INDEX IF NOT EXISTS idx_calls_conv_status ON calls(conversation_id, status);
CREATE INDEX IF NOT EXISTS idx_call_signals_call_id ON call_signals(call_id, id);
CREATE INDEX IF NOT EXISTS idx_admin_logs_created ON admin_logs(id DESC);
SQL;

        $pdo->exec($schema);

        // Safe column migrations for existing SQLite databases: users
        $userCols = self::tableColumns($pdo, 'users');
        if (!isset($userCols['role'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'user'");
        }
        if (!isset($userCols['is_banned'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN is_banned INTEGER NOT NULL DEFAULT 0");
        }
        if (!isset($userCols['ban_reason'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN ban_reason TEXT DEFAULT NULL");
        }
        if (!isset($userCols['banned_at'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN banned_at TEXT DEFAULT NULL");
        }

        // Safe column migrations: conversation_members (unread count & read receipts)
        $cmCols = self::tableColumns($pdo, 'conversation_members');
        if (!isset($cmCols['last_read_message_id'])) {
            $pdo->exec("ALTER TABLE conversation_members ADD COLUMN last_read_message_id INTEGER NOT NULL DEFAULT 0");
        }
        if (!isset($cmCols['last_read_at'])) {
            $pdo->exec("ALTER TABLE conversation_members ADD COLUMN last_read_at TEXT DEFAULT NULL");
        }

        // Safe table rebuild for messages if CHECK constraint doesn't yet include 'audio' or Phase 2 cols
        $msgSql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='messages'")->fetchColumn();
        if ($msgSql !== '' && strpos($msgSql, "'audio'") === false) {
            $msgCols = self::tableColumns($pdo, 'messages');
            $durExpr = isset($msgCols['duration_sec']) ? 'duration_sec' : 'NULL';
            $repExpr = isset($msgCols['reply_to_id']) ? 'reply_to_id' : 'NULL';
            $delExpr = isset($msgCols['deleted_at']) ? 'deleted_at' : 'NULL';

            $pdo->exec('PRAGMA foreign_keys = OFF;');
            $pdo->beginTransaction();
            try {
                $pdo->exec(<<<'SQL'
CREATE TABLE messages_v2 (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    conversation_id INTEGER NOT NULL,
    sender_id INTEGER NOT NULL,
    message_type TEXT NOT NULL CHECK (message_type IN ('text', 'image', 'video', 'audio', 'file')),
    content TEXT DEFAULT NULL,
    file_url TEXT DEFAULT NULL,
    file_name TEXT DEFAULT NULL,
    file_size INTEGER DEFAULT NULL,
    duration_sec INTEGER DEFAULT NULL,
    reply_to_id INTEGER DEFAULT NULL,
    deleted_at TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reply_to_id) REFERENCES messages(id) ON DELETE SET NULL
);
SQL);
                $pdo->exec("INSERT INTO messages_v2 (id, conversation_id, sender_id, message_type, content, file_url, file_name, file_size, duration_sec, reply_to_id, deleted_at, created_at)
                            SELECT id, conversation_id, sender_id, message_type, content, file_url, file_name, file_size, {$durExpr}, {$repExpr}, {$delExpr}, created_at FROM messages");
                $pdo->exec('DROP TABLE messages');
                $pdo->exec('ALTER TABLE messages_v2 RENAME TO messages');
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_messages_conv_id ON messages(conversation_id, id)');
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $pdo->exec('PRAGMA foreign_keys = ON;');
                throw $e;
            }
            $pdo->exec('PRAGMA foreign_keys = ON;');
        }

        self::seedDefaultAdmin($pdo);
    }

    private static function tableColumns(PDO $pdo, string $table): array
    {
        $cols = $pdo->query("PRAGMA table_info({$table})")->fetchAll();
        $map = [];
        foreach ($cols as $col) {
            $map[$col['name'] ?? ''] = true;
        }
        return $map;
    }

    public static function seedDefaultAdmin(PDO $pdo): void
    {
        $adminPhone = self::MAIN_ADMIN_PHONE;
        $adminName = 'nms';
        $stmt = $pdo->prepare('SELECT id, role, is_banned FROM users WHERE phone = ? LIMIT 1');
        $stmt->execute([$adminPhone]);
        $existing = $stmt->fetch();

        if ($existing) {
            if (($existing['role'] ?? 'user') !== 'admin' || (int)($existing['is_banned'] ?? 0) !== 0) {
                $pdo->prepare("UPDATE users SET role = 'admin', is_banned = 0, ban_reason = NULL, banned_at = NULL WHERE id = ?")
                    ->execute([$existing['id']]);
            }
            return;
        }

        $defaultPasswordHash = password_hash('nms123456', PASSWORD_DEFAULT);
        $pdo->prepare(
            "INSERT INTO users (username, phone, password_hash, role, bio) VALUES (?, ?, ?, 'admin', 'Main Admin')"
        )->execute([$adminName, $adminPhone, $defaultPasswordHash]);
    }
}
