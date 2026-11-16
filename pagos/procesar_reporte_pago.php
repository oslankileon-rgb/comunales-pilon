<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

/**
 * Endpoint: registro de una confirmación de pago por transferencia.
 *
 * Acepta formulario HTML (POST) o JSON (POST + X-CSRF-Token).
 * El pago queda siempre en estado PENDIENTE hasta la conciliación.
 */

$wantsJson = payment_confirmation_wants_json();
$user = require_roles(['CLIENTE'], $wantsJson);

if (!is_post()) {
    if ($wantsJson) {
        json_response([
            'ok' => false,
            'message' => 'Este endpoint solo admite peticiones POST.',
        ], 405);
    }

    redirect('/pagos/reportar_transferencia.php');
}

$input = payment_confirmation_input();
payment_confirmation_require_csrf($input);

$codigo = payment_confirmation_normalize_code((string) ($input['codigo_transferencia'] ?? ''));
$tipoServicio = strtoupper(trim((string) ($input['tipo_servicio'] ?? '')));
$referenciaRaw = $input['referencia_id'] ?? null;
$montoRaw = trim((string) ($input['monto'] ?? ''));
$periodoRaw = $input['periodo_fiscal'] ?? null;
$mesRaw = $input['mes_afectado'] ?? null;

// El selector combinado "TIPO:ID" es la fuente principal cuando existe.
// Los campos ocultos siguen siendo válidos para peticiones JSON.
if (!empty($input['destino'])) {
    $parsedTarget = payment_confirmation_parse_target((string) $input['destino']);
    if ($parsedTarget !== null) {
        $tipoServicio = $parsedTarget['tipo'];
        $referenciaRaw = $parsedTarget['id'];
    }
}

$referenciaId = filter_var($referenciaRaw, FILTER_VALIDATE_INT);
$monto = filter_var($montoRaw, FILTER_VALIDATE_FLOAT);
$periodoFiscal = filter_var($periodoRaw, FILTER_VALIDATE_INT);

$oldInput = [
    'destino' => (string) ($input['destino'] ?? ''),
    'tipo_servicio' => $tipoServicio,
    'referencia_id' => $referenciaRaw,
    'monto' => $montoRaw,
    'codigo_transferencia' => $codigo,
    'periodo_fiscal' => (string) ($periodoRaw ?? ''),
    'mes_afectado' => (string) ($mesRaw ?? ''),
];

$errors = [];
$allowedTypes = array_keys(payment_confirmation_types());

if ($codigo === '' || !preg_match('/^[A-Z0-9][A-Z0-9._-]{5,59}$/', $codigo)) {
    $errors[] = 'El código de transferencia es obligatorio y debe tener entre 6 y 60 caracteres (letras, números, punto, guion o guion bajo).';
}

if (!in_array($tipoServicio, $allowedTypes, true)) {
    $errors[] = 'El tipo de servicio seleccionado no es válido.';
}

if ($referenciaId === false || $referenciaId <= 0) {
    $errors[] = 'La referencia del contrato o servicio no es válida.';
}

if ($monto === false || $monto <= 0 || $monto > 999999.99) {
    $errors[] = 'El monto debe ser mayor que cero y menor o igual a 999999.99 CUP.';
}

if ($periodoFiscal === false || $periodoFiscal < 2000 || $periodoFiscal > 2100) {
    $errors[] = 'El periodo fiscal es obligatorio y debe ser un año válido (2000-2100).';
}

$mesAfectado = null;
$mesProvided = $mesRaw !== null && $mesRaw !== '';
if ($tipoServicio === 'DESECHOS_SOLIDOS') {
    if (!$mesProvided) {
        $errors[] = 'Seleccione el mes que corresponde al pago de desechos sólidos.';
    } else {
        $mesAfectado = filter_var($mesRaw, FILTER_VALIDATE_INT);
        if ($mesAfectado === false || $mesAfectado < 1 || $mesAfectado > 12) {
            $errors[] = 'El mes afectado debe estar entre 1 y 12.';
        }
    }
} elseif ($mesProvided) {
    $mesAfectado = filter_var($mesRaw, FILTER_VALIDATE_INT);
    if ($mesAfectado === false || $mesAfectado < 1 || $mesAfectado > 12) {
        $errors[] = 'El mes afectado debe estar entre 1 y 12.';
    }
}

