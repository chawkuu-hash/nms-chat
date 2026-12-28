<?php
declare(strict_types=1);

final class Response
{
    public static function json(bool $ok, $data = null, ?string $error = null, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => $ok,
            'data' => $data,
            'error' => $error,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok($data = null, int $status = 200): void
    {
        self::json(true, $data, null, $status);
    }

    public static function error(string $message, int $status = 400): void
    {
        self::json(false, null, $message, $status);
    }
}
