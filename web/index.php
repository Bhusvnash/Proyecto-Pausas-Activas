<?php

declare(strict_types=1);

$configApp = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Auth.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'RepositorioConfig.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'NotificadorClientes.php';

Auth::requerirWeb();

$repo = new RepositorioConfig($configApp['storage_dir']);
$notificador = new NotificadorClientes($configApp['api_key'], (int) ($configApp['timeout_notificacion_seg'] ?? 2));

$errores = [];
$mensajeExito = '';
$reporteNotificacion = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    if (!Auth::validarCsrf($csrf)) {
        $errores[] = 'Token de seguridad inválido o expirado. Recarga la página e intenta de nuevo.';
    } else {
        $accion = (string) ($_POST['accion'] ?? '');

        if ($accion === 'guardar_config') {
            $horasJson = (string) ($_POST['horas_json'] ?? '[]');
            $horas = json_decode($horasJson, true);
            if (!is_array($horas)) {
                $horas = [];
            }

            $resultado = $repo->validarYGuardarConfig([
                'horasPausa' => $horas,
                'diasLaborables' => $_POST['diasLaborables'] ?? [],
                'duracionSegundos' => $_POST['duracionSegundos'] ?? null,
                'posponerMinutos' => $_POST['posponerMinutos'] ?? null,
                'maxPosposiciones' => $_POST['maxPosposiciones'] ?? null,
            ]);

            if (!$resultado['ok']) {
                $errores = $resultado['errores'];
            } else {
                $configGuardada = $resultado['config'];
                $clientes = $repo->obtenerClientes();
                $reporteNotificacion = $notificador->notificarTodos($clientes, $configGuardada);
                if ($reporteNotificacion !== []) {
                    $repo->actualizarEstadoClientes($reporteNotificacion);
                }

                $totalClientes = count($reporteNotificacion);
                $okCount = count(array_filter($reporteNotificacion, static fn (array $r): bool => $r['ok']));
                $mensajeExito = $totalClientes === 0
                    ? "Configuración guardada (v{$configGuardada['version']}). No hay clientes registrados para notificar todavía."
                    : "Configuración guardada (v{$configGuardada['version']}) y notificada a $okCount/$totalClientes cliente(s).";
            }
        } elseif ($accion === 'agregar_cliente') {
            $nombre = (string) ($_POST['nombreEquipo'] ?? '');
            $url = (string) ($_POST['urlNotificacion'] ?? '');
            $res = $repo->registrarCliente($nombre, $url);
            if (!$res['ok']) {
                $errores[] = (string) ($res['error'] ?? 'No se pudo registrar el cliente.');
            } else {
                $mensajeExito = 'Cliente registrado correctamente.';
            }
        } elseif ($accion === 'eliminar_cliente') {
            $id = (string) ($_POST['clienteId'] ?? '');
            if ($id !== '') {
                $repo->eliminarCliente($id);
                $mensajeExito = 'Cliente eliminado de la lista.';
            }
        } elseif ($accion === 'probar_notificaciones') {
            $clientes = $repo->obtenerClientes();
            $configActual = $repo->obtenerConfig();
            $reporteNotificacion = $notificador->notificarTodos($clientes, $configActual);
            if ($reporteNotificacion !== []) {
                $repo->actualizarEstadoClientes($reporteNotificacion);
                $okCount = count(array_filter($reporteNotificacion, static fn (array $r): bool => $r['ok']));
                $mensajeExito = "Prueba de notificación completada: $okCount/" . count($reporteNotificacion) . " cliente(s) respondieron correctamente.";
            } else {
                $errores[] = 'No hay clientes registrados para notificar.';
            }
        }
    }
}

