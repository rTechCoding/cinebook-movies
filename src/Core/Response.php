<?php
declare(strict_types=1);

namespace CineBook\Core;

class Response
{
    public static function json(array $payload, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok(mixed $data = null, string $message = 'OK', array $meta = []): never
    {
        $res = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];
        if (!empty($meta)) {
            $res['meta'] = $meta;
        }
        self::json($res, 200);
    }

    public static function created(mixed $data = null, string $message = 'Created'): never
    {
        self::json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], 201);
    }

    public static function error(string $message, int $status = 400, string $code = 'BAD_REQUEST', array $details = []): never
    {
        $payload = [
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];
        if (!empty($details)) {
            $payload['error']['details'] = $details;
        }
        self::json($payload, $status);
    }
}
