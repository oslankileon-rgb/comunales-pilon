<?php
declare(strict_types=1);

require_once APP_ROOT . '/config/db.php';
require_once APP_ROOT . '/includes/helpers.php';

/**
 * Lógica compartida del módulo de confirmación de pagos por transferencia.
 *
 * Reglas principales:
 * - Un código de transferencia solo puede existir una vez en estado PENDIENTE
 *   o APROBADO. La tabla tiene un índice único sobre `codigo_activo`.
 * - El cliente solo puede reportar pagos de contratos/servicios propios.
 * - La aprobación y el rechazo se ejecutan dentro de una transacción SQL.
 */

/** @return array<string, string> */
function payment_confirmation_types(): array
{
    return [
        'DESECHOS_SOLIDOS' => 'Desechos sólidos',
        'MANTENIMIENTO_BOVEDA' => 'Mantenimiento de bóveda',
        'SERVICIO_FUNERARIO' => 'Servicio funerario',
    ];
}

function payment_confirmation_type_label(string $type): string
{
    $types = payment_confirmation_types();
    return $types[$type] ?? $type;
}

function payment_confirmation_status_label(string $status): string
{
    return status_label($status);
}

function payment_confirmation_month_label($month): string
{
    return month_name($month);
}

/** Normaliza el código bancario: sin espacios, solo ASCII seguro y mayúsculas. */
function payment_confirmation_normalize_code(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/u', '', $value) ?? '';
    $value = preg_replace('/[^A-Za-z0-9._-]/', '', $value) ?? '';

    return strtoupper($value);
}

/** Convierte "TIPO:ID" en un destino validable. */
function payment_confirmation_parse_target(string $value)
{
    if (!preg_match('/^(DESECHOS_SOLIDOS|MANTENIMIENTO_BOVEDA|SERVICIO_FUNERARIO):(\d+)$/', strtoupper(trim($value)), $matches)) {
        return null;
    }

    return [
        'tipo' => $matches[1],
        'id' => (int) $matches[2],
    ];
}

/** Detecta si el cliente espera una respuesta JSON o un formulario HTML. */
function payment_confirmation_wants_json(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $requestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    return strpos($accept, 'application/json') !== false
        || $requestedWith === 'xmlhttprequest'
        || strpos($contentType, 'application/json') !== false;
}

/** Lee datos de un POST normal o de un cuerpo JSON. */
function payment_confirmation_input(): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    if (strpos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    return $_POST;
}

