<?php

declare(strict_types=1);

return [
    // Cuenta administrador: acceso completo (horarios, computadores vinculados y descarga del aplicativo)
    'admin_user' => getenv('PAUSAS_ADMIN_USER') ?: 'admin',
    'admin_pass' => getenv('PAUSAS_ADMIN_PASS') ?: 'admin123',
    'admin_pass_hash' => getenv('PAUSAS_ADMIN_PASS_HASH') ?: '',

    // Cuenta usuario estándar: solo muestra y gestiona el apartado de Horarios y pausas
    'usuario_user' => getenv('PAUSAS_USER_NAME') ?: 'usuario',
    'usuario_pass' => getenv('PAUSAS_USER_PASS') ?: 'usuario123',
    'usuario_pass_hash' => getenv('PAUSAS_USER_PASS_HASH') ?: '',

    'api_key' => getenv('PAUSAS_API_KEY') ?: 'pausas-activas-dev-key-2026',
    'storage_dir' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage',
    'timeout_notificacion_seg' => 2,
];
