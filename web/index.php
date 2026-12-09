<?php

declare(strict_types=1);

$configApp = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Auth.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'RepositorioConfig.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'NotificadorClientes.php';

Auth::requerirWeb();

$esAdmin = Auth::esAdmin();
$rolActual = Auth::rolActual();
$repo = new RepositorioConfig($configApp['storage_dir']);
$notificador = new NotificadorClientes($configApp['api_key'], (int) ($configApp['timeout_notificacion_seg'] ?? 2));

$errores = [];
$mensajeExito = '';
$reporteNotificacion = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    if (!Auth::validarCsrf($csrf)) {
        $errores[] = 'La página estuvo abierta demasiado tiempo. Recárgala e inténtalo de nuevo.';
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
                $clientes = $repo->obtenerClientes();
                if ($clientes !== []) {
                    $clientesDirectos = [];
                    $activosPorHeartbeat = 0;
                    foreach ($clientes as $c) {
                        $hostC = strtolower((string) parse_url((string) ($c['urlNotificacion'] ?? ''), PHP_URL_HOST));
                        if (RepositorioConfig::estaConectadoPorHeartbeat($c, 35) && $hostC !== '127.0.0.1' && $hostC !== 'localhost') {
                            $activosPorHeartbeat++;
                        } else {
                            $clientesDirectos[] = $c;
                        }
                    }

                    $okDirectos = 0;
                    if ($clientesDirectos !== []) {
                        $reporteNotificacion = $notificador->notificarTodos($clientesDirectos, $resultado['config']);
                        $repo->actualizarEstadoClientes($reporteNotificacion);
                        $okDirectos = count(array_filter($reporteNotificacion, static fn (array $r): bool => $r['ok']));
                    }

                    $okTotal = $okDirectos + $activosPorHeartbeat;
                    $total = count($clientes);
                    $mensajeExito = "Listo. El horario quedó guardado y se aplicará en $okTotal de $total computadora(s) conectada(s).";
                } else {
                    $mensajeExito = 'Listo. El horario quedó guardado. Las computadoras lo tomarán al encenderse o al vincularse.';
                }
            }
        } elseif ($accion === 'agregar_cliente') {
            if (!$esAdmin) {
                $errores[] = 'No tienes permisos para administrar computadoras.';
            } else {
                $nombre = (string) ($_POST['nombreEquipo'] ?? '');
                $url = (string) ($_POST['urlNotificacion'] ?? '');
                $res = $repo->registrarCliente($nombre, $url);
                if (!$res['ok']) {
                    $errores[] = (string) ($res['error'] ?? 'No se pudo agregar la computadora.');
                } else {
                    $mensajeExito = 'La computadora quedó en la lista.';
                }
            }
        } elseif ($accion === 'eliminar_cliente') {
            if (!$esAdmin) {
                $errores[] = 'No tienes permisos para administrar computadoras.';
            } else {
                $id = (string) ($_POST['clienteId'] ?? '');
                if ($id !== '') {
                    $repo->eliminarCliente($id);
                    $mensajeExito = 'Quitamos esa computadora de la lista. Si alguien vuelve a abrir el programa, puede aparecer de nuevo.';
                }
            }
        } elseif ($accion === 'probar_notificaciones') {
            if (!$esAdmin) {
                $errores[] = 'No tienes permisos para comprobar computadoras.';
            } else {
                $clientes = $repo->obtenerClientes();
                $configActual = $repo->obtenerConfig();
                $reporteNotificacion = $notificador->notificarTodos($clientes, $configActual);
                if ($reporteNotificacion !== []) {
                    $repo->actualizarEstadoClientes($reporteNotificacion);
                    $okCount = count(array_filter($reporteNotificacion, static fn (array $r): bool => $r['ok']));
                    $total = count($reporteNotificacion);
                    $mensajeExito = $okCount === $total
                        ? "Comprobación lista: las $total computadoras recibieron el aviso."
                        : "Comprobación lista: $okCount de $total computadoras recibieron el aviso. Las demás no tenían el programa abierto o estaban apagadas.";
                } else {
                    $errores[] = 'Todavía no hay computadoras en la lista para comprobar.';
                }
            }
        }
    }
}