/** CSRF para formularios y para peticiones JSON (cabecera X-CSRF-Token). */
function payment_confirmation_require_csrf(array $input)
{
    $token = $input['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    $valid = is_string($token)
        && $token !== ''
        && !empty($_SESSION['_csrf'])
        && hash_equals((string) $_SESSION['_csrf'], $token);

    if ($valid) {
        return;
    }

    if (payment_confirmation_wants_json()) {
        json_response([
            'ok' => false,
            'message' => 'La sesión del formulario expiró o no es válida. Actualice la página e inténtelo de nuevo.',
        ], 419);
    }

    abort_request(419, 'La sesión del formulario expiró o no es válida. Actualice la página e inténtelo de nuevo.');
}

/**
 * Busca el contrato o servicio asociado a una confirmación.
 * Devuelve null si no existe, no pertenece al usuario o está cancelado.
 */
function payment_confirmation_target(
    PDO $pdo,
    string $tipoServicio,
    int $referenciaId,
    int $usuarioId,
    bool $forUpdate = false
) {
    $lock = $forUpdate ? ' FOR UPDATE' : '';

    switch ($tipoServicio) {
        case 'DESECHOS_SOLIDOS':
            $statement = $pdo->prepare(
                'SELECT c.id, c.usuario_id, c.estado, c.tarifa_mensual, c.numero_vivienda,
                        z.nombre AS zona
                 FROM contratos_desechos c
                 INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
                 WHERE c.id = :id AND c.usuario_id = :usuario_id AND c.estado <> "CANCELADO"
                 LIMIT 1' . $lock
            );
            $statement->execute([':id' => $referenciaId, ':usuario_id' => $usuarioId]);
            $row = $statement->fetch();
            if (!$row) {
                return null;
            }

            return [
                'tipo_servicio' => $tipoServicio,
                'referencia_id' => (int) $row['id'],
                'estado' => (string) $row['estado'],
                'monto_esperado' => (float) $row['tarifa_mensual'],
                'referencia_label' => 'Desechos sólidos · ' . $row['zona'] . ' #' . $row['numero_vivienda'],
                'raw' => $row,
            ];

        case 'MANTENIMIENTO_BOVEDA':
            $statement = $pdo->prepare(
                'SELECT id, usuario_id, tipo, estado, presupuesto, fallecido_nombre
                 FROM servicios_funerarios
                 WHERE id = :id AND usuario_id = :usuario_id
                   AND tipo IN ("MANTENIMIENTO_BOVEDA", "MIXTO")
                   AND estado <> "CANCELADO"
                 LIMIT 1' . $lock
            );
            $statement->execute([':id' => $referenciaId, ':usuario_id' => $usuarioId]);
            $row = $statement->fetch();
            if (!$row) {
                return null;
            }

            return [
                'tipo_servicio' => $tipoServicio,
                'referencia_id' => (int) $row['id'],
                'estado' => (string) $row['estado'],
                'monto_esperado' => (float) $row['presupuesto'],
                'referencia_label' => 'Mantenimiento de bóveda · ' . $row['fallecido_nombre'],
                'raw' => $row,
            ];

        case 'SERVICIO_FUNERARIO':
            $statement = $pdo->prepare(
                'SELECT id, usuario_id, tipo, estado, presupuesto, fallecido_nombre
                 FROM servicios_funerarios
                 WHERE id = :id AND usuario_id = :usuario_id
                   AND tipo IN ("FUNERARIO", "MIXTO")
                   AND estado <> "CANCELADO"
                 LIMIT 1' . $lock
            );
            $statement->execute([':id' => $referenciaId, ':usuario_id' => $usuarioId]);
            $row = $statement->fetch();
            if (!$row) {
                return null;
            }

            return [
                'tipo_servicio' => $tipoServicio,
                'referencia_id' => (int) $row['id'],
                'estado' => (string) $row['estado'],
                'monto_esperado' => (float) $row['presupuesto'],
                'referencia_label' => 'Servicio funerario · ' . $row['fallecido_nombre'],
                'raw' => $row,
            ];
    }

    return null;
}

/** Devuelve la fila activa (PENDIENTE/APROBADO) que usa un código, si existe. */
function payment_confirmation_find_active_code(PDO $pdo, string $codigo)
{
    $statement = $pdo->prepare(
        'SELECT id, estado, codigo_transferencia
         FROM pagos_confirmaciones
         WHERE codigo_transferencia = :codigo
           AND estado IN ("PENDIENTE", "APROBADO")
         LIMIT 1'
    );
    $statement->execute([':codigo' => $codigo]);

    $row = $statement->fetch();
    return is_array($row) ? $row : null;
}

function payment_confirmation_history_select(): string
{
    return 'SELECT pc.*,
                   u.nombre, u.apellidos, u.carnet_identidad, u.telefono,
                   c.id AS contrato_id, c.numero_vivienda, z.nombre AS zona,
                   s.id AS servicio_id, s.fallecido_nombre, s.tipo AS servicio_tipo,
                   a.nombre AS admin_nombre, a.apellidos AS admin_apellidos
            FROM pagos_confirmaciones pc
            INNER JOIN usuarios u ON u.id = pc.usuario_id
            LEFT JOIN contratos_desechos c
                ON pc.tipo_servicio = "DESECHOS_SOLIDOS" AND c.id = pc.referencia_id
            LEFT JOIN zonas_calles z ON z.id = c.zona_calle_id
            LEFT JOIN servicios_funerarios s
                ON pc.tipo_servicio IN ("MANTENIMIENTO_BOVEDA", "SERVICIO_FUNERARIO")
               AND s.id = pc.referencia_id
            LEFT JOIN usuarios a ON a.id = pc.admin_id';
}

/** Historial del usuario actual, más reciente primero. */
function payment_confirmation_history_for_user(PDO $pdo, int $usuarioId, int $limit = 50): array
{
    $limit = max(1, min(200, $limit));

    $statement = $pdo->prepare(
        payment_confirmation_history_select()
        . ' WHERE pc.usuario_id = :usuario_id
            ORDER BY pc.fecha_reporte DESC, pc.id DESC
            LIMIT :limit'
    );
    $statement->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll();
}

/** Historial global para administración/caja. */
function payment_confirmation_history_all(PDO $pdo, int $limit = 100): array
{
    $limit = max(1, min(300, $limit));

    $statement = $pdo->prepare(
        payment_confirmation_history_select()
        . ' ORDER BY FIELD(pc.estado, "PENDIENTE", "APROBADO", "RECHAZADO"),
                           pc.fecha_reporte DESC, pc.id DESC
            LIMIT :limit'
    );
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll();
}

function payment_confirmation_pending(PDO $pdo, int $limit = 100): array
{
    $limit = max(1, min(300, $limit));

    $statement = $pdo->prepare(
        payment_confirmation_history_select()
        . ' WHERE pc.estado = "PENDIENTE"
            ORDER BY pc.fecha_reporte ASC, pc.id ASC
            LIMIT :limit'
    );
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll();
}

function payment_confirmation_processed(PDO $pdo, int $limit = 60): array
{
    $limit = max(1, min(300, $limit));

    $statement = $pdo->prepare(
        payment_confirmation_history_select()
        . ' WHERE pc.estado <> "PENDIENTE"
            ORDER BY pc.fecha_validacion DESC, pc.fecha_reporte DESC, pc.id DESC
            LIMIT :limit'
    );
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->execute();

    return $statement->fetchAll();
}

/** Valida y normaliza una fecha Y-m-d; devuelve null si no es válida. */
function payment_confirmation_parse_date(string $value)
{
    $value = trim($value);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date instanceof DateTimeImmutable || $date->format('Y-m-d') !== $value) {
        return null;
    }

    return $value;
}

