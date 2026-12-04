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
        $res = $this->ejecutarPeticion('POST', $url, $payloadJson);
        if (!$res['conectado']) {
            return [
                'ok' => false,
                'httpCode' => 0,
                'mensaje' => $res['error'],
            ];
        }

        $httpCode = $res['httpCode'];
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

    /**
     * Consulta en vivo si el equipo vinculado está conectado y escuchando.
     *
     * @return array{conectado: bool, httpCode: int, mensaje: string, datos: ?array}
     */
    public function consultarEstado(string $urlNotificacion): array
    {
        $urlEstado = self::resolverUrlEndpoint($urlNotificacion, '/api/estado');
        $res = $this->ejecutarPeticion('GET', $urlEstado, null);
        if (!$res['conectado']) {
            return [
                'conectado' => false,
                'httpCode' => 0,
                'mensaje' => 'Desconectado (sin respuesta en el puerto local)',
                'datos' => null,
            ];
        }

        $httpCode = $res['httpCode'];
        $datos = json_decode($res['body'], true);
        if ($httpCode >= 200 && $httpCode < 300 && is_array($datos) && !empty($datos['ok'])) {
            return [
                'conectado' => true,
                'httpCode' => $httpCode,
                'mensaje' => 'Conectado',
                'datos' => $datos,
            ];
        }

        return [
            'conectado' => false,
            'httpCode' => $httpCode,
            'mensaje' => "Respondió HTTP $httpCode (verifica la API Key o versión del programa)",
            'datos' => is_array($datos) ? $datos : null,
        ];
    }

    /**
     * Lanza de forma inmediata la alerta SST en el equipo vinculado.
     *
     * @param ?array<string, mixed> $configActual
     * @return array{ok: bool, httpCode: int, mensaje: string}
     */
    public function lanzarAlertaSst(string $urlNotificacion, ?array $configActual = null): array
    {
        $urlAlerta = self::resolverUrlEndpoint($urlNotificacion, '/api/lanzar-alerta');
        $payload = $configActual !== null
            ? (json_encode($configActual, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')
            : '{}';
        $res = $this->ejecutarPeticion('POST', $urlAlerta, $payload);
        if (!$res['conectado']) {
            return [
                'ok' => false,
                'httpCode' => 0,
                'mensaje' => 'No se pudo conectar con la PC (' . $res['error'] . ').',
            ];
        }

        $httpCode = $res['httpCode'];
        $datos = json_decode($res['body'], true);
        $detalle = is_array($datos) ? (string) ($datos['mensaje'] ?? $datos['error'] ?? '') : '';

        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'ok' => true,
                'httpCode' => $httpCode,
                'mensaje' => $detalle !== '' ? $detalle : 'Alerta SST lanzada en pantalla.',
            ];
        }

        return [
            'ok' => false,
            'httpCode' => $httpCode,
            'mensaje' => $detalle !== '' ? $detalle : "No se pudo lanzar la alerta (HTTP $httpCode).",
        ];
    }

    public static function resolverUrlEndpoint(string $urlNotificacion, string $rutaDestino): string
    {
        $partes = parse_url(trim($urlNotificacion));
        if (!is_array($partes) || empty($partes['scheme']) || empty($partes['host'])) {
            return rtrim($urlNotificacion, '/') . $rutaDestino;
        }

        $puerto = isset($partes['port']) ? ':' . $partes['port'] : '';
        return $partes['scheme'] . '://' . $partes['host'] . $puerto . $rutaDestino;
    }

    /**
     * @return array{conectado: bool, httpCode: int, body: string, error: string}
     */
    private function ejecutarPeticion(string $metodo, string $url, ?string $payloadJson): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $headers = ['X-Api-Key: ' . $this->apiKey];
            $opciones = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $this->timeoutSegundos,
                CURLOPT_TIMEOUT => $this->timeoutSegundos,
                CURLOPT_CUSTOMREQUEST => $metodo,
            ];

            if ($metodo === 'POST') {
                $headers[] = 'Content-Type: application/json';
                $opciones[CURLOPT_POSTFIELDS] = $payloadJson ?? '{}';
            }

            $opciones[CURLOPT_HTTPHEADER] = $headers;
            curl_setopt_array($ch, $opciones);

            $respuesta = curl_exec($ch);
            $error = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($respuesta === false || $httpCode === 0) {
                return [
                    'conectado' => false,
                    'httpCode' => 0,
                    'body' => '',
                    'error' => $error !== '' ? $error : 'sin respuesta',
                ];
            }

            return [
                'conectado' => true,
                'httpCode' => $httpCode,
                'body' => (string) $respuesta,
                'error' => '',
            ];
        }

        $headerStr = "X-Api-Key: {$this->apiKey}\r\n";
        $httpOpts = [
            'method' => $metodo,
            'timeout' => $this->timeoutSegundos,
            'ignore_errors' => true,
        ];
        if ($metodo === 'POST') {
            $headerStr .= "Content-Type: application/json\r\n";
            $httpOpts['content'] = $payloadJson ?? '{}';
        }
        $httpOpts['header'] = $headerStr;

        $contexto = stream_context_create(['http' => $httpOpts]);
        $cuerpo = @file_get_contents($url, false, $contexto);
        $httpCode = 0;
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $httpCode = (int) $m[1];
        }

        if ($cuerpo === false && $httpCode === 0) {
            return [
                'conectado' => false,
                'httpCode' => 0,
                'body' => '',
                'error' => 'sin conexión',
            ];
        }

        return [
            'conectado' => true,
            'httpCode' => $httpCode,
            'body' => $cuerpo === false ? '' : $cuerpo,
            'error' => '',
        ];
    }
}
