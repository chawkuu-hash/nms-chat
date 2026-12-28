<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/Response.php';
require_once __DIR__ . '/src/Database.php';

try {
    Database::migrate();
    foreach (['avatars', 'posts', 'stories', 'chat'] as $dir) {
        $path = NMS_UPLOAD_DIR . '/' . $dir;
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }
    Response::ok([
        'message' => 'NMS SQLite database initialized successfully',
        'php_version' => PHP_VERSION,
        'sqlite_version' => Database::pdo()->query('SELECT sqlite_version()')->fetchColumn(),
    ]);
} catch (Throwable $e) {
    Response::error('Install failed: ' . $e->getMessage(), 500);
}