/**
 * Pagos APROBADOS y validados durante una fecha concreta.
 * Es la base del cierre de caja que revisa el departamento de economía.
 */
function payment_confirmation_daily_report(PDO $pdo, string $fecha): array
{
    if (payment_confirmation_parse_date($fecha) === null) {
        return [];
    }

    $inicio = $fecha . ' 00:00:00';
    $fin = (new DateTimeImmutable($fecha))->modify('+1 day')->format('Y-m-d 00:00:00');

    $statement = $pdo->prepare(
        payment_confirmation_history_select()
        . ' WHERE pc.estado = "APROBADO"
              AND pc.fecha_validacion >= :inicio
              AND pc.fecha_validacion < :fin
            ORDER BY pc.fecha_validacion ASC, pc.id ASC'
    );
    $statement->execute([':inicio' => $inicio, ':fin' => $fin]);

    return $statement->fetchAll();
}

/**
 * Resumen del cierre diario: total, cantidad y desglose por tipo de servicio.
 *
 * @return array{total: float, count: int, por_tipo: array<string, array{count: int, total: float}>}
 */
function payment_confirmation_daily_summary(array $rows): array
{
    $summary = [
        'total' => 0.0,
        'count' => count($rows),
        'por_tipo' => [],
    ];

    foreach ($rows as $row) {
        $type = (string) ($row['tipo_servicio'] ?? '');
        $amount = (float) ($row['monto'] ?? 0);

        $summary['total'] += $amount;

        if (!isset($summary['por_tipo'][$type])) {
            $summary['por_tipo'][$type] = ['count' => 0, 'total' => 0.0];
        }

        $summary['por_tipo'][$type]['count']++;
        $summary['por_tipo'][$type]['total'] += $amount;
    }

    return $summary;
}

/** Escapa una celda CSV y la entrecomilla siempre. */
function payment_confirmation_csv_cell($value): string
{
    return '"' . str_replace('"', '""', (string) $value) . '"';
}

/** @return array<string, int> */
function payment_confirmation_counts(PDO $pdo): array
{
    $counts = ['PENDIENTE' => 0, 'APROBADO' => 0, 'RECHAZADO' => 0];
    $rows = $pdo->query(
        'SELECT estado, COUNT(*) AS total
         FROM pagos_confirmaciones
         GROUP BY estado'
    )->fetchAll();

    foreach ($rows as $row) {
        $counts[(string) $row['estado']] = (int) $row['total'];
    }

    return $counts;
}

