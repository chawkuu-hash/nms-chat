<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/src/Response.php';
require_once dirname(__DIR__) . '/src/Database.php';
require_once dirname(__DIR__) . '/src/Auth.php';
require_once dirname(__DIR__) . '/src/Upload.php';

nms_cors_headers();

// Auto-initialize SQLite schema on first request if DB file does not exist yet
if (!file_exists(NMS_DB_PATH)) {
    Database::migrate();
}

function nms_input(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '{}', true);
        return is_array($decoded) ? $decoded : [];
    }
    return $_POST;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// Resolve route path relative to /api
if (isset($_GET['route']) && is_string($_GET['route'])) {
    $route = '/' . ltrim($_GET['route'], '/');
} else {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $pos = strpos($uriPath, '/api');
    $route = $pos !== false ? substr($uriPath, $pos + 4) : $uriPath;
    if ($route === '' || $route === '/index.php') {
        $route = '/';
    }
}
$route = '/' . trim($route, '/');

if ($route === '/' || $route === '/health') {
    Response::ok([
        'service' => 'NMS API',
        'version' => '1.0.0',
        'time' => gmdate('c'),
    ]);
}

$segments = explode('/', ltrim($route, '/'));
$resource = $segments[0] ?? '';

try {
    switch ($resource) {
        case 'auth':
            require __DIR__ . '/handlers/auth.php';
            break;
        case 'users':
            require __DIR__ . '/handlers/users.php';
            break;
        case 'friends':
            require __DIR__ . '/handlers/friends.php';
            break;
        case 'posts':
            require __DIR__ . '/handlers/posts.php';
            break;
        case 'stories':
            require __DIR__ . '/handlers/stories.php';
            break;
        case 'conversations':
            require __DIR__ . '/handlers/chat.php';
            break;
        case 'calls':
            require __DIR__ . '/handlers/calls.php';
            break;
        case 'admin':
            require __DIR__ . '/handlers/admin.php';
            break;
        default:
            Response::error('Endpoint not found', 404);
    }
} catch (Throwable $e) {
    Response::error('Server error: ' . $e->getMessage(), 500);
}
