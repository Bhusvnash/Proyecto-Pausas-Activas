<?php

declare(strict_types=1);

$configApp = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Auth.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'RepositorioConfig.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'NotificadorClientes.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (!Auth::estaAutenticado()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no iniciada.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Auth::esAdmin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Solo el administrador puede acceder a este apartado.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$repo = new RepositorioConfig($configApp['storage_dir']);
$notificador = new NotificadorClientes($configApp['api_key'], (int) ($configApp['timeout_notificacion_seg'] ?? 2));
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function esLoopbackUrl(string $url): bool
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return $host === '127.0.0.1' || $host === 'localhost';
}

if ($metodo === 'GET') {
    $clientes = $repo->obtenerClientes();
    $estados = [];
    foreach ($clientes as $cliente) {
        $id = (string) ($cliente['id'] ?? '');
        $url = (string) ($cliente['urlNotificacion'] ?? '');
        if ($id === '' || $url === '') {
            continue;
        }

        if (RepositorioConfig::estaConectadoPorHeartbeat($cliente, 35)) {
            $estados[] = [
                'id' => $id,
                'nombreEquipo' => (string) ($cliente['nombreEquipo'] ?? ''),
                'urlNotificacion' => $url,
                'conectado' => true,
                'mensaje' => 'Conectado',
                'datos' => [
                    'ok' => true,
                    'nombreEquipo' => (string) ($cliente['nombreEquipo'] ?? ''),
                    'version' => (int) ($cliente['versionReportada'] ?? 0),
                    'sesionDesbloqueada' => (bool) ($cliente['sesionDesbloqueada'] ?? true),
                ],
            ];
            continue;
        }

        $res = $notificador->consultarEstado($url);
        $estados[] = [
            'id' => $id,
            'nombreEquipo' => (string) ($cliente['nombreEquipo'] ?? ''),
            'urlNotificacion' => $url,
            'conectado' => $res['conectado'],
            'mensaje' => $res['mensaje'],
            'datos' => $res['datos'],
        ];
    }

    echo json_encode(['ok' => true, 'clientes' => $estados], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($metodo !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$cuerpo = file_get_contents('php://input');
$entrada = json_decode($cuerpo ?: '', true);
if (!is_array($entrada)) {
    $entrada = $_POST;
}

$csrf = (string) ($entrada['csrf_token'] ?? '');
if (!Auth::validarCsrf($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token de seguridad expirado. Recarga la página.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$accion = (string) ($entrada['accion'] ?? '');

if ($accion === 'vincular_local') {
    $nombre = trim((string) ($entrada['nombreEquipo'] ?? 'Mi-PC-Pruebas'));
    $url = trim((string) ($entrada['urlNotificacion'] ?? 'http://127.0.0.1:5055/api/notificar'));
    $res = $repo->registrarCliente($nombre, $url);
    if (!$res['ok']) {
        http_response_code(400);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $estado = $notificador->consultarEstado((string) $res['cliente']['urlNotificacion']);
    echo json_encode([
        'ok' => true,
        'cliente' => $res['cliente'],
        'estado' => $estado,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$clienteId = (string) ($entrada['clienteId'] ?? '');
$clienteEncontrado = null;
foreach ($repo->obtenerClientes() as $c) {
    if (($c['id'] ?? '') === $clienteId) {
        $clienteEncontrado = $c;
        break;
    }
}

if ($clienteEncontrado === null) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'No se encontró la computadora seleccionada.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$urlCliente = (string) ($clienteEncontrado['urlNotificacion'] ?? '');
$conectadoHeartbeat = RepositorioConfig::estaConectadoPorHeartbeat($clienteEncontrado, 35);

if ($accion === 'lanzar_alerta') {
    // Si es local (127.0.0.1), intentamos disparo instantáneo primero
    if (esLoopbackUrl($urlCliente)) {
        $resDirecto = $notificador->lanzarAlertaSst($urlCliente, $repo->obtenerConfig());
        if ($resDirecto['ok']) {
            echo json_encode([
                'ok' => true,
                'clienteId' => $clienteId,
                'nombreEquipo' => (string) ($clienteEncontrado['nombreEquipo'] ?? ''),
                'mensaje' => $resDirecto['mensaje'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    // Si el equipo está conectado vía heartbeat (ngrok / hosting / otra red), encolamos la orden
    if ($conectadoHeartbeat) {
        $repo->encolarComando($clienteId, 'lanzar_alerta');
        echo json_encode([
            'ok' => true,
            'clienteId' => $clienteId,
            'nombreEquipo' => (string) ($clienteEncontrado['nombreEquipo'] ?? ''),
            'mensaje' => 'Alerta SST enviada. Aparecerá en el equipo en pocos segundos.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Respaldo directo en red local
    $res = $notificador->lanzarAlertaSst($urlCliente, $repo->obtenerConfig());
    http_response_code($res['ok'] ? 200 : 502);
    echo json_encode([
        'ok' => $res['ok'],
        'clienteId' => $clienteId,
        'nombreEquipo' => (string) ($clienteEncontrado['nombreEquipo'] ?? ''),
        'mensaje' => $res['mensaje'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($accion === 'notificar_uno') {
    if ($conectadoHeartbeat && !esLoopbackUrl($urlCliente)) {
        $repo->encolarComando($clienteId, 'sincronizar');
        echo json_encode([
            'ok' => true,
            'clienteId' => $clienteId,
            'mensaje' => 'Sincronización programada. El equipo descargará el horario en pocos segundos.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $configActual = $repo->obtenerConfig();
    $res = $notificador->notificarTodos([$clienteEncontrado], $configActual);
    if ($res !== []) {
        $repo->actualizarEstadoClientes($res);
    }
    $item = $res[$clienteId] ?? ['ok' => false, 'mensaje' => 'Sin respuesta.'];
    if (!$item['ok'] && $conectadoHeartbeat) {
        $repo->encolarComando($clienteId, 'sincronizar');
        echo json_encode([
            'ok' => true,
            'clienteId' => $clienteId,
            'mensaje' => 'Sincronización programada vía conexión activa.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    http_response_code($item['ok'] ? 200 : 502);
    echo json_encode([
        'ok' => $item['ok'],
        'clienteId' => $clienteId,
        'mensaje' => $item['mensaje'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Acción desconocida.'], JSON_UNESCAPED_UNICODE);
