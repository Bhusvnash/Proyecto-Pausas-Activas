<?php

declare(strict_types=1);

namespace App\Services;

use App\DTO\AuthUser;
use App\Enums\Rol;
use App\Http\HttpException;
use App\Http\InputValidator;
use App\Http\ValidationException;
use App\Repositories\DispositivoRepository;
use App\Repositories\MensajeRepository;
use DateTimeImmutable;

final class MensajeService
{
    private const MAX_IMAGE_BYTES = 10485760; // 10 MB
    private const VALID_DAYS = [
        'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday',
    ];
    private const ALLOWED_MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly MensajeRepository $mensajes,
        private readonly DispositivoRepository $dispositivos,
        private readonly string $uploadDir,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $empresaId): array
    {
        return $this->mensajes->listByEmpresa($empresaId);
    }

    /**
     * @param array<string, mixed> $input
     * @return array{mensaje_id: int, total_destinatarios: int}
     */
    public function create(AuthUser $actor, int $empresaId, array $input): array
    {
        $errors = [];
        $tipo = InputValidator::requiredString($input, 'tipo', $errors, 20);
        if (!in_array($tipo, ['notificacion', 'alarma'], true)) {
            $errors['tipo'] = 'Debe ser notificacion o alarma.';
        }
        if ($tipo === 'alarma' && $actor->rol === Rol::Empleado) {
            throw new HttpException(403, 'El rol empleado solo puede crear notificaciones.');
        }

        $prioridad = InputValidator::optionalString($input, 'prioridad', $errors, 20) ?? 'normal';
        if (!in_array($prioridad, ['normal', 'alta', 'critica'], true)) {
            $errors['prioridad'] = 'Prioridad inválida (normal, alta, critica).';
        }

        $titulo = InputValidator::requiredString($input, 'titulo', $errors, 140);
        $texto = InputValidator::requiredString($input, 'texto_mensaje', $errors, 5000);
        $alineacion = InputValidator::optionalString($input, 'alineacion_texto', $errors, 20) ?? 'izquierda';
        if (!in_array($alineacion, ['izquierda', 'centro'], true)) {
            $errors['alineacion_texto'] = 'Alineación inválida (izquierda o centro).';
        }

        $imagenOrigen = InputValidator::optionalString($input, 'imagen_origen', $errors, 20) ?? 'ninguna';
        $imagenUrl = InputValidator::optionalString($input, 'imagen_url', $errors, 500);
        $imagenAlt = InputValidator::optionalString($input, 'imagen_alt', $errors, 180);
        if (!in_array($imagenOrigen, ['ninguna', 'archivo_subido', 'url_externa'], true)) {
            $errors['imagen_origen'] = 'Origen de imagen inválido.';
        } elseif ($imagenOrigen === 'url_externa') {
            if ($imagenUrl === null || !$this->isValidHttpUrl($imagenUrl)) {
                $errors['imagen_url'] = 'La URL externa debe ser http o https válida.';
            }
        } elseif ($imagenOrigen === 'archivo_subido' && $imagenUrl === null) {
            $errors['imagen_url'] = 'Debe indicar la URL del archivo subido.';
        } elseif ($imagenOrigen === 'ninguna') {
            $imagenUrl = null;
        }

        $modo = InputValidator::optionalString($input, 'programacion_modo', $errors, 20) ?? 'inmediato';
        $fechaHoraUnica = null;
        $horaDiaria = null;
        $diasSemana = null;

        if (!in_array($modo, ['inmediato', 'una_vez', 'diario'], true)) {
            $errors['programacion_modo'] = 'Modo de programación inválido.';
        } elseif ($modo === 'una_vez') {
            $rawFecha = InputValidator::requiredString($input, 'fecha_hora_unica', $errors, 40);
            $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $rawFecha)
                ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $rawFecha);
            if ($dt === false) {
                $errors['fecha_hora_unica'] = 'Formato de fecha/hora inválido.';
            } else {
                $fechaHoraUnica = $dt->format('Y-m-d H:i:s');
            }
        } elseif ($modo === 'diario') {
            $rawHora = InputValidator::requiredString($input, 'hora_diaria', $errors, 10);
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $rawHora) !== 1) {
                $errors['hora_diaria'] = 'Formato de hora inválido (HH:mm).';
            } else {
                $horaDiaria = strlen($rawHora) === 5 ? $rawHora . ':00' : $rawHora;
            }
            $rawDias = $input['dias_semana'] ?? null;
            if (!is_array($rawDias) || $rawDias === []) {
                $errors['dias_semana'] = 'Indique al menos un día de la semana.';
            } else {
                $diasSemana = [];
                foreach ($rawDias as $d) {
                    if (!is_string($d) || !in_array($d, self::VALID_DAYS, true)) {
                        $errors['dias_semana'] = 'Días inválidos (use Monday..Sunday).';
                        break;
                    }
                    $diasSemana[] = $d;
                }
            }
        }

        $alcance = InputValidator::optionalString($input, 'alcance_destinatarios', $errors, 20) ?? 'todos';
        if (!in_array($alcance, ['todos', 'seleccionados'], true)) {
            $errors['alcance_destinatarios'] = 'Alcance inválido (todos o seleccionados).';
        }

        $requestedIds = null;
        if ($alcance === 'seleccionados') {
            $rawIds = $input['dispositivo_ids'] ?? null;
            if (!is_array($rawIds) || $rawIds === []) {
                $errors['dispositivo_ids'] = 'Seleccione al menos un dispositivo.';
            } else {
                $requestedIds = [];
                foreach ($rawIds as $rid) {
                    if (!is_int($rid) && !(is_string($rid) && ctype_digit($rid))) {
                        $errors['dispositivo_ids'] = 'Lista de dispositivos inválida.';
                        break;
                    }
                    $requestedIds[] = (int) $rid;
                }
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $targetIds = $this->dispositivos->findActiveIdsByEmpresa($empresaId, $requestedIds);
        if ($requestedIds !== null && count($targetIds) !== count(array_unique($requestedIds))) {
            throw new ValidationException(['dispositivo_ids' => 'Uno o más dispositivos no pertenecen a la empresa o están inactivos.']);
        }
        if ($targetIds === []) {
            throw new ValidationException(['dispositivo_ids' => 'No hay dispositivos activos para recibir el mensaje.']);
        }

        $payload = [
            'tipo' => $tipo,
            'prioridad' => $prioridad,
            'titulo' => $titulo,
            'texto' => $texto,
            'alineacion' => $alineacion,
            'imagen_url' => $imagenUrl,
            'imagen_alt' => $imagenAlt,
        ];

        $mensajeId = $this->mensajes->createWithDeliveries(
            empresaId: $empresaId,
            usuarioId: $actor->id,
            tipo: $tipo,
            prioridad: $prioridad,
            titulo: $titulo,
            textoMensaje: $texto,
            alineacionTexto: $alineacion,
            imagenOrigen: $imagenOrigen,
            imagenUrl: $imagenUrl,
            imagenAlt: $imagenAlt,
            programacionModo: $modo,
            fechaHoraUnica: $fechaHoraUnica,
            horaDiaria: $horaDiaria,
            diasSemana: $diasSemana,
            alcanceDestinatarios: $alcance,
            payload: $payload,
            dispositivoIds: $targetIds,
        );

        return [
            'mensaje_id' => $mensajeId,
            'total_destinatarios' => count($targetIds),
        ];
    }

    /**
     * @param array<string, mixed> $file
     */
    public function uploadImage(int $empresaId, array $file): string
    {
        $errorCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (!is_int($errorCode) || $errorCode !== UPLOAD_ERR_OK) {
            throw new ValidationException(['imagen' => 'Error al recibir el archivo de imagen.']);
        }

        $size = $file['size'] ?? 0;
        if (!is_int($size) || $size <= 0 || $size > self::MAX_IMAGE_BYTES) {
            throw new ValidationException(['imagen' => 'La imagen debe pesar máximo 10 MB.']);
        }

        $tmpName = $file['tmp_name'] ?? '';
        if (!is_string($tmpName) || !is_file($tmpName)) {
            throw new ValidationException(['imagen' => 'Archivo temporal inválido.']);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpName);
        if (!is_string($mime) || !array_key_exists($mime, self::ALLOWED_MIME_EXT)) {
            throw new ValidationException(['imagen' => 'Formato no permitido. Use JPG, PNG o WEBP.']);
        }

        $ext = self::ALLOWED_MIME_EXT[$mime];
        $companyDir = $this->uploadDir . DIRECTORY_SEPARATOR . (string) $empresaId;
        if (!is_dir($companyDir) && !mkdir($companyDir, 0775, true) && !is_dir($companyDir)) {
            throw new HttpException(500, 'No se pudo crear el directorio de uploads.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = $companyDir . DIRECTORY_SEPARATOR . $filename;

        $moved = is_uploaded_file($tmpName) ? move_uploaded_file($tmpName, $destPath) : rename($tmpName, $destPath);
        if (!$moved) {
            throw new HttpException(500, 'No se pudo guardar la imagen.');
        }

        return "/api/uploads/{$empresaId}/{$filename}";
    }

    private function isValidHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = parse_url($url, PHP_URL_SCHEME);
        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true);
    }
}
