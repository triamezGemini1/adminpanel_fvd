<?php

declare(strict_types=1);

namespace V2\Core\Support;

/**
 * Respuestas JSON uniformes para endpoints de public/api/.
 */
final class JsonResponse
{
    public static function send(array $payload, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('X-Content-Type-Options: nosniff');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function ok(array $data = [], string $message = 'OK'): never
    {
        self::send([
            'ok' => true,
            'message' => $message,
            'data' => self::trimDeep($data),
        ], 200);
    }

    public static function error(string $message, int $status = 400, array $extra = []): never
    {
        $base = [
            'ok' => false,
            'message' => trim($message),
            'data' => null,
        ];
        $merged = array_merge($base, self::trimDeep($extra));
        self::send($merged, $status);
    }

    /**
     * Aplica trim() a todos los strings del payload antes de salir.
     */
    public static function trimDeep(mixed $value): mixed
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = self::trimDeep($item);
        }

        return $out;
    }
}
