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
        $error = 'Sesión expirada. Intenta nuevamente.';
    } elseif (Auth::verificarCredenciales($usuario, $clave, $configApp)) {
        session_regenerate_id(true);
        $_SESSION['pausas_admin_autenticado'] = true;
        $_SESSION['pausas_admin_usuario'] = $usuario;
        header('Location: index.php');
        exit;
    } else {
        $error = 'Usuario o contraseña incorrectos.';
    }
}

$csrfToken = Auth::csrfToken();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso Administrador — Pausas Activas</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-page">
    <main class="login-card">
        <div class="brand-badge">PAUSAS ACTIVAS · SST</div>
        <h1>Panel de Administración</h1>
        <p class="subtitle">Inicia sesión para configurar los horarios, días laborables y tiempos de las pausas.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="post" action="login.php" class="stack">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <label class="field">
                <span>Usuario</span>
                <input type="text" name="usuario" value="<?= htmlspecialchars($usuario, ENT_QUOTES, 'UTF-8') ?>" required autofocus>
            </label>

            <label class="field">
                <span>Contraseña</span>
                <input type="password" name="clave" required>
            </label>

            <button type="submit" class="btn btn-primary btn-full">Ingresar al panel</button>
        </form>

        <p class="hint">Credenciales por defecto en desarrollo: <code>admin</code> / <code>admin123</code> (configurables en <code>web/config/app.php</code>).</p>
    </main>
</body>
</html>
