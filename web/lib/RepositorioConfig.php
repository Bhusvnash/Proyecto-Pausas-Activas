<?php

declare(strict_types=1);

final class RepositorioConfig
{
    public const DIAS_VALIDOS = [
        'Monday' => 'Lunes',
        'Tuesday' => 'Martes',
        'Wednesday' => 'Miércoles',
        'Thursday' => 'Jueves',
        'Friday' => 'Viernes',
        'Saturday' => 'Sábado',
        'Sunday' => 'Domingo',
    ];

    private string $storageDir;
    private string $archivoConfig;
    private string $archivoClientes;

    public function __construct(string $storageDir)
    {
        $this->storageDir = $storageDir;
        $this->archivoConfig = $storageDir . DIRECTORY_SEPARATOR . 'configuracion.json';
        $this->archivoClientes = $storageDir . DIRECTORY_SEPARATOR . 'clientes.json';

        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0775, true);
        }
    }

    public static function configuracionPorDefecto(): array
    {
        return [
            'version' => 1,
            'actualizadoEn' => date(DATE_ATOM),
            'horasPausa' => ['08:00', '10:00', '12:00', '14:00', '16:00'],
            'diasLaborables' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            'duracionSegundos' => 300,
            'posponerMinutos' => 10,
            'maxPosposiciones' => 2,
        ];
    }

    public function obtenerConfig(): array
    {
        if (!file_exists($this->archivoConfig)) {
            $defecto = self::configuracionPorDefecto();
            $this->escribirJson($this->archivoConfig, $defecto);
            return $defecto;
        }

        $contenido = file_get_contents($this->archivoConfig);
        if ($contenido === false) {
            return self::configuracionPorDefecto();
        }

        $datos = json_decode($contenido, true);
        if (!is_array($datos)) {
            return self::configuracionPorDefecto();
        }

        return array_merge(self::configuracionPorDefecto(), $datos);
    }

    /**
     * @return array{ok: bool, errores: string[], config?: array}
     */
    public function validarYGuardarConfig(array $entrada): array
    {
        $errores = [];
        $actual = $this->obtenerConfig();

        $horasRaw = $entrada['horasPausa'] ?? [];
        if (is_string($horasRaw)) {
            $horasRaw = preg_split('/[\s,;]+/', trim($horasRaw)) ?: [];
        }
        if (!is_array($horasRaw)) {
            $horasRaw = [];
        }

        $horasLimpias = [];
        foreach ($horasRaw as $hora) {
            $texto = trim((string) $hora);
            if ($texto === '') {
                continue;
            }
            if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $texto, $m)) {
                $errores[] = "La hora \"$texto\" no se entiende. Usa el formato 08:00 (de 00:00 a 23:59).";
                continue;
            }
            $normalizada = sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
            $horasLimpias[$normalizada] = $normalizada;
        }
        $horasOrdenadas = array_values($horasLimpias);
        sort($horasOrdenadas, SORT_STRING);

        if (count($horasOrdenadas) === 0) {
            $errores[] = 'Elige al menos una hora de la jornada para las pausas.';
        }

        $diasRaw = $entrada['diasLaborables'] ?? [];
        if (!is_array($diasRaw)) {
            $diasRaw = [];
        }

        $ordenDias = array_keys(self::DIAS_VALIDOS);
        $diasLimpios = [];
        foreach ($diasRaw as $dia) {
            $texto = trim((string) $dia);
            if (!array_key_exists($texto, self::DIAS_VALIDOS)) {
                $errores[] = "El día \"$texto\" no está en la lista.";
                continue;
            }
            $diasLimpios[$texto] = true;
        }

        $diasOrdenados = array_values(array_filter(
            $ordenDias,
            static fn (string $d): bool => isset($diasLimpios[$d])
        ));

        if (count($diasOrdenados) === 0) {
            $errores[] = 'Marca al menos un día de la semana.';
        }

        $duracionSegundos = filter_var($entrada['duracionSegundos'] ?? null, FILTER_VALIDATE_INT);
        if ($duracionSegundos === false || $duracionSegundos < 5 || $duracionSegundos > 3600) {
            $errores[] = 'Cada pausa debe durar entre 5 segundos y 1 hora.';
        }

        $posponerMinutos = filter_var($entrada['posponerMinutos'] ?? null, FILTER_VALIDATE_INT);
        if ($posponerMinutos === false || $posponerMinutos < 1 || $posponerMinutos > 60) {
            $errores[] = 'El aplazamiento debe ser de 1 a 60 minutos.';
        }

        $maxPosposiciones = filter_var($entrada['maxPosposiciones'] ?? null, FILTER_VALIDATE_INT);
        if ($maxPosposiciones === false || $maxPosposiciones < 0 || $maxPosposiciones > 10) {
            $errores[] = 'Se puede posponer de 0 a 10 veces (0 = no se puede posponer).';
        }

        if ($errores !== []) {
            return ['ok' => false, 'errores' => $errores];
        }

        $nueva = [
            'version' => ((int) ($actual['version'] ?? 0)) + 1,
            'actualizadoEn' => date(DATE_ATOM),
            'horasPausa' => $horasOrdenadas,
            'diasLaborables' => $diasOrdenados,
            'duracionSegundos' => (int) $duracionSegundos,
            'posponerMinutos' => (int) $posponerMinutos,
            'maxPosposiciones' => (int) $maxPosposiciones,
        ];

        $this->escribirJson($this->archivoConfig, $nueva);

        return ['ok' => true, 'errores' => [], 'config' => $nueva];
    }

    public function obtenerClientes(): array
    {
        if (!file_exists($this->archivoClientes)) {
            return [];
        }

        $contenido = file_get_contents($this->archivoClientes);
        if ($contenido === false) {
            return [];
        }

        $datos = json_decode($contenido, true);
        return is_array($datos) ? array_values($datos) : [];
    }

    /**
     * @return array{ok: bool, error?: string, cliente?: array}
     */
    public function registrarCliente(string $nombreEquipo, string $urlNotificacion): array
    {
        $nombreLimpio = trim($nombreEquipo);
        if ($nombreLimpio === '') {
            $nombreLimpio = 'Equipo-Windows';
        }

        $urlLimpia = trim($urlNotificacion);
        if (!self::esUrlHttpValida($urlLimpia)) {
            return ['ok' => false, 'error' => 'La dirección debe ser válida (ej. http://127.0.0.1:5055/api/notificar o http://192.168.1.50:5055/api/notificar). No uses 0.0.0.0.'];
        }

        $clientes = $this->obtenerClientes();
        $id = sha1(strtolower($urlLimpia));
        $ahora = date(DATE_ATOM);

        $encontrado = false;
        foreach ($clientes as &$cliente) {
            if (($cliente['id'] ?? '') === $id || strcasecmp((string) ($cliente['urlNotificacion'] ?? ''), $urlLimpia) === 0) {
                $cliente['nombreEquipo'] = $nombreLimpio;
                $cliente['urlNotificacion'] = $urlLimpia;
                $cliente['ultimoContacto'] = $ahora;
                $encontrado = true;
                $actualizado = $cliente;
                break;
            }
        }
        unset($cliente);

        if (!$encontrado) {
            $actualizado = [
                'id' => $id,
                'nombreEquipo' => $nombreLimpio,
                'urlNotificacion' => $urlLimpia,
                'ultimoContacto' => $ahora,
                'ultimoEstado' => 'Registrado (pendiente de prueba)',
                'ultimoEnvioOk' => null,
            ];
            $clientes[] = $actualizado;
        }

        $this->escribirJson($this->archivoClientes, $clientes);
        return ['ok' => true, 'cliente' => $actualizado];
    }

    public function eliminarCliente(string $id): void
    {
        $clientes = array_values(array_filter(
            $this->obtenerClientes(),
            static fn (array $c): bool => ($c['id'] ?? '') !== $id
        ));
        $this->escribirJson($this->archivoClientes, $clientes);
    }

    public function actualizarEstadoClientes(array $resultadosPorId): void
    {
        $clientes = $this->obtenerClientes();
        foreach ($clientes as &$cliente) {
            $id = (string) ($cliente['id'] ?? '');
            if (isset($resultadosPorId[$id])) {
                $cliente['ultimoEnvioOk'] = $resultadosPorId[$id]['ok'];
                $cliente['ultimoEstado'] = $resultadosPorId[$id]['mensaje'];
                $cliente['ultimaNotificacion'] = date(DATE_ATOM);
            }
        }
        unset($cliente);
        $this->escribirJson($this->archivoClientes, $clientes);
    }

    /**
     * Registra un heartbeat del equipo y extrae cualquier comando pendiente (lanzar_alerta / sincronizar).
     *
     * @return array{cliente: array, comando: ?string, config: array}
     */
    public function registrarHeartbeat(
        string $nombreEquipo,
        string $urlNotificacion,
        int $versionReportada,
        bool $sesionDesbloqueada
    ): array {
        $nombreLimpio = trim($nombreEquipo) !== '' ? trim($nombreEquipo) : 'Equipo-Windows';
        $urlLimpia = trim($urlNotificacion);
        if (!self::esUrlHttpValida($urlLimpia)) {
            $urlLimpia = 'http://127.0.0.1:5055/api/notificar';
        }

        $clientes = $this->obtenerClientes();
        $idPorUrl = sha1(strtolower($urlLimpia));
        $ahoraIso = date(DATE_ATOM);
        $ahoraTs = time();
        $comando = null;
        $actualizado = null;

        foreach ($clientes as &$cliente) {
            $mismoId = ($cliente['id'] ?? '') === $idPorUrl;
            $mismoNombre = strcasecmp((string) ($cliente['nombreEquipo'] ?? ''), $nombreLimpio) === 0;
            if ($mismoId || $mismoNombre) {
                $cliente['nombreEquipo'] = $nombreLimpio;
                $cliente['urlNotificacion'] = $urlLimpia;
                $cliente['ultimoContacto'] = $ahoraIso;
                $cliente['ultimoHeartbeat'] = $ahoraTs;
                $cliente['versionReportada'] = $versionReportada;
                $cliente['sesionDesbloqueada'] = $sesionDesbloqueada;
                $cliente['ultimoEnvioOk'] = true;
                $cliente['ultimoEstado'] = 'Conectado';

                if (!empty($cliente['comandoPendiente'])) {
                    $comando = (string) $cliente['comandoPendiente'];
                    unset($cliente['comandoPendiente'], $cliente['comandoEncoladoEn']);
                }

                $actualizado = $cliente;
                break;
            }
        }
        unset($cliente);

        if ($actualizado === null) {
            $actualizado = [
                'id' => $idPorUrl,
                'nombreEquipo' => $nombreLimpio,
                'urlNotificacion' => $urlLimpia,
                'ultimoContacto' => $ahoraIso,
                'ultimoHeartbeat' => $ahoraTs,
                'versionReportada' => $versionReportada,
                'sesionDesbloqueada' => $sesionDesbloqueada,
                'ultimoEnvioOk' => true,
                'ultimoEstado' => 'Conectado',
            ];
            $clientes[] = $actualizado;
        }

        $this->escribirJson($this->archivoClientes, $clientes);

        return [
            'cliente' => $actualizado,
            'comando' => $comando,
            'config' => $this->obtenerConfig(),
        ];
    }

    public function encolarComando(string $clienteId, string $comando): bool
    {
        $clientes = $this->obtenerClientes();
        $encontrado = false;
        foreach ($clientes as &$cliente) {
            if (($cliente['id'] ?? '') === $clienteId) {
                $cliente['comandoPendiente'] = $comando;
                $cliente['comandoEncoladoEn'] = date(DATE_ATOM);
                $encontrado = true;
                break;
            }
        }
        unset($cliente);

        if ($encontrado) {
            $this->escribirJson($this->archivoClientes, $clientes);
        }

        return $encontrado;
    }

    public static function estaConectadoPorHeartbeat(array $cliente, int $ventanaSegundos = 35): bool
    {
        $ts = isset($cliente['ultimoHeartbeat']) ? (int) $cliente['ultimoHeartbeat'] : 0;
        if ($ts <= 0) {
            return false;
        }

        return (time() - $ts) <= $ventanaSegundos;
    }

    private static function esUrlHttpValida(string $url): bool
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $partes = parse_url($url);
        if (!is_array($partes)) {
            return false;
        }

        $esquema = strtolower((string) ($partes['scheme'] ?? ''));
        $host = strtolower((string) ($partes['host'] ?? ''));
        if (($esquema !== 'http' && $esquema !== 'https') || $host === '' || $host === '0.0.0.0' || $host === 'http' || $host === 'https') {
            return false;
        }

        return true;
    }

    private function escribirJson(string $ruta, array $datos): void
    {
        $json = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('No se pudo serializar JSON.');
        }

        file_put_contents($ruta, $json . PHP_EOL, LOCK_EX);
    }
}