$configActual = $repo->obtenerConfig();
$clientes = $repo->obtenerClientes();
$csrfToken = Auth::csrfToken();
$usuarioActual = (string) ($_SESSION['pausas_admin_usuario'] ?? 'admin');

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080';
$endpointApi = $scheme . '://' . $host . '/api/configuracion.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuración de Pausas Activas — Administración</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="container topbar-inner">
            <div>
                <div class="brand">PAUSAS ACTIVAS · SST</div>
                <div class="brand-sub">Panel centralizado de configuración y notificación</div>
            </div>
            <div class="topbar-actions">
                <span class="pill-version">Versión config: v<?= (int) $configActual['version'] ?></span>
                <span class="user-chip">Admin: <?= htmlspecialchars($usuarioActual, ENT_QUOTES, 'UTF-8') ?></span>
                <a href="logout.php" class="btn btn-outline-light">Cerrar sesión</a>
            </div>
        </div>
    </header>

    <main class="container main-grid">
        <?php if ($mensajeExito !== ''): ?>
            <div class="alert alert-success full-span"><?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($errores !== []): ?>
            <div class="alert alert-error full-span">
                <strong>Corrige los siguientes puntos:</strong>
                <ul>
                    <?php foreach ($errores as $err): ?>
                        <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($reporteNotificacion !== []): ?>
            <section class="card full-span">
                <h2>Resultado de notificación push a servicios</h2>
                <div class="delivery-grid">
                    <?php foreach ($reporteNotificacion as $item): ?>
                        <div class="delivery-item <?= $item['ok'] ? 'delivery-ok' : 'delivery-fail' ?>">
                            <strong><?= htmlspecialchars($item['nombreEquipo'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <span><?= htmlspecialchars($item['urlNotificacion'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="badge <?= $item['ok'] ? 'badge-ok' : 'badge-fail' ?>">
                                <?= htmlspecialchars($item['mensaje'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <form method="post" action="index.php" id="form-config" class="card config-panel">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="guardar_config">
            <input type="hidden" name="horas_json" id="horas-json-input" value="<?= htmlspecialchars(json_encode($configActual['horasPausa']), ENT_QUOTES, 'UTF-8') ?>">

            <div class="card-header">
                <div>
                    <h2>1. Horarios de pausa</h2>
                    <p class="muted">Define a qué horas del día se disparará la ventana de pausa activa.</p>
                </div>
            </div>

            <div class="generator-box">
                <div class="generator-title">Generador rápido por rango</div>
                <div class="generator-row">
                    <label class="field-inline">
                        <span>Desde</span>
                        <input type="time" id="gen-inicio" value="08:00">
                    </label>
                    <label class="field-inline">
                        <span>Hasta</span>
                        <input type="time" id="gen-fin" value="16:00">
                    </label>
                    <label class="field-inline">
                        <span>Cada (min)</span>
                        <input type="number" id="gen-intervalo" min="1" max="720" value="120">
                    </label>
                    <button type="button" class="btn btn-secondary" id="btn-generar">Generar horarios</button>
                </div>
            </div>

            <div class="add-hour-row">
                <input type="time" id="nueva-hora-input" value="10:00">
                <button type="button" class="btn btn-secondary" id="btn-agregar-hora">+ Agregar hora</button>
                <button type="button" class="btn btn-ghost" id="btn-limpiar-horas">Limpiar lista</button>
            </div>

            <div id="horas-chips" class="chips-container" aria-live="polite"></div>

            <hr class="divider">

            <h2>2. Días laborables</h2>
            <p class="muted">Selecciona los días en que la aplicación debe mostrar las pausas.</p>
            <div class="days-grid">
                <?php foreach (RepositorioConfig::DIAS_VALIDOS as $claveEn => $etiquetaEs): ?>
                    <?php $marcado = in_array($claveEn, $configActual['diasLaborables'], true); ?>
                    <label class="day-pill">
                        <input type="checkbox" name="diasLaborables[]" value="<?= htmlspecialchars($claveEn, ENT_QUOTES, 'UTF-8') ?>" <?= $marcado ? 'checked' : '' ?> class="day-checkbox">
                        <span><?= htmlspecialchars($etiquetaEs, ENT_QUOTES, 'UTF-8') ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <hr class="divider">

            <h2>3. Lapsos y reglas de tiempo</h2>
            <p class="muted">Configura cuánto dura cada pausa y cómo funciona el botón Posponer.</p>

            <div class="presets-row">
                <span class="muted">Ajustes rápidos:</span>
                <button type="button" class="btn btn-chip" data-preset-duracion="300" data-preset-posponer="10" data-preset-max="2">Producción (5 min / posponer 10 min)</button>
                <button type="button" class="btn btn-chip" data-preset-duracion="15" data-preset-posponer="1" data-preset-max="2">Pruebas / Demo (15 s / posponer 1 min)</button>
            </div>

            <div class="lapsos-grid">
                <label class="field">
                    <span>Duración de la pausa (segundos)</span>
                    <input type="number" name="duracionSegundos" id="duracionSegundos" min="5" max="3600" value="<?= (int) $configActual['duracionSegundos'] ?>" required>
                    <small id="duracion-humano" class="muted"></small>
                </label>

                <label class="field">
                    <span>Tiempo de posposición (minutos)</span>
                    <input type="number" name="posponerMinutos" id="posponerMinutos" min="1" max="60" value="<?= (int) $configActual['posponerMinutos'] ?>" required>
                </label>

                <label class="field">
                    <span>Máximo de posposiciones</span>
                    <input type="number" name="maxPosposiciones" id="maxPosposiciones" min="0" max="10" value="<?= (int) $configActual['maxPosposiciones'] ?>" required>
                </label>
            </div>

            <div class="form-footer">
                <button type="submit" class="btn btn-primary btn-lg">Guardar cambios y notificar al servicio</button>
            </div>
        </form>

        <aside class="sidebar-stack">
            <section class="card">
                <h2>Endpoint API (para la App)</h2>
                <p class="muted">La aplicación .NET descarga la configuración desde esta ruta usando <code>X-Api-Key</code>.</p>
                <div class="code-box"><?= htmlspecialchars($endpointApi, ENT_QUOTES, 'UTF-8') ?></div>
                <p class="muted small-note">Última actualización: <strong><?= htmlspecialchars((string) $configActual['actualizadoEn'], ENT_QUOTES, 'UTF-8') ?></strong></p>

                <details class="json-details" open>
                    <summary>Vista previa del JSON expuesto</summary>
                    <pre id="json-preview" class="json-preview"></pre>
                </details>
            </section>

            <section class="card">
                <div class="card-header-row">
                    <div>
                        <h2>Servicios / Equipos</h2>
                        <p class="muted">Equipos que serán notificados automáticamente al guardar.</p>
                    </div>
                    <form method="post" action="index.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="accion" value="probar_notificaciones">
                        <button type="submit" class="btn btn-secondary btn-sm">Probar push</button>
                    </form>
                </div>

                <?php if ($clientes === []): ?>
                    <p class="empty-state">Aún no hay equipos registrados. Cuando arranques <code>PausasActivas.exe</code> se registrará automáticamente aquí, o puedes agregar uno manual abajo.</p>
                <?php else: ?>
                    <ul class="client-list">
                        <?php foreach ($clientes as $cliente): ?>
                            <li class="client-item">
                                <div class="client-info">
                                    <strong><?= htmlspecialchars((string) $cliente['nombreEquipo'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <code><?= htmlspecialchars((string) $cliente['urlNotificacion'], ENT_QUOTES, 'UTF-8') ?></code>
                                    <span class="client-meta">
                                        Último estado:
                                        <span class="badge <?= ($cliente['ultimoEnvioOk'] ?? null) === true ? 'badge-ok' : (($cliente['ultimoEnvioOk'] ?? null) === false ? 'badge-fail' : 'badge-neutral') ?>">
                                            <?= htmlspecialchars((string) ($cliente['ultimoEstado'] ?? 'Registrado'), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </span>
                                </div>
                                <form method="post" action="index.php">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="accion" value="eliminar_cliente">
                                    <input type="hidden" name="clienteId" value="<?= htmlspecialchars((string) $cliente['id'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm" title="Quitar equipo">✕</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <form method="post" action="index.php" class="manual-client-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="accion" value="agregar_cliente">
                    <div class="generator-title">Agregar equipo manualmente</div>
                    <input type="text" name="nombreEquipo" placeholder="Nombre del equipo (ej. PC-Recepcion)" required>
                    <input type="url" name="urlNotificacion" placeholder="http://127.0.0.1:5055/api/notificar" required>
                    <button type="submit" class="btn btn-secondary btn-sm">Registrar URL</button>
                </form>
            </section>
        </aside>
    </main>

    <script>
        window.__PAUSAS_VERSION__ = <?= (int) $configActual['version'] ?>;
    </script>
    <script src="assets/app.js"></script>
</body>
</html>
