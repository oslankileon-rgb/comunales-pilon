<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

$user = require_roles(['CLIENTE']);
$pageTitle = 'Confirmar pago por transferencia';
$pdo = db();
$paymentConfig = $pdo->query('SELECT beneficiario, cuenta, qr_filename FROM configuracion_pagos WHERE id = 1')->fetch();

$old = payment_confirmation_pull_old_input();

$contractsStatement = $pdo->prepare(
    'SELECT c.id, c.estado, c.tarifa_mensual, c.numero_vivienda,
            c.ultimo_periodo_pagado, c.ultimo_mes_pagado,
            z.nombre AS zona
     FROM contratos_desechos c
     INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
     WHERE c.usuario_id = :usuario AND c.estado <> "CANCELADO"
     ORDER BY FIELD(c.estado, "SUSPENDIDO", "PENDIENTE", "ACTIVO"), z.nombre'
);
$contractsStatement->execute([':usuario' => (int) $user['id']]);
$contracts = $contractsStatement->fetchAll();

$servicesStatement = $pdo->prepare(
    'SELECT id, tipo, fallecido_nombre, presupuesto, estado, fecha_servicio
     FROM servicios_funerarios
     WHERE usuario_id = :usuario AND estado <> "CANCELADO"
     ORDER BY created_at DESC'
);
$servicesStatement->execute([':usuario' => (int) $user['id']]);
$services = $servicesStatement->fetchAll();

$targets = [];

foreach ($contracts as $contract) {
    $key = 'DESECHOS_SOLIDOS:' . (int) $contract['id'];
    $targets[$key] = [
        'tipo' => 'DESECHOS_SOLIDOS',
        'referencia_id' => (int) $contract['id'],
        'label' => 'Desechos · ' . $contract['zona'] . ' #' . $contract['numero_vivienda'],
        'amount' => (float) $contract['tarifa_mensual'],
        'month_required' => true,
        'estado' => (string) $contract['estado'],
        'group' => 'Contratos de desechos',
        'detail' => 'Último pago: ' . ($contract['ultimo_periodo_pagado']
            ? month_name((int) $contract['ultimo_mes_pagado']) . ' ' . (int) $contract['ultimo_periodo_pagado']
            : 'sin registrar'),
    ];
}

foreach ($services as $service) {
    $tipo = $service['tipo'] === 'MANTENIMIENTO_BOVEDA'
        ? 'MANTENIMIENTO_BOVEDA'
        : 'SERVICIO_FUNERARIO';
    $key = $tipo . ':' . (int) $service['id'];
    $targets[$key] = [
        'tipo' => $tipo,
        'referencia_id' => (int) $service['id'],
        'label' => payment_confirmation_type_label($tipo) . ' · ' . $service['fallecido_nombre'],
        'amount' => (float) $service['presupuesto'],
        'month_required' => false,
        'estado' => (string) $service['estado'],
        'group' => 'Servicios funerarios y bóvedas',
        'detail' => 'Servicio del ' . format_date($service['fecha_servicio']),
    ];
}

$selectedKey = (string) ($old['destino'] ?? '');
if ($selectedKey === '' && !empty($old['tipo_servicio']) && !empty($old['referencia_id'])) {
    $selectedKey = strtoupper((string) $old['tipo_servicio']) . ':' . (int) $old['referencia_id'];
}

if ($selectedKey === '' && isset($_GET['destino'])) {
    $parsed = payment_confirmation_parse_target((string) $_GET['destino']);
    if ($parsed !== null) {
        $selectedKey = $parsed['tipo'] . ':' . $parsed['id'];
    }
}

if (!isset($targets[$selectedKey])) {
    $targetKeys = array_keys($targets);
    $selectedKey = isset($targetKeys[0]) ? (string) $targetKeys[0] : '';
}

$selectedTarget = $targets[$selectedKey] ?? null;

$form = [
    'destino' => $selectedKey,
    'tipo_servicio' => $selectedTarget['tipo'] ?? '',
    'referencia_id' => $selectedTarget['referencia_id'] ?? '',
    'monto' => isset($old['monto']) && $old['monto'] !== ''
        ? (string) $old['monto']
        : ($selectedTarget ? number_format((float) $selectedTarget['amount'], 2, '.', '') : ''),
    'codigo_transferencia' => (string) ($old['codigo_transferencia'] ?? ''),
    'periodo_fiscal' => (string) ($old['periodo_fiscal'] ?? date('Y')),
    'mes_afectado' => (string) ($old['mes_afectado'] ?? ''),
];