$configActual = $repo->obtenerConfig();
$clientes = $repo->obtenerClientes();
$csrfToken = Auth::csrfToken();
$usuarioActual = (string) ($_SESSION['pausas_admin_usuario'] ?? 'admin');

$duracionSeg = (int) $configActual['duracionSegundos'];
$presetsDuracion = [180, 300, 600, 15];
$duracionEsPreset = in_array($duracionSeg, $presetsDuracion, true);

function tiempoRelativo(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return 'sin fecha';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return $iso;
    }
    $diff = time() - $ts;
    if ($diff < 45) {
        return 'hace un momento';
    }
    if ($diff < 3600) {
        $m = max(1, (int) floor($diff / 60));
        return $m === 1 ? 'hace 1 minuto' : "hace $m minutos";
    }
    if ($diff < 86400) {
        $h = (int) floor($diff / 3600);
        return $h === 1 ? 'hace 1 hora' : "hace $h horas";
    }
    $d = (int) floor($diff / 86400);
    if ($d === 1) {
        return 'ayer';
    }
    if ($d < 7) {
        return "hace $d días";
    }
    return date('d/m/Y H:i', $ts);
}

function campoDeError(string $err): string
{
    $t = function_exists('mb_strtolower') ? mb_strtolower($err) : strtolower($err);
    if (str_contains($t, 'hora')) {
        return 'horario';
    }
    if (str_contains($t, 'día') || str_contains($t, 'dia')) {
        return 'dias';
    }
    if (str_contains($t, 'pausa debe durar') || str_contains($t, 'duración') || str_contains($t, 'duracion')) {
        return 'duracion';
    }
    if (str_contains($t, 'aplazamiento') || str_contains($t, 'pospon')) {
        return 'posponer';
    }
    return '';
}

function estadoComputadora(array $cliente): array
{
    $ok = $cliente['ultimoEnvioOk'] ?? null;
    if ($ok === true) {
        return [
            'clase' => 'ok',
            'texto' => 'Recibió el horario',
            'marca' => '✓',
        ];
    }
    if ($ok === false) {
        return [
            'clase' => 'fail',
            'texto' => 'No se pudo avisar (apagada o sin el programa abierto)',
            'marca' => '!',
        ];
    }
    return [
        'clase' => 'wait',
        'texto' => 'Aún no se ha comprobado',
        'marca' => '·',
    ];
}

$erroresPorCampo = [];
foreach ($errores as $err) {
    $campo = campoDeError($err);
    if ($campo !== '') {
        $erroresPorCampo[$campo][] = $err;
    }
}

$computadorasOk = 0;
$computadorasFail = 0;
foreach ($clientes as $c) {
    if (($c['ultimoEnvioOk'] ?? null) === true) {
        $computadorasOk++;
    } elseif (($c['ultimoEnvioOk'] ?? null) === false) {
        $computadorasFail++;
    }
}

$rutaExeDescarga = __DIR__ . DIRECTORY_SEPARATOR . 'descargas' . DIRECTORY_SEPARATOR . 'PausasActivas.exe';
$exeDisponible = is_file($rutaExeDescarga) && is_readable($rutaExeDescarga);
$exeTamanoMb = $exeDisponible ? round(filesize($rutaExeDescarga) / (1024 * 1024), 1) : 0;
$exeFecha = $exeDisponible ? date('d/m/Y H:i', (int) filemtime($rutaExeDescarga)) : '';
$schemeActual = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$urlServidorDefecto = $schemeActual . '://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080');

