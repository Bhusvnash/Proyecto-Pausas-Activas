<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Controllers\ApiKeyController;
use App\Controllers\AuthController;
use App\Controllers\ConfiguracionController;
use App\Controllers\DispositivoController;
use App\Controllers\EmpresaController;
use App\Controllers\EstadisticasController;
use App\Controllers\MensajeController;
use App\Controllers\UsuarioController;
use App\Http\Database;
use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\Request;
use App\Http\Router;
use App\Http\ValidationException;
use App\Repositories\ApiKeyRepository;
use App\Repositories\ConfiguracionRepository;
use App\Repositories\DispositivoRepository;
use App\Repositories\EmpresaRepository;
use App\Repositories\EventoPausaRepository;
use App\Repositories\MensajeRepository;
use App\Repositories\SesionRepository;
use App\Repositories\UsuarioRepository;
use App\Services\ApiKeyService;
use App\Services\AuthService;
use App\Services\ConfiguracionService;
use App\Services\DispositivoService;
use App\Services\EmpresaService;
use App\Services\EstadisticasService;
use App\Services\MensajeService;
use App\Services\UsuarioService;

/** @var array{
 *   app_env: string,
 *   cors_origin: string,
 *   db: array{host: string, port: int, name: string, user: string, pass: string, ssl_mode: string},
 *   session_ttl_hours: int,
 *   upload_dir: string,
 *   executable_path: string
 * } $config
 */
$config = require dirname(__DIR__) . '/config/app.php';
$cors = $config['cors_origin'];
$rawMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (is_string($rawMethod) && strtoupper($rawMethod) === 'OPTIONS') {
    if (!headers_sent()) {
        http_response_code(204);
        header('Access-Control-Allow-Origin: ' . $cors);
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Api-Key');
    }
    exit;
}

