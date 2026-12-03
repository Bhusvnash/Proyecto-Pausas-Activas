<?php

declare(strict_types=1);

$configApp = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Auth.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'RepositorioConfig.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido. Usa GET.'], JSON_UNESCAPED_UNICODE);
    exit;
}

Auth::requerirApiKey($configApp);

$repo = new RepositorioConfig($configApp['storage_dir']);
$configuracion = $repo->obtenerConfig();
$etag = '"v' . ((int) ($configuracion['version'] ?? 1)) . '"';
header('ETag: ' . $etag);

$ifNoneMatch = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
if ($ifNoneMatch !== '' && $ifNoneMatch === $etag) {
    http_response_code(304);
    exit;
}

echo json_encode($configuracion, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