$history = payment_confirmation_history_for_user($pdo, (int) $user['id'], 50);

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Confirmación y verificación</p>
        <h1>Reportar pago por transferencia</h1>
        <p class="lead">
            Reporte el código exacto de su operación de Transfermóvil, EnZona o transferencia bancaria.
            La administración validará el movimiento antes de activar el servicio.
        </p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-ghost" href="<?= e(url('/cliente/dashboard.php')) ?>">Volver al panel</a>
        <a class="btn btn-secondary" href="<?= e(url('/pagos/registrar_pago.php')) ?>">Efectivo u otro método</a>
    </div>
</div>

<div class="container form-layout form-layout-wide">
    <section class="card">
        <?php if (!$targets): ?>
            <div class="empty-state">
                <h2>No tiene servicios disponibles para pago</h2>
                <p>Primero solicite un contrato de desechos o un servicio funerario.</p>
                <div class="hero-actions">
                    <a class="btn btn-primary" href="<?= e(url('/cliente/contratos.php')) ?>">Solicitar contrato</a>
                    <a class="btn btn-secondary" href="<?= e(url('/servicios/funerario.php')) ?>">Servicio funerario</a>
                </div>
            </div>
        <?php else: ?>
            <div class="card-head">
                <div>
                    <p class="eyebrow">Nueva confirmación</p>
                    <h2>Datos de la transferencia</h2>
                </div>
                <span class="step-pill">Queda en revisión</span>
            </div>

            <form action="<?= e(url('/pagos/procesar_reporte_pago.php')) ?>" method="post"
                  class="form-stack" data-transfer-form data-disable-on-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="tipo_servicio" value="<?= e($form['tipo_servicio']) ?>" data-transfer-type>
                <input type="hidden" name="referencia_id" value="<?= e((string) $form['referencia_id']) ?>" data-transfer-ref>

                <div class="field">
                    <label for="destino">¿Qué va a pagar? <span class="required">*</span></label>
                    <select id="destino" name="destino" required data-transfer-target>
                        <option value="">Seleccione un contrato o servicio</option>
                        <?php
                        $currentGroup = '';
                        foreach ($targets as $key => $target):
                            if ($target['group'] !== $currentGroup):
                                if ($currentGroup !== ''): ?>
                                    </optgroup>
                                <?php endif; ?>
                                <optgroup label="<?= e($target['group']) ?>">
                                <?php $currentGroup = $target['group']; ?>
                            <?php endif; ?>
                            <option value="<?= e($key) ?>"
                                    data-tipo="<?= e($target['tipo']) ?>"
                                    data-referencia="<?= (int) $target['referencia_id'] ?>"
                                    data-amount="<?= e(number_format((float) $target['amount'], 2, '.', '')) ?>"
                                    data-month-required="<?= $target['month_required'] ? '1' : '0' ?>"
                                    <?= selected($form['destino'], $key) ?>>
                                <?= e($target['label']) ?> · <?= e(format_money($target['amount'])) ?> · <?= e(status_label($target['estado'])) ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if ($currentGroup !== ''): ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                    <p class="hint">Solo aparecen contratos y servicios asociados a su cuenta.</p>
                </div>

                <div class="form-grid">
                    <div class="field">
                        <label for="monto">Monto transferido (CUP) <span class="required">*</span></label>
                        <input id="monto" name="monto" type="number" min="0.01" max="999999.99" step="0.01"
                               inputmode="decimal" required value="<?= e($form['monto']) ?>" data-transfer-amount>
                        <p class="hint">Se propone el importe del servicio; ajústelo si pagó otra suma.</p>
                    </div>
                    <div class="payment-qr-inline">
                        <strong>Pague con Transfermóvil</strong>
                        <?php if (!empty($paymentConfig['qr_filename'])): ?>
                            <img src="<?= e(url('/pagos/qr_transfermovil.php')) ?>" alt="Código QR de Transfermóvil">
                        <?php else: ?>
                            <p class="hint">El código QR aún no está configurado. Solicítelo a la administración.</p>
                        <?php endif; ?>
                        <?php if (!empty($paymentConfig['beneficiario'])): ?><span><?= e($paymentConfig['beneficiario']) ?></span><?php endif; ?>
                        <?php if (!empty($paymentConfig['cuenta'])): ?><span>Cuenta o teléfono: <?= e($paymentConfig['cuenta']) ?></span><?php endif; ?>
                    </div>
                </div>

                <div class="form-grid">
                    <div class="field">
                        <label for="periodo_fiscal">Periodo fiscal <span class="required">*</span></label>
                        <input id="periodo_fiscal" name="periodo_fiscal" type="number" min="2000" max="2100"
                               step="1" inputmode="numeric" required value="<?= e($form['periodo_fiscal']) ?>">
                    </div>
                </div>

                <div class="field" data-transfer-month-field<?= $selectedTarget && $selectedTarget['month_required'] ? '' : ' hidden' ?>>
                    <label for="mes_afectado">Mes que corresponde al pago</label>
                    <select id="mes_afectado" name="mes_afectado" data-transfer-month>
                        <option value="">Seleccione el mes</option>
                        <?php for ($month = 1; $month <= 12; $month++): ?>
                            <option value="<?= $month ?>" <?= selected($form['mes_afectado'], (string) $month) ?>>
                                <?= e(ucfirst(month_name($month))) ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                    <p class="hint">Obligatorio para mensualidades de recogida de desechos.</p>
                </div>

                <div class="field">
                    <label for="codigo_transferencia">Número de transacción del mensaje de Transfermóvil / EnZona <span class="required">*</span></label>
                    <input id="codigo_transferencia" name="codigo_transferencia" type="text" maxlength="60"
                           required autocomplete="off" spellcheck="false"
                           value="<?= e($form['codigo_transferencia']) ?>"
                           placeholder="Ej.: 1234567890">
                    <p class="hint">
                        Escríbalo exactamente como aparece en el mensaje SMS que recibió al pagar. La caja comparará ese
                        número, el monto y el teléfono con el mensaje de Transfermóvil antes de aprobar.
                        No se aceptan números repetidos en revisión o aprobados.
                    </p>
                </div>

                <div class="payment-instructions">
                    <strong>Importante:</strong>
                    <p>
                        Realice primero la transferencia y después reporte el número de transacción del mensaje.
                        El pago queda <strong>PENDIENTE</strong> hasta que la caja lo compare con el mensaje recibido
                        en el teléfono y lo apruebe. Si el número ya está en revisión o aprobado, el sistema rechazará
                        el nuevo reporte.
                    </p>
                </div>

                <div class="form-actions">
                    <button class="btn btn-primary btn-lg" type="submit">Enviar confirmación</button>
                    <span class="hint">No se activa ningún contrato hasta la aprobación.</span>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <aside class="card info-card">
        <h2>Cómo funciona</h2>
        <ol class="check-list">
            <li>Transfiera por Transfermóvil, EnZona o desde el banco.</li>
            <li>Registre aquí el número de transacción del mensaje SMS y el mes pagado.</li>
            <li>La caja compara el número, el monto y el teléfono con el mensaje recibido.</li>
            <li>Si se aprueba, el contrato se activa y el mes queda registrado.</li>
        </ol>
        <dl class="detail-list">
            <div><dt>Pendiente</dt><dd>En cola de revisión.</dd></div>
            <div><dt>Aprobado</dt><dd>Pago confirmado y servicio actualizado.</dd></div>
            <div><dt>Rechazado</dt><dd>Se muestra el motivo para corregir.</dd></div>
        </dl>
        <p class="privacy-note">El número de transacción es único mientras el pago esté pendiente o aprobado.</p>
    </aside>