function payment_confirmation_pending_count(PDO $pdo): int
{
    return (int) $pdo->query(
        'SELECT COUNT(*) FROM pagos_confirmaciones WHERE estado = "PENDIENTE"'
    )->fetchColumn();
}

/** Describe el destino de una confirmación para mostrarlo en listas. */
function payment_confirmation_describe(array $row): string
{
    if (!empty($row['contrato_id'])) {
        $zone = $row['zona'] ?? 'Contrato de desechos';
        $number = $row['numero_vivienda'] ?? '';
        return 'Desechos · ' . $zone . ($number !== '' ? ' #' . $number : '');
    }

    if (!empty($row['servicio_id'])) {
        $type = (string) ($row['servicio_tipo'] ?? '');
        if ($type === 'MANTENIMIENTO_BOVEDA') {
            $label = 'Mantenimiento de bóveda';
        } elseif ($type === 'MIXTO') {
            $label = 'Funerario y bóveda';
        } else {
            $label = 'Servicio funerario';
        }
        return $label . ' · ' . ($row['fallecido_nombre'] ?? 'Sin nombre');
    }

    return payment_confirmation_type_label((string) ($row['tipo_servicio'] ?? ''));
}

/**
 * Aplica los efectos de una aprobación dentro de la transacción abierta.
 * Lanza RuntimeException si el contrato/servicio ya no está disponible.
 */
function payment_confirmation_apply_approval(PDO $pdo, array $payment)
{
    $tipoServicio = (string) $payment['tipo_servicio'];
    $referenciaId = (int) $payment['referencia_id'];

    if ($tipoServicio === 'DESECHOS_SOLIDOS') {
        $contract = $pdo->prepare(
            'SELECT id, estado FROM contratos_desechos
             WHERE id = :id AND estado <> "CANCELADO"
             LIMIT 1 FOR UPDATE'
        );
        $contract->execute([':id' => $referenciaId]);
        if (!$contract->fetch()) {
            throw new RuntimeException('El contrato asociado ya no está disponible para activación.');
        }

        $periodo = (int) ($payment['periodo_fiscal'] ?? 0);
        $mes = $payment['mes_afectado'] !== null ? (int) $payment['mes_afectado'] : 0;
        if ($periodo <= 0 || $mes < 1 || $mes > 12) {
            throw new RuntimeException('El pago de desechos no tiene un periodo y mes válidos.');
        }

        $update = $pdo->prepare(
            'UPDATE contratos_desechos
             SET estado = "ACTIVO",
                 ultimo_periodo_pagado = :periodo,
                 ultimo_mes_pagado = :mes,
                 fecha_ultimo_pago = NOW(),
                 updated_at = NOW()
             WHERE id = :id AND estado <> "CANCELADO"'
        );
        $update->execute([
            ':periodo' => $periodo,
            ':mes' => $mes,
            ':id' => $referenciaId,
        ]);

        return;
    }

    if ($tipoServicio === 'MANTENIMIENTO_BOVEDA' || $tipoServicio === 'SERVICIO_FUNERARIO') {
        $service = $pdo->prepare(
            'SELECT id, estado FROM servicios_funerarios
             WHERE id = :id AND estado <> "CANCELADO"
             LIMIT 1 FOR UPDATE'
        );
        $service->execute([':id' => $referenciaId]);
        if (!$service->fetch()) {
            throw new RuntimeException('La orden funeraria asociada ya no está disponible.');
        }

        $update = $pdo->prepare(
            'UPDATE servicios_funerarios
             SET estado = CASE
                     WHEN estado IN ("SOLICITADO", "PAGADO") THEN "PAGADO"
                     ELSE estado
                 END,
                 updated_at = NOW()
             WHERE id = :id AND estado <> "CANCELADO"'
        );
        $update->execute([':id' => $referenciaId]);

        return;
    }

    throw new RuntimeException('El tipo de servicio del pago no es válido.');
}

/** Conserva los datos del formulario tras un error de validación. */
function payment_confirmation_store_old_input(array $input)
{
    $_SESSION['_pago_confirmacion_old'] = $input;
}

/** @return array<string, mixed> */
function payment_confirmation_pull_old_input(): array
{
    $old = $_SESSION['_pago_confirmacion_old'] ?? [];
    unset($_SESSION['_pago_confirmacion_old']);

    return is_array($old) ? $old : [];
}
