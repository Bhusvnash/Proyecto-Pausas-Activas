<?php

declare(strict_types=1);

$configApp = require __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'Auth.php';

if (Auth::estaAutenticado()) {
    header('Location: index.php');
    exit;
}

$error = '';
$usuario = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $usuario = trim((string) ($_POST['usuario'] ?? ''));
    $clave = (string) ($_POST['clave'] ?? '');
    $csrf = (string) ($_POST['csrf_token'] ?? '');

    if (!Auth::validarCsrf($csrf)) {
        $error = 'La página estuvo abierta demasiado tiempo. Recárgala e inténtalo de nuevo.';
    } elseif (($cuenta = Auth::verificarUsuario($usuario, $clave, $configApp)) !== null) {
        session_regenerate_id(true);
        $_SESSION['pausas_admin_autenticado'] = true;
        $_SESSION['pausas_admin_usuario'] = $cuenta['usuario'];
        $_SESSION['pausas_admin_rol'] = $cuenta['rol'];
        header('Location: index.php');
        exit;
    } else {
        $error = 'El usuario o la contraseña no coinciden. Revisa y vuelve a intentar.';
    }
}

$csrfToken = Auth::csrfToken();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entrar al horario de pausas activas</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-body">
    <main class="login-sheet">
        <p class="org">Seguridad y salud en el trabajo</p>
        <h1>Horario de pausas activas</h1>
        <p class="login-lead">Entra para definir a qué horas las personas verán la pausa de estiramiento en su computadora.</p>

        <?php if ($error !== ''): ?>
            <div class="notice notice-error" role="alert">
                <span class="notice-mark" aria-hidden="true">!</span>
                <p><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="login.php" class="login-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <label class="campo">
                <span>Usuario</span>
                <input type="text" name="usuario" value="<?= htmlspecialchars($usuario, ENT_QUOTES, 'UTF-8') ?>" required autocomplete="username" autofocus>
            </label>

            <label class="campo">
                <span>Contraseña</span>
                <input type="password" name="clave" required autocomplete="current-password">
            </label>

            <button type="submit" class="btn btn-primary btn-block">Entrar al horario</button>
        </form>

        <p class="login-ayuda">Si no tienes usuario, pídelo a sistemas.</p>
    </main>
</body>
</html>
