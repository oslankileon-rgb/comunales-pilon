<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

/**
 * Endpoint: conciliación de una confirmación de pago.
 *
 * Solo ADMIN y CAJERO_COMUNALES pueden aprobar o rechazar.
 * La aprobación actualiza el contrato o la orden funeraria en la misma
 * transacción; si algo falla se revierte todo.
 */

$wantsJson = payment_confirmation_wants_json();
$user = require_roles(['ADMIN', 'CAJERO_COMUNALES'], $wantsJson);

if (!is_post()) {
    if ($wantsJson) {
        json_response([
            'ok' => false,
            'message' => 'Este endpoint solo admite peticiones POST.',
        ], 405);
    }

    redirect('/pagos/admin_confirmaciones.php');
}

$input = payment_confirmation_input();
payment_confirmation_require_csrf($input);

$pagoId = filter_var($input['pago_id'] ?? null, FILTER_VALIDATE_INT);
$accion = strtolower(trim((string) ($input['accion'] ?? '')));
$motivoRechazo = clean_text((string) ($input['motivo_rechazo'] ?? ''), 255);

if ($pagoId === false || $pagoId <= 0) {
    if ($wantsJson) {
        json_response(['ok' => false, 'message' => 'El identificador del pago es obligatorio.'], 422);
    }
    flash('error', 'El identificador del pago es obligatorio.');
    redirect('/pagos/admin_confirmaciones.php');
}

if (!in_array($accion, ['aprobar', 'rechazar'], true)) {
    if ($wantsJson) {
        json_response(['ok' => false, 'message' => 'La acción solicitada no es válida. Use aprobar o rechazar.'], 422);
    }
    flash('error', 'La acción solicitada no es válida.');
    redirect('/pagos/admin_confirmaciones.php');
}

// La aprobación exige que caja confirme que contrastó el reporte con el
// mensaje SMS real de Transfermóvil/EnZona recibido en el teléfono.
$verificadoSmsRaw = $input['verificado_sms'] ?? '';
$verificadoSms = $verificadoSmsRaw === true
    || in_array(
        strtolower(trim((string) $verificadoSmsRaw)),
        ['1', 'true', 'on', 'si'],
        true
    );

if ($accion === 'aprobar' && !$verificadoSms) {
    $message = 'Antes de aprobar debe confirmar que verificó el mensaje de Transfermóvil/EnZona en el teléfono de caja.';

    if ($wantsJson) {
        json_response(['ok' => false, 'message' => $message], 422);
    }

    flash('error', $message);
    redirect('/pagos/admin_confirmaciones.php');
}

if ($accion === 'rechazar' && $motivoRechazo === '') {
    if ($wantsJson) {
        json_response(['ok' => false, 'message' => 'Debe indicar el motivo del rechazo para continuar.'], 422);
    }
    flash('error', 'Debe indicar el motivo del rechazo para continuar.');
    redirect('/pagos/admin_confirmaciones.php');
}

$pdo = db();

try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'SELECT *
         FROM pagos_confirmaciones
         WHERE id = :id
         LIMIT 1 FOR UPDATE'
    );
    $statement->execute([':id' => (int) $pagoId]);
    $pago = $statement->fetch();

    if (!$pago) {
        $pdo->rollBack();
        if ($wantsJson) {
            json_response(['ok' => false, 'message' => 'El pago indicado no existe.'], 404);
        }
        flash('error', 'El pago indicado no existe.');
        redirect('/pagos/admin_confirmaciones.php');
    }

    if (strtoupper((string) $pago['estado']) !== 'PENDIENTE') {
        $pdo->rollBack();
        $message = 'El pago ya no está pendiente de validación.';
        if ($wantsJson) {
            json_response([
                'ok' => false,
                'message' => $message,
                'estado' => strtoupper((string) $pago['estado']),
            ], 409);
        }
        flash('warning', $message);
        redirect('/pagos/admin_confirmaciones.php');
    }

    if ($accion === 'aprobar') {
        $update = $pdo->prepare(
            'UPDATE pagos_confirmaciones
             SET estado = "APROBADO",
                 motivo_rechazo = NULL,
                 fecha_validacion = NOW(),
                 admin_id = :admin_id
             WHERE id = :id AND estado = "PENDIENTE"'
        );
        $update->execute([
            ':admin_id' => (int) $user['id'],
            ':id' => (int) $pagoId,
        ]);

        if ($update->rowCount() !== 1) {
            throw new RuntimeException('El pago cambió de estado antes de poder aprobarlo.');
        }

        payment_confirmation_apply_approval($pdo, $pago);

        $pdo->commit();

        $message = 'Pago aprobado. El contrato u orden asociado fue actualizado.';

        if ($wantsJson) {
            json_response([
                'ok' => true,
                'message' => $message,
                'data' => [
                    'pago_id' => (int) $pagoId,
                    'accion' => 'aprobar',
                    'estado' => 'APROBADO',
                    'admin_id' => (int) $user['id'],
                ],
            ], 200);
        }

        flash('success', $message);
        redirect('/pagos/admin_confirmaciones.php');
    }

    $update = $pdo->prepare(
        'UPDATE pagos_confirmaciones
         SET estado = "RECHAZADO",
             motivo_rechazo = :motivo_rechazo,
             fecha_validacion = NOW(),
             admin_id = :admin_id
         WHERE id = :id AND estado = "PENDIENTE"'
    );
    $update->execute([
        ':motivo_rechazo' => $motivoRechazo,
        ':admin_id' => (int) $user['id'],
        ':id' => (int) $pagoId,
    ]);

    if ($update->rowCount() !== 1) {
        throw new RuntimeException('El pago cambió de estado antes de poder rechazarlo.');
    }

    $pdo->commit();

    $message = 'Pago rechazado. El cliente verá el motivo indicado.';

    if ($wantsJson) {
        json_response([
            'ok' => true,
            'message' => $message,
            'data' => [
                'pago_id' => (int) $pagoId,
                'accion' => 'rechazar',
                'estado' => 'RECHAZADO',
                'motivo_rechazo' => $motivoRechazo,
                'admin_id' => (int) $user['id'],
            ],
        ], 200);
    }

    flash('success', $message);
    redirect('/pagos/admin_confirmaciones.php');
} catch (RuntimeException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payment confirmation business error: ' . $exception->getMessage());

    if ($wantsJson) {
        json_response(['ok' => false, 'message' => $exception->getMessage()], 409);
    }

    flash('error', $exception->getMessage());
    redirect('/pagos/admin_confirmaciones.php');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payment confirmation processing error: ' . $exception->getMessage());

    if ($wantsJson) {
        json_response([
            'ok' => false,
            'message' => 'No se pudo completar la conciliación del pago.',
        ], 500);
    }

    flash('error', 'No se pudo completar la conciliación del pago. Inténtelo de nuevo.');
    redirect('/pagos/admin_confirmaciones.php');
}
