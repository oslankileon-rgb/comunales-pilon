<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['COCHERO'], true);

if (!is_post()) {
    json_response(['ok' => false, 'message' => 'Método no permitido.'], 405);
}

if (!verify_csrf()) {
    json_response(['ok' => false, 'message' => 'La sesión expiró. Actualice la página e inicie sesión nuevamente.'], 419);
}

$contractId = filter_var($_POST['contrato_id'] ?? null, FILTER_VALIDATE_INT);
$status = post_text('estado', 20);
$notes = post_text('observaciones', 255);
$allowedStatuses = ['RECOGIDO', 'SIN_BASURA', 'INCIDENCIA'];

if (!$contractId || !in_array($status, $allowedStatuses, true)) {
    json_response(['ok' => false, 'message' => 'Datos de marcación no válidos.'], 422);
}

$hoy = hoy();

$assignmentStatement = db()->prepare(
    'SELECT a.id AS asignacion_id
     FROM contratos_desechos c
     INNER JOIN asignacion_rutas a
        ON a.zona_calle_id = c.zona_calle_id
       AND a.cochero_id = :cochero
       AND a.fecha = :fecha
     WHERE c.id = :contrato AND c.estado = "ACTIVO"
     LIMIT 1'
);
$assignmentStatement->execute([
    ':cochero' => (int) $user['id'],
    ':fecha' => $hoy,
    ':contrato' => (int) $contractId,
]);
$assignment = $assignmentStatement->fetch();

if (!$assignment) {
    json_response([
        'ok' => false,
        'message' => 'La vivienda no pertenece a una ruta activa asignada a usted para hoy.',
    ], 403);
}

$markedAt = date('Y-m-d H:i:s');

try {
    $statement = db()->prepare(
        'INSERT INTO recogidas_diarias
            (contrato_id, asignacion_id, cochero_id, fecha, estado, observaciones, marcado_en)
         VALUES
            (:contrato, :asignacion, :cochero, :fecha, :estado, :observaciones, :marcado_en)
         ON DUPLICATE KEY UPDATE
            asignacion_id = VALUES(asignacion_id),
            cochero_id = VALUES(cochero_id),
            estado = VALUES(estado),
            observaciones = VALUES(observaciones),
            marcado_en = VALUES(marcado_en)'
    );
    $statement->execute([
        ':contrato' => (int) $contractId,
        ':asignacion' => (int) $assignment['asignacion_id'],
        ':cochero' => (int) $user['id'],
        ':fecha' => $hoy,
        ':estado' => $status,
        ':observaciones' => $notes !== '' ? $notes : null,
        ':marcado_en' => $markedAt,
    ]);

    db()->prepare(
        'UPDATE asignacion_rutas
         SET estado = "EN_CURSO"
         WHERE id = :id AND estado = "PROGRAMADA"'
    )->execute([':id' => (int) $assignment['asignacion_id']]);

    $timeLabel = date('g:i a', strtotime($markedAt));
    json_response([
        'ok' => true,
        'contrato_id' => (int) $contractId,
        'estado' => $status,
        'estado_label' => status_label($status),
        'marcado_en' => $markedAt,
        'marcado_label' => 'Marcado a las ' . $timeLabel,
        'message' => 'Parada actualizada: ' . status_label($status) . '.',
    ]);
} catch (PDOException $exception) {
    error_log('Route mark error: ' . $exception->getMessage());
    json_response([
        'ok' => false,
        'message' => 'No fue posible guardar la marcación. Intente nuevamente.',
    ], 500);
}
