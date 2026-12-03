<?php

declare(strict_types=1);

return [
    'admin_user' => getenv('PAUSAS_ADMIN_USER') ?: 'admin',
    // Para producción, cambia esta contraseña o define PAUSAS_ADMIN_PASS_HASH / PAUSAS_ADMIN_PASS.
    'admin_pass' => getenv('PAUSAS_ADMIN_PASS') ?: 'admin123',
    'admin_pass_hash' => getenv('PAUSAS_ADMIN_PASS_HASH') ?: '',
    'api_key' => getenv('PAUSAS_API_KEY') ?: 'pausas-activas-dev-key-2026',
    'storage_dir' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage',
    'timeout_notificacion_seg' => 2,
];