</div>

<div class="container section-gap">
    <div class="section-heading section-heading-left">
        <p class="eyebrow">Historial</p>
        <h2>Mis confirmaciones de pago</h2>
    </div>

    <?php if (!$history): ?>
        <div class="card empty-state compact"><p>Todavía no ha reportado pagos por transferencia.</p></div>
    <?php else: ?>
        <div class="payment-list">
            <?php foreach ($history as $payment): ?>
                <article class="payment-card">
                    <div>
                        <div class="payment-title">
                            <?= status_badge((string) $payment['estado']) ?>
                            <span class="badge badge-tipo"><?= e(payment_confirmation_type_label((string) $payment['tipo_servicio'])) ?></span>
                            <span class="request-id">Pago #<?= (int) $payment['id'] ?></span>
                        </div>
                        <h3><?= e(format_money($payment['monto'])) ?></h3>
                        <p class="hint"><?= e(payment_confirmation_describe($payment)) ?></p>
                        <p class="hint">
                            Número de transacción: <strong><?= e($payment['codigo_transferencia']) ?></strong>
                            · Periodo <?= (int) $payment['periodo_fiscal'] ?>
                            <?php if ($payment['mes_afectado'] !== null): ?>
                                · <?= e(ucfirst(month_name((int) $payment['mes_afectado']))) ?>
                            <?php endif; ?>
                        </p>
                        <p class="hint">
                            Reportado: <?= e(format_datetime($payment['fecha_reporte'])) ?>
                            <?php if ($payment['fecha_validacion']): ?>
                                · Validado: <?= e(format_datetime($payment['fecha_validacion'])) ?>
                            <?php endif; ?>
                        </p>
                        <?php if ($payment['estado'] === 'RECHAZADO' && $payment['motivo_rechazo']): ?>
                            <p class="payment-admin-note"><strong>Motivo del rechazo:</strong> <?= e($payment['motivo_rechazo']) ?></p>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
