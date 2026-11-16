<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

/**
 * Descarga CSV del cierre de caja diario.
 *
 * Incluye únicamente pagos APROBADOS y validados en la fecha indicada, con
 * número de confirmación, número de transacción, cliente, servicio y monto.
 * El archivo usa UTF-8 con BOM y punto y coma como separador para abrirse
 * directamente en Excel en configuración regional española.
 */

$user = require_roles(['ADMIN', 'CAJERO_COMUNALES']);

if (!is_get()) {
    redirect('/pagos/reporte_diario.php');
}

$fecha = payment_confirmation_parse_date((string) ($_GET['fecha'] ?? ''));
if ($fecha === null) {
    flash('error', 'La fecha del cierre no es válida.');
    redirect('/pagos/reporte_diario.php');
}

$pdo = db();
$rows = payment_confirmation_daily_report($pdo, $fecha);
$summary = payment_confirmation_daily_summary($rows);

$filename = 'cierre_caja_' . $fecha . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'wb');
if ($out === false) {
    exit;
}

// BOM para que Excel reconozca UTF-8.
fwrite($out, "\xEF\xBB\xBF");

$line = static function (array $cells) use ($out) {
    $escaped = array_map(
        static function ($cell): string {
            return '"' . str_replace('"', '""', (string) $cell) . '"';
        },
        $cells
    );
    fwrite($out, implode(';', $escaped) . "\r\n");
};

$line(['Empresa Municipal de Servicios Comunales de Pilón']);
$line(['Cierre de caja diario - pagos aprobados y validados']);
$line(['Fecha del cierre', $fecha]);
$line(['Emitido', date('d/m/Y H:i')]);
$line(['Responsable', $user['nombre'] . ' ' . $user['apellidos']]);
$line([]);

$line([
    'N.º confirmación',
    'N.º transacción',
    'Cliente',
    'Carnet de identidad',
    'Teléfono',
    'Tipo de servicio',
    'Servicio o contrato',
    'Monto (CUP)',
    'Periodo fiscal',
    'Mes afectado',
    'Fecha de reporte',
    'Validado por',
    'Fecha de validación',
]);

foreach ($rows as $payment) {
    $mes = $payment['mes_afectado'] !== null
        ? ucfirst(month_name((int) $payment['mes_afectado']))
        : '';

    $line([
        (int) $payment['id'],
        (string) $payment['codigo_transferencia'],
        trim((string) $payment['nombre'] . ' ' . (string) $payment['apellidos']),
        (string) $payment['carnet_identidad'],
        (string) $payment['telefono'],
        payment_confirmation_type_label((string) $payment['tipo_servicio']),
        payment_confirmation_describe($payment),
        number_format((float) $payment['monto'], 2, ',', ''),
        (int) $payment['periodo_fiscal'],
        $mes,
        format_datetime($payment['fecha_reporte']),
        $payment['admin_nombre']
            ? trim((string) $payment['admin_nombre'] . ' ' . (string) $payment['admin_apellidos'])
            : '',
        format_datetime($payment['fecha_validacion']),
    ]);
}

$line([]);
$line([
    'TOTAL',
    (int) $summary['count'] . ' pago(s)',
    '',
    '',
    '',
    '',
    '',
    number_format((float) $summary['total'], 2, ',', ''),
    '',
    '',
    '',
    '',
    '',
]);

fclose($out);
exit;
