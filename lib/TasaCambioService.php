<?php

declare(strict_types=1);

/**
 * Tasa de cambio USD/VES (BCV o fuentes alternativas).
 */
final class TasaCambioService
{
    private static function cacheFile(): string
    {
        return dirname(__DIR__) . '/storage/cache_tasa_bcv.json';
    }

    /**
     * @return array{success: bool, tasa: float, fuente: string, fecha: string, error?: string}
     */
    public static function obtenerTasaActual(bool $usarCache = true): array
    {
        if ($usarCache) {
            $cache = self::desdeCache();
            if ($cache !== null) {
                return [
                    'success' => true,
                    'tasa' => $cache,
                    'fuente' => 'Caché',
                    'fecha' => date('Y-m-d H:i:s'),
                ];
            }
        }

        $tasaBcv = self::desdeDolarToday();
        if ($tasaBcv !== null && $tasaBcv > 0) {
            self::guardarCache($tasaBcv);

            return [
                'success' => true,
                'tasa' => $tasaBcv,
                'fuente' => 'BCV / DolarToday',
                'fecha' => date('Y-m-d H:i:s'),
            ];
        }

        $alt = self::desdeExchangeRateApi();
        if ($alt !== null && $alt > 0) {
            self::guardarCache($alt);

            return [
                'success' => true,
                'tasa' => $alt,
                'fuente' => 'Alternativa',
                'fecha' => date('Y-m-d H:i:s'),
            ];
        }

        return [
            'success' => false,
            'tasa' => 0.0,
            'fuente' => '',
            'fecha' => date('Y-m-d H:i:s'),
            'error' => 'No se pudo obtener la tasa de cambio',
        ];
    }

    public static function montoEnBs(float $montoEur, float $tasa): float
    {
        if ($montoEur <= 0 || $tasa <= 0) {
            return 0.0;
        }

        return round($montoEur * $tasa, 2);
    }

    private static function desdeCache(): ?float
    {
        $file = self::cacheFile();
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || !isset($data['tasa'], $data['fecha'])) {
            return null;
        }
        if ((time() - (int) $data['fecha']) >= 3600) {
            return null;
        }

        return (float) $data['tasa'];
    }

    private static function guardarCache(float $tasa): void
    {
        $dir = dirname(self::cacheFile());
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        file_put_contents(self::cacheFile(), json_encode([
            'tasa' => $tasa,
            'fecha' => time(),
        ]));
    }

    private static function desdeDolarToday(): ?float
    {
        try {
            $url = 'https://s3.amazonaws.com/dolartoday/data.json';
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode !== 200 || !$response) {
                return null;
            }
            $data = json_decode($response, true);
            if (!is_array($data) || !isset($data['USD'])) {
                return null;
            }
            if (isset($data['USD']['promedio_real'])) {
                return (float) $data['USD']['promedio_real'];
            }
            if (isset($data['USD']['dolartoday'])) {
                return (float) $data['USD']['dolartoday'];
            }
        } catch (Throwable $e) {
            error_log('TasaCambioService BCV: ' . $e->getMessage());
        }

        return null;
    }

    private static function desdeExchangeRateApi(): ?float
    {
        try {
            $url = 'https://api.exchangerate-api.com/v4/latest/USD';
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode !== 200 || !$response) {
                return null;
            }
            $data = json_decode($response, true);

            return isset($data['rates']['VES']) ? (float) $data['rates']['VES'] : null;
        } catch (Throwable $e) {
            error_log('TasaCambioService alt: ' . $e->getMessage());
        }

        return null;
    }
}
