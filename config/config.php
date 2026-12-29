<?php
declare(strict_types=1);

define('NMS_BASE_DIR', dirname(__DIR__));
define('NMS_BASE_URL', 'https://fgk.ije.mybluehost.me/image/nms');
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
    return rtrim(NMS_BASE_URL, '/');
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
