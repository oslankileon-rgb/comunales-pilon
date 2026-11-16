<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

/**
 * Endpoint: historial de confirmaciones de pago.
 *
 * - CLIENTE: solo consulta sus propios pagos.
 * - ADMIN / CAJERO_COMUNALES: pueden consultar a un cliente con ?usuario_id=N
 *   o el historial global con ?scope=all.
 */

$user = require_roles(['CLIENTE', 'ADMIN', 'CAJERO_COMUNALES'], true);

if (!is_get()) {
    json_response([
        'ok' => false,
        'message' => 'Este endpoint solo admite peticiones GET.',
    ], 405);
}

$limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT);
if ($limit === false || $limit <= 0 || $limit > 200) {
    $limit = 50;
}

$pdo = db();
$scope = 'user';
$targetUserId = (int) $user['id'];

if ($user['rol'] !== 'CLIENTE') {
    $requestedId = filter_var($_GET['usuario_id'] ?? null, FILTER_VALIDATE_INT);
    if ($requestedId !== false && $requestedId > 0) {
        $targetUserId = (int) $requestedId;
    } elseif (($_GET['scope'] ?? '') === 'all') {
        $scope = 'all';
    }
}

if ($scope === 'all') {
    $rows = payment_confirmation_history_all($pdo, $limit);
} else {
    $rows = payment_confirmation_history_for_user($pdo, $targetUserId, $limit);
}

$data = [];
foreach ($rows as $row) {
    $row['tipo_servicio_label'] = payment_confirmation_type_label((string) $row['tipo_servicio']);
    $row['estado_label'] = payment_confirmation_status_label((string) $row['estado']);
    $row['mes_afectado_label'] = payment_confirmation_month_label(
        $row['mes_afectado'] !== null ? (int) $row['mes_afectado'] : null
    );
    $row['descripcion'] = payment_confirmation_describe($row);
    $data[] = $row;
}

json_response([
    'ok' => true,
    'scope' => $scope,
    'usuario_id' => $scope === 'all' ? null : $targetUserId,
    'data' => $data,
    'total' => count($data),
], 200);
