<?php

declare(strict_types=1);

$configApp = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Auth.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'RepositorioConfig.php';

Auth::requerirAdminWeb();

$rutaExe = __DIR__ . DIRECTORY_SEPARATOR . 'descargas' . DIRECTORY_SEPARATOR . 'PausasActivas.exe';
if (!is_file($rutaExe) || !is_readable($rutaExe)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "El ejecutable PausasActivas.exe aún no ha sido generado.\nEjecuta scripts/publicar_exe.ps1 para compilarlo.";
    exit;
}

$tipo = strtolower(trim((string) ($_GET['tipo'] ?? 'exe')));

if ($tipo === 'zip') {
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'La extensión ZipArchive de PHP no está disponible.';
        exit;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $hostPorDefecto = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080');
    $urlServidor = trim((string) ($_GET['url'] ?? $hostPorDefecto));
    if (!filter_var($urlServidor, FILTER_VALIDATE_URL)) {
        $urlServidor = $hostPorDefecto;
    }
    $urlServidor = rtrim($urlServidor, '/');

    $repo = new RepositorioConfig($configApp['storage_dir']);
    $configHorario = $repo->obtenerConfig();

    $apiJson = json_encode([
        'urlBaseApi' => $urlServidor,
        'apiKey' => (string) ($configApp['api_key'] ?? ''),
        'puertoEscuchaLocal' => 5055,
        'escucharEnTodasLasInterfaces' => true,
        'urlNotificacionPublica' => '',
        'intervaloRespaldoSegundos' => 300,
        'intervaloHeartbeatSegundos' => 10,
        'timeoutSegundos' => 5,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    $configJson = json_encode($configHorario, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    $leeme = "PAUSAS ACTIVAS — SST (Instalación rápida)\r\n"
        . "=========================================\r\n\r\n"
        . "1. Descomprime todos los archivos de este ZIP en una carpeta fija (ej. C:\\PausasActivas).\r\n"
        . "2. Ejecuta PausasActivas.exe.\r\n"
        . "3. Se abrirá la ventana de Estado y conexión apuntando automáticamente a:\r\n"
        . "   $urlServidor\r\n"
        . "4. Si Windows Firewall solicita permiso de red privada, acepta para recibir alertas SST desde el panel.\r\n"
        . "5. Al cerrar la ventana (o pulsar Ocultar en bandeja), el programa queda activo en la bandeja del sistema.\r\n";

    $tmpZip = tempnam(sys_get_temp_dir(), 'pausas_zip_');
    if ($tmpZip === false) {
        http_response_code(500);
        exit('No se pudo crear archivo temporal.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpZip, ZipArchive::OVERWRITE) !== true) {
        @unlink($tmpZip);
        http_response_code(500);
        exit('No se pudo generar el paquete ZIP.');
    }

    $zip->addFile($rutaExe, 'PausasActivas/PausasActivas.exe');
    if (method_exists($zip, 'setCompressionName')) {
        $zip->setCompressionName('PausasActivas/PausasActivas.exe', ZipArchive::CM_STORE);
    }
    $zip->addFromString('PausasActivas/api.json', $apiJson);
    $zip->addFromString('PausasActivas/config.json', $configJson);
    $zip->addFromString('PausasActivas/LEEME.txt', $leeme);
    $zip->close();

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="PausasActivas-Windows.zip"');
    header('Content-Length: ' . (string) filesize($tmpZip));
    header('Cache-Control: no-store');
    readfile($tmpZip);
    @unlink($tmpZip);
    exit;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/vnd.microsoft.portable-executable');
header('Content-Disposition: attachment; filename="PausasActivas.exe"');
header('Content-Length: ' . (string) filesize($rutaExe));
header('Cache-Control: no-store');
readfile($rutaExe);
exit;