if ($errors !== []) {
    payment_confirmation_store_old_input($oldInput);

    if ($wantsJson) {
        json_response([
            'ok' => false,
            'message' => 'Revise los datos enviados.',
            'errors' => $errors,
        ], 422);
    }

    foreach ($errors as $error) {
        flash('error', $error);
    }
    redirect('/pagos/reportar_transferencia.php');
}

$pdo = db();

$target = payment_confirmation_target($pdo, $tipoServicio, (int) $referenciaId, (int) $user['id']);
if ($target === null) {
    $message = 'La referencia indicada no pertenece a su cuenta o no está disponible para pago.';

    if ($wantsJson) {
        json_response(['ok' => false, 'message' => $message], 404);
    }

    flash('error', $message);
    redirect('/pagos/reportar_transferencia.php');
}

$duplicate = payment_confirmation_find_active_code($pdo, $codigo);
if ($duplicate !== null) {
    $message = 'Este código de transferencia ya ha sido registrado o está pendiente de revisión.';

    if ($wantsJson) {
        json_response([
            'ok' => false,
            'message' => $message,
            'estado' => (string) $duplicate['estado'],
        ], 409);
    }

    flash('error', $message);
    redirect('/pagos/reportar_transferencia.php');
}

try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'INSERT INTO pagos_confirmaciones (
            usuario_id, tipo_servicio, referencia_id, monto, codigo_transferencia,
            periodo_fiscal, mes_afectado, estado, motivo_rechazo,
            fecha_reporte, fecha_validacion, admin_id
         ) VALUES (
            :usuario_id, :tipo_servicio, :referencia_id, :monto, :codigo_transferencia,
            :periodo_fiscal, :mes_afectado, "PENDIENTE", NULL,
            NOW(), NULL, NULL
         )'
    );

    $statement->execute([
        ':usuario_id' => (int) $user['id'],
        ':tipo_servicio' => $tipoServicio,
        ':referencia_id' => (int) $referenciaId,
        ':monto' => number_format((float) $monto, 2, '.', ''),
        ':codigo_transferencia' => $codigo,
        ':periodo_fiscal' => (int) $periodoFiscal,
        ':mes_afectado' => $mesAfectado,
    ]);

    $pagoId = (int) $pdo->lastInsertId();
    $pdo->commit();

    if ($wantsJson) {
        json_response([
            'ok' => true,
            'message' => 'Su confirmación de pago fue registrada correctamente y queda pendiente de validación.',
            'data' => [
                'id' => $pagoId,
                'usuario_id' => (int) $user['id'],
                'tipo_servicio' => $tipoServicio,
                'referencia_id' => (int) $referenciaId,
                'referencia' => $target['referencia_label'],
                'monto' => number_format((float) $monto, 2, '.', ''),
                'codigo_transferencia' => $codigo,
                'periodo_fiscal' => (int) $periodoFiscal,
                'mes_afectado' => $mesAfectado,
                'estado' => 'PENDIENTE',
            ],
        ], 201);
    }

    flash('success', 'Confirmación registrada para ' . $target['referencia_label'] . '. Queda pendiente de validación por la administración.');
    redirect('/pagos/reportar_transferencia.php');
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payment confirmation report error: ' . $exception->getMessage());

    if ($exception->getCode() === '23000') {
        $message = 'Este código de transferencia ya ha sido registrado o está pendiente de revisión.';
        if ($wantsJson) {
            json_response(['ok' => false, 'message' => $message], 409);
        }
        flash('error', $message);
        redirect('/pagos/reportar_transferencia.php');
    }

    $message = 'No se pudo registrar la confirmación del pago. Inténtelo de nuevo.';
    if ($wantsJson) {
        json_response(['ok' => false, 'message' => $message], 500);
    }
    flash('error', $message);
    redirect('/pagos/reportar_transferencia.php');
}