$vistasValidas = $esAdmin ? ['horarios', 'computadores', 'descargar'] : ['horarios'];
$vistaSolicitada = (string) ($_POST['vista'] ?? $_GET['vista'] ?? '');
if ($esAdmin && $vistaSolicitada === '' && in_array((string) ($_POST['accion'] ?? ''), ['agregar_cliente', 'eliminar_cliente', 'probar_notificaciones'], true)) {
    $vistaSolicitada = 'computadores';
}
$vistaActiva = in_array($vistaSolicitada, $vistasValidas, true) ? $vistaSolicitada : 'horarios';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Horario de pausas activas</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <a class="skip-link" href="#contenido">Saltar al horario</a>

    <header class="masthead">
        <div class="container masthead-inner">
            <div class="masthead-id">
                <p class="org">Seguridad y salud en el trabajo</p>
                <h1>Horario de pausas activas</h1>
            </div>
            <div class="masthead-meta">
                <p class="status-line">
                    <span class="status-mark" aria-hidden="true">●</span>
                    Horario vigente <?= htmlspecialchars(tiempoRelativo((string) $configActual['actualizadoEn']), ENT_QUOTES, 'UTF-8') ?>
                    <?php if ($esAdmin): ?>
                        · <?= count($clientes) === 1 ? '1 computadora' : count($clientes) . ' computadoras' ?>
                    <?php endif; ?>
                </p>
                <p class="session-line">
                    Sesión de <?= htmlspecialchars($usuarioActual, ENT_QUOTES, 'UTF-8') ?> (<?= $esAdmin ? 'Administrador' : 'Usuario' ?>)
                    · <a href="logout.php">Cerrar sesión</a>
                </p>
            </div>
        </div>
    </header>

    <?php if ($esAdmin): ?>
        <nav class="navbar" aria-label="Secciones del panel">
            <div class="container navbar-inner">
                <a href="index.php?vista=horarios"
                   class="nav-link<?= $vistaActiva === 'horarios' ? ' is-active' : '' ?>"
                   data-vista-tab="horarios"
                   <?= $vistaActiva === 'horarios' ? 'aria-current="page"' : '' ?>>
                    Horarios y pausas
                </a>
                <a href="index.php?vista=computadores"
                   class="nav-link<?= $vistaActiva === 'computadores' ? ' is-active' : '' ?>"
                   data-vista-tab="computadores"
                   <?= $vistaActiva === 'computadores' ? 'aria-current="page"' : '' ?>>
                    Computadores vinculados
                    <span class="nav-count" id="nav-count-pcs"><?= count($clientes) ?></span>
                </a>
                <a href="index.php?vista=descargar"
                   class="nav-link<?= $vistaActiva === 'descargar' ? ' is-active' : '' ?>"
                   data-vista-tab="descargar"
                   <?= $vistaActiva === 'descargar' ? 'aria-current="page"' : '' ?>>
                    Descargar aplicativo (.exe)
                </a>
            </div>
        </nav>
    <?php endif; ?>

    <main id="contenido" class="container page">
        <?php if ($mensajeExito !== ''): ?>
            <div class="notice notice-ok" role="status">
                <span class="notice-mark" aria-hidden="true">✓</span>
                <p><?= htmlspecialchars($mensajeExito, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        <?php endif; ?>

        <?php if ($errores !== []): ?>
            <div class="notice notice-error" role="alert" id="resumen-errores">
                <span class="notice-mark" aria-hidden="true">!</span>
                <div>
                    <p><strong>No se pudo guardar.</strong> Revisa estos puntos:</p>
                    <ul>
                        <?php foreach ($errores as $err): ?>
                            <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($reporteNotificacion !== []): ?>
            <section class="notice notice-report" aria-labelledby="titulo-comprobacion">
                <h2 id="titulo-comprobacion">Resultado de la comprobación</h2>
                <ul class="check-list">
                    <?php foreach ($reporteNotificacion as $item): ?>
                        <li class="<?= $item['ok'] ? 'is-ok' : 'is-fail' ?>">
                            <span class="notice-mark" aria-hidden="true"><?= $item['ok'] ? '✓' : '!' ?></span>
                            <span>
                                <strong><?= htmlspecialchars($item['nombreEquipo'], ENT_QUOTES, 'UTF-8') ?></strong>
                                — <?= $item['ok'] ? 'recibió el aviso' : 'no se pudo avisar' ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <div class="vista-panel" data-vista-panel="horarios" <?= $vistaActiva === 'horarios' ? '' : 'hidden' ?>>
            <p class="aviso-jornada" id="resultado-vivo" aria-live="polite"></p>
            <p class="aviso-pendiente" id="aviso-pendiente" hidden>
                Estás editando. Estos cambios todavía no llegan a las computadoras.
            </p>

            <form method="post" action="index.php?vista=horarios" id="form-config" class="panel">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="vista" value="horarios">
                <input type="hidden" name="accion" value="guardar_config">
                <input type="hidden" name="horas_json" id="horas-json-input" value="<?= htmlspecialchars(json_encode($configActual['horasPausa']), ENT_QUOTES, 'UTF-8') ?>">

                <section class="block" aria-labelledby="titulo-cuando" id="seccion-horario">
                    <h2 id="titulo-cuando">A qué horas aparece la pausa</h2>
                    <p class="lead">Toca una hora para marcarla o quitarla. Las personas verán la ventana de estiramiento a esas horas.</p>
                    <?php if (!empty($erroresPorCampo['horario'])): ?>
                        <p class="field-error" id="error-horario"><?= htmlspecialchars($erroresPorCampo['horario'][0], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>

                    <div class="plantillas">
                        <div class="plantillas-cabeza">
                            <p class="plantillas-label">Horarios habituales (reglas guardadas)</p>
                            <button type="button" class="btn btn-quiet btn-sm" id="btn-agregar-bloque">+ Agregar bloque</button>
                        </div>
                        <div class="plantillas-lista" id="plantillas-lista"></div>
                    </div>

                    <p class="leyenda">
                        <span><i class="muestra muestra-si" aria-hidden="true"></i> Hay pausa</span>
                        <span><i class="muestra muestra-no" aria-hidden="true"></i> Sin pausa</span>
                    </p>

                    <div id="schedule-grid"></div>

                    <div class="hora-suelta">
                        <label for="nueva-hora-input">Otra hora (si no está en la grilla)</label>
                        <div class="hora-suelta-row">
                            <input type="time" id="nueva-hora-input" value="10:30">
                            <button type="button" class="btn btn-quiet" id="btn-agregar-hora">Añadir esa hora</button>
                            <button type="button" class="btn btn-text" id="btn-limpiar-horas">Quitar todas las horas</button>
                        </div>
                    </div>
                </section>

                <section class="block" aria-labelledby="titulo-dias" id="seccion-dias">
                    <h2 id="titulo-dias">Qué días de la semana</h2>
                    <p class="lead">Las pausas solo salen en los días marcados. En los demás, el programa permanece en silencio.</p>
                    <?php if (!empty($erroresPorCampo['dias'])): ?>
                        <p class="field-error" id="error-dias"><?= htmlspecialchars($erroresPorCampo['dias'][0], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <div class="dias">
                        <?php foreach (RepositorioConfig::DIAS_VALIDOS as $claveEn => $etiquetaEs): ?>
                            <?php $marcado = in_array($claveEn, $configActual['diasLaborables'], true); ?>
                            <label class="dia">
                                <input type="checkbox" name="diasLaborables[]" value="<?= htmlspecialchars($claveEn, ENT_QUOTES, 'UTF-8') ?>" <?= $marcado ? 'checked' : '' ?> class="day-checkbox">
                                <span><?= htmlspecialchars($etiquetaEs, ENT_QUOTES, 'UTF-8') ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="block" aria-labelledby="titulo-como">
                    <h2 id="titulo-como">Cómo es cada pausa</h2>
                    <p class="lead">Define cuánto dura la ventana y qué pasa si alguien necesita esperar un rato.</p>

                    <fieldset class="fieldset" id="seccion-duracion">
                        <legend>Duración</legend>
                        <?php if (!empty($erroresPorCampo['duracion'])): ?>
                            <p class="field-error" id="error-duracion"><?= htmlspecialchars($erroresPorCampo['duracion'][0], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                        <div class="opciones">
                            <label class="opcion">
                                <input type="radio" name="duracion_ui" value="180" <?= $duracionSeg === 180 ? 'checked' : '' ?>>
                                <span>3 minutos</span>
                            </label>
                            <label class="opcion">
                                <input type="radio" name="duracion_ui" value="300" <?= $duracionSeg === 300 ? 'checked' : '' ?>>
                                <span>5 minutos <em>habitual en oficina</em></span>
                            </label>
                            <label class="opcion">
                                <input type="radio" name="duracion_ui" value="600" <?= $duracionSeg === 600 ? 'checked' : '' ?>>
                                <span>10 minutos</span>
                            </label>
                            <label class="opcion">
                                <input type="radio" name="duracion_ui" value="15" <?= $duracionSeg === 15 ? 'checked' : '' ?>>
                                <span>Prueba corta (15 segundos)</span>
                            </label>
                            <label class="opcion">
                                <input type="radio" name="duracion_ui" value="otro" <?= $duracionEsPreset ? '' : 'checked' ?>>
                                <span>Otra</span>
                            </label>
                        </div>
                        <div class="otra-duracion" id="otra-duracion" <?= $duracionEsPreset ? 'hidden' : '' ?>>
                            <label for="duracion-minutos">Minutos de pausa</label>
                            <input type="number" id="duracion-minutos" min="1" max="60" value="<?= max(1, (int) round($duracionSeg / 60)) ?>">
                        </div>
                        <input type="hidden" name="duracionSegundos" id="duracionSegundos" value="<?= $duracionSeg ?>">
                    </fieldset>

                    <div class="dos-campos">
                        <label class="campo" for="posponerMinutos">
                            <span>Si pospone, cuántos minutos espera</span>
                            <?php if (!empty($erroresPorCampo['posponer'])): ?>
                                <span class="field-error" id="error-posponer"><?= htmlspecialchars($erroresPorCampo['posponer'][0], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                            <input type="number" name="posponerMinutos" id="posponerMinutos" min="1" max="60" value="<?= (int) $configActual['posponerMinutos'] ?>" required>
                        </label>
                        <label class="campo" for="maxPosposiciones">
                            <span>Veces que puede posponer (0 = no puede)</span>
                            <input type="number" name="maxPosposiciones" id="maxPosposiciones" min="0" max="10" value="<?= (int) $configActual['maxPosposiciones'] ?>" required>
                        </label>
                    </div>
                </section>

                <div class="barra-guardar">
                    <button type="button" class="btn btn-quiet" id="btn-descartar" disabled>Descartar cambios</button>
                    <button type="submit" class="btn btn-primary" id="btn-guardar">Guardar y aplicar a las computadoras</button>
                </div>
            </form>
        </div>

        <?php if ($esAdmin): ?>
            <div class="vista-panel vista-stack" data-vista-panel="computadores" <?= $vistaActiva === 'computadores' ? '' : 'hidden' ?>>
                <section class="ficha ficha-pruebas" id="apartado-pruebas" aria-labelledby="titulo-pruebas">
                    <div class="pruebas-cabeza">
                        <div>
                            <span class="etiqueta-pruebas">Solo para pruebas</span>
                            <h2 id="titulo-pruebas">Computadores vinculados — Conexión y alerta SST</h2>
                            <p class="lead">Comprueba en tiempo real si el programa está abierto y conectado en tu PC, y lanza la alerta de pausa activa al instante con la configuración actual.</p>
                        </div>
                        <div class="pruebas-acciones-globales">
                            <button type="button" class="btn btn-quiet" id="btn-verificar-conexion">Verificar conexión</button>
                            <button type="button" class="btn btn-quiet" id="btn-vincular-local">Vincular este PC (127.0.0.1:5055)</button>
                        </div>
                    </div>

                    <div id="pruebas-feedback" class="notice notice-ok" hidden role="status">
                        <span class="notice-mark" aria-hidden="true">✓</span>
                        <p id="pruebas-feedback-texto"></p>
                    </div>

                    <div id="lista-pruebas-pc" class="pruebas-grid">
                        <?php if ($clientes === []): ?>
                            <p class="vacio" id="pruebas-vacio">
                                No hay computadores vinculados todavía. Abre <code>PausasActivas.exe</code> en tu PC (se registra solo) o pulsa <strong>Vincular este PC (127.0.0.1:5055)</strong>.
                            </p>
                        <?php else: ?>
                            <?php foreach ($clientes as $cliente): ?>
                                <?php $cid = (string) ($cliente['id'] ?? ''); ?>
                                <article class="pc-prueba" data-cliente-id="<?= htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') ?>">
                                    <div class="pc-prueba-info">
                                        <div class="pc-prueba-titulo">
                                            <strong><?= htmlspecialchars((string) $cliente['nombreEquipo'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="pill-conexion is-checking" data-estado-pill>Verificando conexión…</span>
                                        </div>
                                    </div>
                                    <div class="pc-prueba-acciones">
                                        <button type="button" class="btn btn-primary btn-lanzar-alerta" data-id="<?= htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') ?>">
                                            Lanzar alerta SST
                                        </button>
                                        <button type="button" class="btn btn-quiet btn-sync-uno" data-id="<?= htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') ?>">
                                            Sincronizar horario
                                        </button>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                <details class="pruebas-manual">
                    <summary>Vincular otro PC manualmente (IP / puerto de red local)</summary>
                    <form id="form-vincular-manual" class="pruebas-manual-form">
                        <input type="text" id="manual-nombre" placeholder="Nombre del equipo (ej. PC-Pruebas)" value="PC-Pruebas" required>
                        <input type="url" id="manual-url" placeholder="http://127.0.0.1:5055/api/notificar" value="http://127.0.0.1:5055/api/notificar" required>
                        <button type="submit" class="btn btn-quiet">Vincular</button>
                    </form>
                </details>
            </section>

            <section class="ficha" aria-labelledby="titulo-pcs">
                <div class="ficha-cabeza">
                    <h2 id="titulo-pcs">Historial de computadoras registradas</h2>
                    <form method="post" action="index.php?vista=computadores">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="vista" value="computadores">
                        <input type="hidden" name="accion" value="probar_notificaciones">
                        <button type="submit" class="btn btn-quiet" <?= $clientes === [] ? 'disabled' : '' ?>>Comprobar si reciben el horario</button>
                    </form>
                </div>
                <p class="lead">
                    <?php if ($clientes === []): ?>
                        Todavía no hay ninguna.
                    <?php elseif ($computadorasFail > 0): ?>
                        <?= $computadorasOk ?> recibieron el horario la última vez; <?= $computadorasFail ?> no respondieron.
                    <?php else: ?>
                        <?= count($clientes) === 1 ? 'Hay 1 computadora en la lista.' : 'Hay ' . count($clientes) . ' computadoras en la lista.' ?>
                    <?php endif; ?>
                </p>

                <?php if ($clientes === []): ?>
                    <p class="vacio">Cuando alguien abra el programa de pausas en su PC, esa computadora aparecerá aquí sola.</p>
                <?php else: ?>
                    <ul class="lista-pc">
                        <?php foreach ($clientes as $cliente): ?>
                            <?php $estado = estadoComputadora($cliente); ?>
                            <li class="pc pc-<?= htmlspecialchars($estado['clase'], ENT_QUOTES, 'UTF-8') ?>">
                                <div>
                                    <strong><?= htmlspecialchars((string) $cliente['nombreEquipo'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <p class="pc-estado">
                                        <span aria-hidden="true"><?= htmlspecialchars($estado['marca'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?= htmlspecialchars($estado['texto'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                    <?php if (!empty($cliente['ultimoContacto'])): ?>
                                        <p class="pc-meta">Vista <?= htmlspecialchars(tiempoRelativo((string) $cliente['ultimoContacto']), ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endif; ?>
                                </div>
                                <form method="post" action="index.php?vista=computadores" class="form-quitar" data-nombre="<?= htmlspecialchars((string) $cliente['nombreEquipo'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="vista" value="computadores">
                                    <input type="hidden" name="accion" value="eliminar_cliente">
                                    <input type="hidden" name="clienteId" value="<?= htmlspecialchars((string) $cliente['id'], ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-text">Quitar de la lista</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>

        <div class="vista-panel" data-vista-panel="descargar" <?= $vistaActiva === 'descargar' ? '' : 'hidden' ?>>
            <section class="ficha ficha-descarga" id="apartado-descarga" aria-labelledby="titulo-descarga">
            <div class="pruebas-cabeza">
                <div>
                    <span class="etiqueta-pruebas">Instalación en Windows</span>
                    <h2 id="titulo-descarga">Descargar aplicativo de escritorio (.exe)</h2>
                    <p class="lead">
                        Descarga el ejecutable autocontenido para Windows 10/11 (no requiere instalar .NET) o el paquete <strong>.zip</strong> ya configurado para conectarse a este servidor.
                    </p>
                </div>
            </div>

            <div class="apikey-box">
                <div class="apikey-info">
                    <strong>Clave de conexión (API Key)</strong>
                    <span class="pc-prueba-detalle">Úsala en la ventana <em>Estado y conexión</em> del aplicativo si descargas solo el <code>.exe</code>.</span>
                </div>
                <div class="apikey-controles">
                    <input type="password" id="campo-apikey" value="<?= htmlspecialchars((string) ($configApp['api_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" readonly aria-label="API Key del servidor">
                    <button type="button" class="btn btn-quiet btn-sm" id="btn-toggle-apikey">Mostrar</button>
                    <button type="button" class="btn btn-quiet btn-sm" id="btn-copiar-apikey">Copiar API Key</button>
                </div>
            </div>

            <?php if (!$exeDisponible): ?>
                <p class="vacio">
                    El ejecutable todavía no está generado en <code>web/descargas/PausasActivas.exe</code>. Ejecuta <code>scripts/publicar_exe.ps1</code> en el servidor para compilarlo.
                </p>
            <?php else: ?>
                <div class="descarga-grid">
                    <div class="descarga-card">
                        <strong>Paquete listo para otras computadoras (.zip)</strong>
                        <p class="pc-prueba-detalle">
                            Incluye <code>PausasActivas.exe</code>, <code>api.json</code> preconfigurado con la dirección de este servidor y la clave API, más el horario vigente (<code>config.json</code>).
                        </p>
                        <form method="get" action="descargar.php" class="descarga-zip-form">
                            <input type="hidden" name="tipo" value="zip">
                            <label class="campo">
                                <span>Dirección del servidor que usarán los equipos</span>
                                <input type="url" name="url" value="<?= htmlspecialchars($urlServidorDefecto, ENT_QUOTES, 'UTF-8') ?>" placeholder="http://192.168.1.10:8080" required>
                            </label>
                            <button type="submit" class="btn btn-primary">Descargar paquete listo (.zip)</button>
                        </form>
                    </div>

                    <div class="descarga-card">
                        <strong>Solo el ejecutable (.exe)</strong>
                        <p class="pc-prueba-detalle">
                            Archivo único <code>PausasActivas.exe</code> (<?= number_format($exeTamanoMb, 1) ?> MB · compilado el <?= htmlspecialchars($exeFecha, ENT_QUOTES, 'UTF-8') ?>). Si lo abres sin <code>api.json</code>, podrás escribir la URL del servidor desde la ventana de conexión.
                        </p>
                        <div class="descarga-acciones">
                            <a href="descargar.php?tipo=exe" class="btn btn-quiet">Descargar PausasActivas.exe</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            </section>
        </div>
        <?php endif; ?>
    </main>

    <dialog id="dialogo-bloque" class="dialogo dialogo-bloque" aria-labelledby="dialogo-bloque-titulo">
        <form id="form-bloque" method="dialog">
            <h2 id="dialogo-bloque-titulo">Nuevo bloque de horario</h2>
            <p class="field-error" id="bloque-error" hidden></p>
            <label class="campo">
                <span>Nombre del bloque o empresa</span>
                <input type="text" id="bloque-nombre" maxlength="80" required placeholder="Ej. Turno mañana / Empresa X">
            </label>
            <label class="campo">
                <span>Horas de pausa (separadas por coma, formato HH:MM)</span>
                <input type="text" id="bloque-horas" required placeholder="08:00, 10:00, 12:00, 14:00, 16:00">
            </label>
            <fieldset class="fieldset">
                <legend>Días laborables</legend>
                <div class="dias dias-compacto">
                    <?php foreach (RepositorioConfig::DIAS_VALIDOS as $claveEn => $etiquetaEs): ?>
                        <label class="dia">
                            <input type="checkbox" class="bloque-dia" value="<?= htmlspecialchars($claveEn, ENT_QUOTES, 'UTF-8') ?>">
                            <span><?= htmlspecialchars($etiquetaEs, ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="dos-campos">
                <label class="campo">
                    <span>Duración de pausa (segundos)</span>
                    <input type="number" id="bloque-duracion" min="5" max="3600" required>
                </label>
                <label class="campo">
                    <span>Posponer (minutos)</span>
                    <input type="number" id="bloque-posponer" min="1" max="60" required>
                </label>
            </div>
            <label class="campo">
                <span>Veces que puede posponer (0 = no puede)</span>
                <input type="number" id="bloque-max-posponer" min="0" max="10" required>
            </label>
            <div class="dialogo-acciones">
                <button type="button" class="btn btn-danger" id="bloque-eliminar" hidden>Eliminar</button>
                <button type="button" class="btn btn-quiet" id="bloque-cancelar">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="bloque-guardar">Guardar bloque</button>
            </div>
        </form>
    </dialog>

    <dialog id="dialogo-quitar" class="dialogo">
        <p id="dialogo-quitar-texto"></p>
        <div class="dialogo-acciones">
            <button type="button" class="btn btn-quiet" id="dialogo-cancelar">Cancelar</button>
            <button type="button" class="btn btn-danger" id="dialogo-confirmar">Quitar de la lista</button>
        </div>
    </dialog>

    <script>
        window.__PAUSAS_CSRF__ = <?= json_encode($csrfToken, JSON_UNESCAPED_UNICODE) ?>;
        window.__PAUSAS_INICIAL__ = {
            horas: <?= json_encode($configActual['horasPausa'], JSON_UNESCAPED_UNICODE) ?>,
            duracion: <?= $duracionSeg ?>,
            posponer: <?= (int) $configActual['posponerMinutos'] ?>,
            maxPosponer: <?= (int) $configActual['maxPosposiciones'] ?>,
            dias: <?= json_encode($configActual['diasLaborables'], JSON_UNESCAPED_UNICODE) ?>
        };
    </script>
    <script src="assets/app.js"></script>
</body>
</html>
