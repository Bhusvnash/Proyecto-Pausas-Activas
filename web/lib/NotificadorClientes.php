<?php

declare(strict_types=1);

final class NotificadorClientes
{
    private string $apiKey;
    private int $timeoutSegundos;

    public function __construct(string $apiKey, int $timeoutSegundos = 2)
    {
        $this->apiKey = $apiKey;
        $this->timeoutSegundos = max(1, $timeoutSegundos);
    }

    /**
     * Envía una notificación push HTTP POST a todos los clientes registrados.
     *
     * @param array<int, array<string, mixed>> $clientes
     * @return array<string, array{ok: bool, httpCode: int, mensaje: string, nombreEquipo: string, urlNotificacion: string}>
     */
    public function notificarTodos(array $clientes, array $config): array
    {
        $resultados = [];
        $payload = json_encode([
            'evento' => 'config_actualizada',
            'version' => (int) ($config['version'] ?? 0),
            'actualizadoEn' => (string) ($config['actualizadoEn'] ?? date(DATE_ATOM)),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach ($clientes as $cliente) {
            $id = (string) ($cliente['id'] ?? '');
            $url = (string) ($cliente['urlNotificacion'] ?? '');
            $nombre = (string) ($cliente['nombreEquipo'] ?? $url);
            if ($id === '' || $url === '') {
                continue;
            }

            $res = $this->enviar($url, $payload ?: '{}');
            $res['nombreEquipo'] = $nombre;
            $res['urlNotificacion'] = $url;
            $resultados[$id] = $res;
        }

        return $resultados;
    }

    /**
     * @return array{ok: bool, httpCode: int, mensaje: string}
     */
    public function enviar(string $url, string $payloadJson): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payloadJson,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $this->timeoutSegundos,
                CURLOPT_TIMEOUT => $this->timeoutSegundos,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-Api-Key: ' . $this->apiKey,
                ],
            ]);

            $respuesta = curl_exec($ch);
            $error = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($respuesta === false || $httpCode === 0) {
                return [
                    'ok' => false,
                    'httpCode' => 0,
                    'mensaje' => 'Sin conexión con el servicio (' . ($error ?: 'timeout') . ').',
                ];
            }

            if ($httpCode >= 200 && $httpCode < 300) {
                return [
                    'ok' => true,
                    'httpCode' => $httpCode,
                    'mensaje' => "Notificado (HTTP $httpCode)",
                ];
            }

            return [
                'ok' => false,
                'httpCode' => $httpCode,
                'mensaje' => "El servicio respondió HTTP $httpCode",
            ];
        }

        $contexto = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-Api-Key: {$this->apiKey}\r\n",
                'content' => $payloadJson,
                'timeout' => $this->timeoutSegundos,
                'ignore_errors' => true,
            ],
        ]);

        $cuerpo = @file_get_contents($url, false, $contexto);
        $httpCode = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $httpCode = (int) $m[1];
        }

        if ($cuerpo === false && $httpCode === 0) {
            return ['ok' => false, 'httpCode' => 0, 'mensaje' => 'Sin conexión con el servicio.'];
        }

        $ok = $httpCode >= 200 && $httpCode < 300;
        return [
            'ok' => $ok,
            'httpCode' => $httpCode,
            'mensaje' => $ok ? "Notificado (HTTP $httpCode)" : "El servicio respondió HTTP $httpCode",
        ];
    }
}