try {
    $request = Request::fromGlobals();
    $pdo = Database::connect($config['db']);

    $usuarioRepo = new UsuarioRepository($pdo);
    $sesionRepo = new SesionRepository($pdo);
    $empresaRepo = new EmpresaRepository($pdo);
    $apiKeyRepo = new ApiKeyRepository($pdo);
    $dispositivoRepo = new DispositivoRepository($pdo);
    $configRepo = new ConfiguracionRepository($pdo);
    $mensajeRepo = new MensajeRepository($pdo);
    $eventoRepo = new EventoPausaRepository($pdo);

    $authService = new AuthService($usuarioRepo, $sesionRepo, $config['session_ttl_hours']);
    $empresaService = new EmpresaService($empresaRepo);
    $apiKeyService = new ApiKeyService($apiKeyRepo, $empresaRepo);
    $usuarioService = new UsuarioService($usuarioRepo, $empresaRepo);
    $dispositivoService = new DispositivoService($apiKeyRepo, $dispositivoRepo, $configRepo, $mensajeRepo);
    $configService = new ConfiguracionService($configRepo, $dispositivoRepo);
    $mensajeService = new MensajeService($mensajeRepo, $dispositivoRepo, $config['upload_dir']);
    $estadisticasService = new EstadisticasService($eventoRepo, $dispositivoService);

    $authCtrl = new AuthController($authService, $cors);
    $empresaCtrl = new EmpresaController($authService, $empresaService, $cors);
    $apiKeyCtrl = new ApiKeyController($authService, $apiKeyService, $cors);
    $usuarioCtrl = new UsuarioController($authService, $usuarioService, $cors);
    $dispCtrl = new DispositivoController($authService, $dispositivoService, $config['executable_path'], $cors);
    $configCtrl = new ConfiguracionController($authService, $configService, $cors);
    $mensajeCtrl = new MensajeController($authService, $mensajeService, $cors);
    $estadisticasCtrl = new EstadisticasController($authService, $estadisticasService, $cors);

    $router = new Router();

    $router->add('GET', '/api/health', static fn () => JsonResponse::ok(['status' => 'ok'], 200, $cors));

    // Auth
    $router->add('POST', '/api/auth/login', static fn (Request $req) => $authCtrl->login($req));
    $router->add('POST', '/api/auth/logout', static fn (Request $req) => $authCtrl->logout($req));
    $router->add('GET', '/api/auth/me', static fn (Request $req) => $authCtrl->me($req));

    // Empresas (Root)
    $router->add('GET', '/api/empresas', static fn (Request $req) => $empresaCtrl->index($req));
    $router->add('POST', '/api/empresas', static fn (Request $req) => $empresaCtrl->store($req));
    $router->add('PUT', '/api/empresas/{id}', static fn (Request $req, array $p) => $empresaCtrl->update($req, $p));
    $router->add('PATCH', '/api/empresas/{id}/servicio', static fn (Request $req, array $p) => $empresaCtrl->servicio($req, $p));

    // Tokens (Root + lectura Admin)
    $router->add('GET', '/api/tokens', static fn (Request $req) => $apiKeyCtrl->index($req));
    $router->add('POST', '/api/tokens', static fn (Request $req) => $apiKeyCtrl->store($req));
    $router->add('PUT', '/api/tokens/{id}', static fn (Request $req, array $p) => $apiKeyCtrl->update($req, $p));

    // Usuarios (Root -> admin, Admin -> empleado)
    $router->add('GET', '/api/usuarios', static fn (Request $req) => $usuarioCtrl->index($req));
    $router->add('POST', '/api/usuarios', static fn (Request $req) => $usuarioCtrl->store($req));
    $router->add('PUT', '/api/usuarios/{id}', static fn (Request $req, array $p) => $usuarioCtrl->update($req, $p));

    // Dispositivos y Heartbeat
    $router->add('POST', '/api/dispositivos/activar', static fn (Request $req) => $dispCtrl->activate($req));
    $router->add('POST', '/api/heartbeat', static fn (Request $req) => $dispCtrl->heartbeat($req));
    $router->add('POST', '/api/entregas/{id}/estado', static fn (Request $req, array $p) => $dispCtrl->reportDelivery($req, $p));
    $router->add('GET', '/api/dispositivos', static fn (Request $req) => $dispCtrl->index($req));
    $router->add('DELETE', '/api/dispositivos/{id}', static fn (Request $req, array $p) => $dispCtrl->destroy($req, $p));
    $router->add('POST', '/api/dispositivos/pausa-forzada', static fn (Request $req) => $dispCtrl->forcePause($req));
    $router->add('GET', '/api/descargas/ejecutable', static fn (Request $req) => $dispCtrl->downloadExecutable($req));

    // Configuración de pausas
    $router->add('GET', '/api/configuracion', static fn (Request $req) => $configCtrl->show($req));
    $router->add('PUT', '/api/configuracion', static fn (Request $req) => $configCtrl->save($req));

    // Mensajes y Uploads
    $router->add('GET', '/api/mensajes', static fn (Request $req) => $mensajeCtrl->index($req));
    $router->add('POST', '/api/mensajes', static fn (Request $req) => $mensajeCtrl->store($req));
    $router->add('POST', '/api/uploads/imagen', static fn (Request $req) => $mensajeCtrl->uploadImagen($req));
    $router->add('GET', '/api/uploads/{empresa_id}/{filename}', static function (Request $req, array $p) use ($config, $cors): void {
        $empresaId = $p['empresa_id'] ?? '';
        $filename = $p['filename'] ?? '';
        if (preg_match('/^\d+$/', $empresaId) !== 1 || preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $filename) !== 1) {
            throw new HttpException(404, 'Archivo no encontrado.');
        }
        $path = $config['upload_dir'] . DIRECTORY_SEPARATOR . $empresaId . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            throw new HttpException(404, 'Archivo no encontrado.');
        }
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $mime = match ($ext) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
        if (!headers_sent()) {
            header('Content-Type: ' . $mime);
            header('Access-Control-Allow-Origin: ' . $cors);
        }
        readfile($path);
    });

    // Eventos de pausa y Estadísticas
    $router->add('POST', '/api/eventos-pausa', static fn (Request $req) => $estadisticasCtrl->ingest($req));
    $router->add('GET', '/api/estadisticas', static fn (Request $req) => $estadisticasCtrl->dashboard($req));

    if (!$router->dispatch($request)) {
        JsonResponse::error(404, 'Endpoint no encontrado.', [], $cors);
    }
} catch (ValidationException $e) {
    JsonResponse::error(422, $e->getMessage(), $e->errors, $cors);
} catch (HttpException $e) {
    JsonResponse::error($e->statusCode, $e->getMessage(), [], $cors);
} catch (Throwable $e) {
    $msg = $config['app_env'] === 'local' ? $e->getMessage() : 'Error interno del servidor.';
    JsonResponse::error(500, $msg, [], $cors);
}
