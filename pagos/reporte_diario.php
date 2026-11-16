<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

/**
 * Cierre de caja diario.
 *
 * Lista los pagos aprobados y validados en una fecha, con el número de
 * transacción, el servicio y los datos del cliente. El documento se puede
 * descargar en CSV (Excel) o imprimir/guardar como PDF para el departamento
 * de economía.
 */

$user = require_roles(['ADMIN', 'CAJERO_COMUNALES']);
$pageTitle = 'Cierre de caja diario';
$bodyClass = 'report-page';

$fechaParam = trim((string) ($_GET['fecha'] ?? ''));
$fecha = payment_confirmation_parse_date($fechaParam);
$dateError = false;

if ($fecha === null) {
    $dateError = $fechaParam !== '';
    $fecha = date('Y-m-d');
}

$pdo = db();
$rows = payment_confirmation_daily_report($pdo, $fecha);
$summary = payment_confirmation_daily_summary($rows);

$previousDate = (new DateTimeImmutable($fecha))->modify('-1 day')->format('Y-m-d');
$nextDate = (new DateTimeImmutable($fecha))->modify('+1 day')->format('Y-m-d');
$today = date('Y-m-d');

$querySuffix = '?fecha=' . rawurlencode($fecha);
$labels = payment_confirmation_types();

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Caja y auditoría</p>
        <h1>Cierre de caja diario</h1>
        <p class="lead">
            Pagos aprobados y validados el <?= e(format_date($fecha)) ?>.
            Descargue el documento para el departamento de economía o imprímalo para firmar el cierre.
        </p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-ghost" href="<?= e(url('/pagos/admin_confirmaciones.php')) ?>">Volver a confirmaciones</a>
        <a class="btn btn-secondary" href="<?= e(url('/pagos/exportar_reporte_diario.php' . $querySuffix)) ?>">Descargar CSV</a>
        <button class="btn btn-primary" type="button" data-print-report>Imprimir / PDF</button>
    </div>
</div>

<div class="container">
    <form class="card report-filters" action="<?= e(url('/pagos/reporte_diario.php')) ?>" method="get">
        <div class="field">
            <label for="fecha">Fecha del cierre</label>
            <input id="fecha" name="fecha" type="date" value="<?= e($fecha) ?>" required>
        </div>
        <div class="report-filter-actions">
            <button class="btn btn-secondary" type="submit">Ver cierre</button>
            <a class="btn btn-ghost" href="<?= e(url('/pagos/reporte_diario.php?fecha=' . $previousDate)) ?>">Día anterior</a>
            <?php if ($fecha !== $today): ?>
                <a class="btn btn-ghost" href="<?= e(url('/pagos/reporte_diario.php?fecha=' . $today)) ?>">Hoy</a>
            <?php endif; ?>
            <?php if ($nextDate <= $today): ?>
                <a class="btn btn-ghost" href="<?= e(url('/pagos/reporte_diario.php?fecha=' . $nextDate)) ?>">Día siguiente</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if ($dateError): ?>
        <div class="alert alert-warning">La fecha indicada no es válida. Se muestra el día de hoy.</div>
    <?php endif; ?>

    <section class="stat-grid stat-grid-compact" aria-label="Resumen del cierre">
        <article class="stat-card">
            <span class="stat-value"><?= e(format_money($summary['total'])) ?></span>
            <span class="stat-label">Total recaudado</span>
            <small><?= (int) $summary['count'] ?> pago(s) aprobado(s)</small>
        </article>
        <?php foreach ($labels as $type => $label): ?>
            <?php $typeSummary = $summary['por_tipo'][$type] ?? ['count' => 0, 'total' => 0.0]; ?>
            <article class="stat-card">
                <span class="stat-value"><?= e((string) $typeSummary['count']) ?></span>
                <span class="stat-label"><?= e($label) ?></span>
                <small><?= e(format_money($typeSummary['total'])) ?></small>
            </article>
        <?php endforeach; ?>
    </section>

    <div class="card report-document">
        <div class="report-letterhead">
            <div>
                <p class="eyebrow">Empresa Municipal de Servicios Comunales de Pilón</p>
                <h2>Cierre de caja diario</h2>
                <p class="muted">Pagos por transferencia aprobados y validados</p>
            </div>
            <div class="report-letterhead-meta">
                <p><strong>Fecha:</strong> <?= e(format_date($fecha)) ?></p>
                <p><strong>Emitido:</strong> <?= e(format_datetime(date('Y-m-d H:i:s'))) ?></p>
                <p><strong>Responsable:</strong> <?= e($user['nombre'] . ' ' . $user['apellidos']) ?></p>
            </div>
        </div>

        <?php if (!$rows): ?>
            <div class="empty-state compact">
                <h3>No hay pagos aprobados en esta fecha</h3>
                <p>Cuando la caja apruebe transferencias, aparecerán en este cierre.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table report-table">
                    <thead>
                        <tr>
                            <th>N.º confirmación</th>
                            <th>N.º transacción</th>
                            <th>Cliente</th>
                            <th>CI / teléfono</th>
                            <th>Servicio o contrato</th>
                            <th>Periodo / mes</th>
                            <th>Monto</th>
                            <th>Validado por</th>
                            <th>Fecha y hora</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $payment): ?>
                            <tr>
                                <td>#<?= (int) $payment['id'] ?></td>
                                <td><strong><?= e($payment['codigo_transferencia']) ?></strong></td>
                                <td>
                                    <?= e($payment['nombre'] . ' ' . $payment['apellidos']) ?><br>
                                    <small><?= e(payment_confirmation_type_label((string) $payment['tipo_servicio'])) ?></small>
                                </td>
                                <td>
                                    <?= e($payment['carnet_identidad']) ?><br>
                                    <small><?= e($payment['telefono']) ?></small>
                                </td>
                                <td><?= e(payment_confirmation_describe($payment)) ?></td>
                                <td>
                                    <?= (int) $payment['periodo_fiscal'] ?>
                                    <?php if ($payment['mes_afectado'] !== null): ?>
                                        <br><small><?= e(ucfirst(month_name((int) $payment['mes_afectado']))) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= e(format_money($payment['monto'])) ?></strong></td>
                                <td>
                                    <?= $payment['admin_nombre']
                                        ? e($payment['admin_nombre'] . ' ' . $payment['admin_apellidos'])
                                        : '—' ?>
                                </td>
                                <td><?= e(format_datetime($payment['fecha_validacion'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="6">Total del día</th>
                            <th><?= e(format_money($summary['total'])) ?></th>
                            <th colspan="2"><?= (int) $summary['count'] ?> pago(s)</th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="report-signatures print-only">
                <div>
                    <span>Elaborado por (cajero)</span>
                    <span>Firma y sello</span>
                </div>
                <div>
                    <span>Revisado por Economía</span>
                    <span>Firma y sello</span>
                </div>
            </div>
        <?php endif; ?>

        <p class="report-footnote">
            Documento generado automáticamente por la plataforma de Servicios Comunales.
            La aprobación implica que la caja verificó el número de transacción, el monto y el teléfono
            contra el mensaje de Transfermóvil / EnZona.
        </p>
    </div>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
