<?php

declare(strict_types=1);

$configApp = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Auth.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'RepositorioConfig.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Usa POST.'], JSON_UNESCAPED_UNICODE);
    exit;
}

Auth::requerirApiKey($configApp);

$cuerpo = file_get_contents('php://input');
$datos = json_decode($cuerpo ?: '', true);
if (!is_array($datos)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Cuerpo JSON inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$nombreEquipo = (string) ($datos['nombreEquipo'] ?? 'Equipo-Windows');
$urlNotificacion = (string) ($datos['urlNotificacion'] ?? '');
$versionReportada = (int) ($datos['version'] ?? 0);
$sesionDesbloqueada = (bool) ($datos['sesionDesbloqueada'] ?? true);

$repo = new RepositorioConfig($configApp['storage_dir']);
$res = $repo->registrarHeartbeat($nombreEquipo, $urlNotificacion, $versionReportada, $sesionDesbloqueada);

$configVigente = $res['config'];
$versionVigente = (int) ($configVigente['version'] ?? 1);
$comando = $res['comando'];

$respuesta = [
    'ok' => true,
    'versionConfig' => $versionVigente,
    'comando' => $comando,
];

if ($versionReportada !== $versionVigente || $comando === 'lanzar_alerta' || $comando === 'sincronizar') {
    $respuesta['config'] = $configVigente;
}

echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
