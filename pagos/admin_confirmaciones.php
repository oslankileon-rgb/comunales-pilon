<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

$user = require_roles(['ADMIN', 'CAJERO_COMUNALES']);
$pageTitle = 'Confirmaciones de pago';

$pdo = db();
$pending = payment_confirmation_pending($pdo, 100);
$processed = payment_confirmation_processed($pdo, 80);
$counts = payment_confirmation_counts($pdo);
$total = array_sum($counts);

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Caja y conciliación</p>
        <h1>Confirmaciones de pago</h1>
        <p class="lead">
            No existe integración automática con Transfermóvil. Compare el número de transacción reportado por el cliente
            con el mensaje SMS recibido en el teléfono de la caja: deben coincidir el número, el monto y el teléfono.
            Solo entonces apruebe el pago. La aprobación activa el contrato o marca la orden funeraria como pagada.
        </p>
    </div>
    <div class="page-head-actions">
        <?php if ($user['rol'] === 'ADMIN'): ?>
            <a class="btn btn-ghost" href="<?= e(url('/admin/dashboard.php')) ?>">Volver al panel</a>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?= e(url('/pagos/reporte_diario.php')) ?>">Cierre del día</a>
        <a class="btn btn-secondary" href="<?= e(url('/pagos/admin_confirmaciones.php')) ?>">Actualizar</a>
    </div>
</div>

<div class="container">
    <section class="stat-grid" aria-label="Resumen de confirmaciones">
        <article class="stat-card <?= $counts['PENDIENTE'] ? 'stat-alert' : '' ?>">
            <span class="stat-value"><?= e((string) $counts['PENDIENTE']) ?></span>
            <span class="stat-label">Pendientes</span>
            <small>Requieren revisión</small>
        </article>
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $counts['APROBADO']) ?></span>
            <span class="stat-label">Aprobadas</span>
            <small>Servicios actualizados</small>
        </article>
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $counts['RECHAZADO']) ?></span>
            <span class="stat-label">Rechazadas</span>
            <small>Con motivo visible al cliente</small>
        </article>
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $total) ?></span>
            <span class="stat-label">Total reportado</span>
            <small>Histórico del módulo</small>
        </article>
    </section>

    <section class="section-heading section-heading-left">
        <p class="eyebrow">Por conciliar</p>
        <h2><?= count($pending) ?> pago(s) pendiente(s)</h2>
    </section>

    <?php if (!$pending): ?>
        <div class="card empty-state">
            <h3>No hay confirmaciones pendientes</h3>
            <p>Todas las transferencias reportadas han sido revisadas.</p>
        </div>
    <?php else: ?>
        <div class="review-list">
            <?php foreach ($pending as $payment): ?>
                <article class="review-card">
                    <div class="review-head">
                        <div>
                            <span class="badge badge-tipo"><?= e(payment_confirmation_type_label((string) $payment['tipo_servicio'])) ?></span>
                            <?= status_badge((string) $payment['estado']) ?>
                            <h3><?= e(format_money($payment['monto'])) ?></h3>
                            <p class="review-target"><?= e(payment_confirmation_describe($payment)) ?></p>
                        </div>
                        <div class="review-meta">
                            <strong><?= e($payment['nombre'] . ' ' . $payment['apellidos']) ?></strong>
                            <small>CI <?= e($payment['carnet_identidad']) ?> · Tel. registrado <?= e($payment['telefono']) ?></small>
                            <small>Compárelo con el teléfono que aparece en el mensaje.</small>
                            <small>Reportado: <?= e(format_datetime($payment['fecha_reporte'])) ?></small>
                        </div>
                    </div>

                    <dl class="review-details">
                        <div><dt>N.º de transacción</dt><dd><strong><?= e($payment['codigo_transferencia']) ?></strong></dd></div>
                        <div><dt>Periodo fiscal</dt><dd><?= (int) $payment['periodo_fiscal'] ?></dd></div>
                        <div>
                            <dt>Mes afectado</dt>
                            <dd><?= $payment['mes_afectado'] !== null ? e(ucfirst(month_name((int) $payment['mes_afectado']))) : 'No aplica' ?></dd>
                        </div>
                        <div><dt>Referencia</dt><dd><?= e(payment_confirmation_describe($payment)) ?></dd></div>
                        <div><dt>Monto reportado</dt><dd><strong><?= e(format_money($payment['monto'])) ?></strong></dd></div>
                    </dl>

                    <form action="<?= e(url('/pagos/admin_procesar_pago.php')) ?>" method="post"
                          class="review-form" data-disable-on-submit>
                        <?= csrf_field() ?>
                        <input type="hidden" name="pago_id" value="<?= (int) $payment['id'] ?>">
                        <label class="verify-check">
                            <input type="checkbox" name="verificado_sms" value="1" required>
                            <span>
                                Verifiqué el mensaje de Transfermóvil / EnZona recibido en el teléfono de la caja:
                                el <strong>número de transacción</strong>, el <strong>monto</strong> y el
                                <strong>teléfono</strong> coinciden con este reporte.
                            </span>
                        </label>
                        <div class="field">
                            <label for="motivo-<?= (int) $payment['id'] ?>">Motivo del rechazo</label>
                            <input id="motivo-<?= (int) $payment['id'] ?>" name="motivo_rechazo" type="text"
                                   maxlength="255" placeholder="Obligatorio solo si rechaza el pago">
                        </div>
                        <div class="review-actions">
                            <button class="btn btn-primary" type="submit" name="accion" value="aprobar">Aprobar pago</button>
                            <button class="btn btn-danger" type="submit" name="accion" value="rechazar">Rechazar</button>
                        </div>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="section-heading section-heading-left section-gap">
        <p class="eyebrow">Historial</p>
        <h2>Confirmaciones procesadas</h2>
    </section>

    <div class="table-wrap card">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th>Destino</th>
                    <th>Transacción / periodo</th>
                    <th>Monto</th>
                    <th>Estado</th>
                    <th>Validado por</th>
                    <th>Fecha</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$processed): ?>
                    <tr><td colspan="7" class="empty-cell">No hay confirmaciones procesadas.</td></tr>
                <?php endif; ?>
                <?php foreach ($processed as $payment): ?>
                    <tr>
                        <td><?= e($payment['nombre'] . ' ' . $payment['apellidos']) ?></td>
                        <td><?= e(payment_confirmation_describe($payment)) ?></td>
                        <td>
                            <?= e($payment['codigo_transferencia']) ?><br>
                            <small>
                                <?= (int) $payment['periodo_fiscal'] ?>
                                <?= $payment['mes_afectado'] !== null ? ' · ' . e(ucfirst(month_name((int) $payment['mes_afectado']))) : '' ?>
                            </small>
                        </td>
                        <td><?= e(format_money($payment['monto'])) ?></td>
                        <td>
                            <?= status_badge((string) $payment['estado']) ?>
                            <?php if ($payment['estado'] === 'RECHAZADO' && $payment['motivo_rechazo']): ?>
                                <br><small><?= e($payment['motivo_rechazo']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= $payment['admin_nombre'] ? e($payment['admin_nombre'] . ' ' . $payment['admin_apellidos']) : '—' ?>
                        </td>
                        <td><?= e(format_datetime($payment['fecha_validacion'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
