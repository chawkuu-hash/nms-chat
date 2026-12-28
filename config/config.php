<?php
declare(strict_types=1);

define('NMS_BASE_DIR', dirname(__DIR__));
define('NMS_DB_PATH', NMS_BASE_DIR . '/storage/nms.sqlite');
define('NMS_UPLOAD_DIR', NMS_BASE_DIR . '/uploads');

// 50 MB max upload size (subject to PHP server limits)
define('NMS_MAX_UPLOAD_BYTES', 50 * 1024 * 1024);

// WebRTC ICE servers (add your TURN server here for strict NAT/4G networks)
define('NMS_ICE_SERVERS', [
    ['urls' => 'stun:stun.l.google.com:19302'],
    ['urls' => 'stun:stun1.l.google.com:19302'],
]);

function nms_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'pontpontbagshop.com';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/image/nms/index.php'));
    $base = preg_replace('#/api$#', '', rtrim($scriptDir, '/'));
    return $scheme . '://' . $host . $base;
}

function nms_cors_headers(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
