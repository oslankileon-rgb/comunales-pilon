<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

$user = require_roles(['CLIENTE']);
$pageTitle = 'Mi panel';
$hoy = hoy();

$contractsStatement = db()->prepare(
    'SELECT c.*, z.nombre AS zona, z.sector, r.estado AS recogida_estado, r.marcado_en
     FROM contratos_desechos c
     INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
     LEFT JOIN recogidas_diarias r ON r.contrato_id = c.id AND r.fecha = :hoy
     WHERE c.usuario_id = :usuario
     ORDER BY FIELD(c.estado, "ACTIVO", "PENDIENTE", "SUSPENDIDO", "CANCELADO"), c.created_at DESC'
);
$contractsStatement->execute([':hoy' => $hoy, ':usuario' => (int) $user['id']]);
$contracts = $contractsStatement->fetchAll();

$servicesStatement = db()->prepare(
    'SELECT id, fallecido_nombre, tipo, cementerio, fecha_servicio, presupuesto, estado, created_at
     FROM servicios_funerarios
     WHERE usuario_id = :usuario
     ORDER BY created_at DESC
     LIMIT 4'
);
$servicesStatement->execute([':usuario' => (int) $user['id']]);
$services = $servicesStatement->fetchAll();

$payments = payment_confirmation_history_for_user(db(), (int) $user['id'], 4);

$openServicesStatement = db()->prepare(
    'SELECT COUNT(*) FROM servicios_funerarios
     WHERE usuario_id = :usuario AND estado IN ("SOLICITADO", "PAGADO", "EN_PROCESO")'
);
$openServicesStatement->execute([':usuario' => (int) $user['id']]);
$openServices = (int) $openServicesStatement->fetchColumn();

$pendingPaymentsStatement = db()->prepare(
    'SELECT COUNT(*) FROM pagos_confirmaciones
     WHERE usuario_id = :usuario AND estado = "PENDIENTE"'
);
$pendingPaymentsStatement->execute([':usuario' => (int) $user['id']]);
$pendingPayments = (int) $pendingPaymentsStatement->fetchColumn();

$activeContracts = count(array_filter($contracts, static function (array $contract): bool {
    return $contract['estado'] === 'ACTIVO';
}));

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Panel del cliente</p>
        <h1>Hola, <?= e($user['nombre']) ?></h1>
        <p class="lead">Este es el estado de sus servicios comunales para hoy, <?= e(format_date($hoy)) ?>.</p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-primary" href="<?= e(url('/cliente/contratos.php')) ?>">Solicitar contrato</a>
        <a class="btn btn-secondary" href="<?= e(url('/servicios/funerario.php')) ?>">Servicio funerario</a>
    </div>
</div>

