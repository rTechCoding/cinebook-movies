<?php
declare(strict_types=1);

namespace CineBook\Core;

class HttpClient
{
    public static function getJson(string $url, array $headers = [], int $timeout = 12): array
    {
        if (!function_exists('curl_init')) {
            return [
                'ok' => false,
                'status' => 500,
                'data' => null,
                'error' => 'PHP cURL extension is not enabled.',
            ];
        }

        $ch = curl_init($url);
        $defaultHeaders = [
            'Accept: application/json',
            'User-Agent: CineBook/1.0 (+https://cinebook.app)',
        ];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_merge($defaultHeaders, $headers),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || $body === false) {
            return [
                'ok' => false,
                'status' => 502,
                'data' => null,
                'error' => $err !== '' ? $err : 'External API request failed.',
            ];
        }

        $decoded = json_decode($body, true);
        if ($status < 200 || $status >= 300) {
            $apiMsg = is_array($decoded)
                ? ($decoded['status_message'] ?? $decoded['error']['message'] ?? $decoded['error'] ?? "HTTP {$status}")
                : "HTTP {$status}";
            return [
                'ok' => false,
                'status' => $status,
                'data' => $decoded,
                'error' => (string) $apiMsg,
            ];
        }

        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'status' => 502,
                'data' => null,
                'error' => 'Invalid JSON returned from external API.',
            ];
        }

        return [
            'ok' => true,
            'status' => $status,
            'data' => $decoded,
            'error' => null,
        ];
    }
}