<div class="container">
    <section class="stat-grid" aria-label="Resumen">
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $activeContracts) ?></span>
            <span class="stat-label">Contratos activos</span>
        </article>
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $openServices) ?></span>
            <span class="stat-label">Servicios en curso</span>
        </article>
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $pendingPayments) ?></span>
            <span class="stat-label">Pagos pendientes</span>
        </article>
        <article class="stat-card stat-card-address">
            <span class="stat-label">Mi dirección registrada</span>
            <strong><?= e($user['calle_reparto']) ?> #<?= e($user['numero_vivienda']) ?></strong>
            <small>e/ <?= e($user['entrecalles']) ?></small>
        </article>
    </section>

    <div class="dashboard-grid">
        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Recogida de desechos</p>
                    <h2>Mi ruta de hoy</h2>
                </div>
                <a class="text-link" href="<?= e(url('/cliente/contratos.php')) ?>">Gestionar</a>
            </div>

            <?php if (!$contracts): ?>
                <div class="empty-state">
                    <h3>Aún no tiene contratos</h3>
                    <p>Solicite la recogida de desechos para su vivienda o negocio.</p>
                    <a class="btn btn-primary" href="<?= e(url('/cliente/contratos.php')) ?>">Crear solicitud</a>
                </div>
            <?php else: ?>
                <div class="route-list">
                    <?php foreach ($contracts as $contract): ?>
                        <?php
                        $displayStatus = $contract['recogida_estado'] ?: 'PENDIENTE';
                        if ($contract['estado'] !== 'ACTIVO') {
                            $displayStatus = $contract['estado'];
                        }
                        ?>
                        <article class="route-row">
                            <span class="route-pin <?= $displayStatus === 'RECOGIDO' ? 'pin-green' : ($displayStatus === 'INCIDENCIA' ? 'pin-red' : 'pin-orange') ?>" aria-hidden="true"></span>
                            <div class="route-main">
                                <strong><?= e($contract['zona']) ?> · #<?= e($contract['numero_vivienda']) ?></strong>
                                <small><?= e(contract_type_label($contract['tipo'])) ?> · <?= e($contract['sector']) ?></small>
                                <?php if ($contract['estado'] === 'ACTIVO'): ?>
                                    <small class="route-time">
                                        <?= $contract['recogida_estado']
                                            ? 'Marcada a las ' . e(date('g:i a', strtotime((string) $contract['marcado_en'])))
                                            : 'Pendiente de paso del cochero' ?>
                                    </small>
                                <?php endif; ?>
                            </div>
                            <div class="route-status">
                                <?= status_badge((string) $displayStatus) ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <aside class="card profile-card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Cuenta</p>
                    <h2>Mis datos</h2>
                </div>
            </div>
            <dl class="detail-list">
                <div><dt>Carnet</dt><dd><?= e($user['carnet_identidad']) ?></dd></div>
                <div><dt>Teléfono</dt><dd><a href="tel:<?= e(phone_tel((string) $user['telefono'])) ?>"><?= e($user['telefono']) ?></a></dd></div>
                <div><dt>Dirección</dt><dd><?= e($user['calle_reparto']) ?> #<?= e($user['numero_vivienda']) ?>, e/ <?= e($user['entrecalles']) ?></dd></div>
                <div><dt>Coordenadas</dt><dd><?= e($user['latitud'] . ', ' . $user['longitud']) ?></dd></div>
            </dl>
            <p class="hint">Para modificar sus datos, contacte a la oficina de Servicios Comunales.</p>
        </aside>
    </div>

    <div class="dashboard-grid">
        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Trámites</p>
                    <h2>Solicitudes funerarias</h2>
                </div>
                <a class="text-link" href="<?= e(url('/servicios/funerario.php')) ?>">Ver catálogo</a>
            </div>

            <?php if (!$services): ?>
                <div class="empty-state compact">
                    <p>No tiene solicitudes registradas.</p>
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/servicios/funerario.php')) ?>">Solicitar servicio</a>
                </div>
            <?php else: ?>
                <div class="simple-list">
                    <?php foreach ($services as $service): ?>
                        <article class="simple-item">
                            <div>
                                <strong><?= e($service['fallecido_nombre']) ?></strong>
                                <small><?= e(service_type_label((string) $service['tipo'])) ?> · <?= e(format_date($service['fecha_servicio'])) ?></small>
                                <small><?= e($service['cementerio']) ?> · <?= e(format_money($service['presupuesto'])) ?></small>
                            </div>
                            <?= status_badge((string) $service['estado']) ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <div>
                    <p class="eyebrow">Facturación</p>
                    <h2>Últimos pagos</h2>
                </div>
                <a class="text-link" href="<?= e(url('/pagos/reportar_transferencia.php')) ?>">Confirmar</a>
            </div>

            <?php if (!$payments): ?>
                <div class="empty-state compact">
                    <p>Todavía no ha reportado transferencias.</p>
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/pagos/reportar_transferencia.php')) ?>">Confirmar pago</a>
                </div>
            <?php else: ?>
                <div class="simple-list">
                    <?php foreach ($payments as $payment): ?>
                        <article class="simple-item">
                            <div>
                                <strong><?= e(format_money($payment['monto'])) ?> · <?= e(payment_confirmation_type_label((string) $payment['tipo_servicio'])) ?></strong>
                                <small><?= e(payment_confirmation_describe($payment)) ?></small>
                                <small><?= e(format_datetime($payment['fecha_reporte'])) ?> · Código <?= e($payment['codigo_transferencia']) ?></small>
                            </div>
                            <?= status_badge((string) $payment['estado']) ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
