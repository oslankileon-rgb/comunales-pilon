<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once APP_ROOT . '/includes/pagos_confirmaciones.php';

$user = require_roles(['ADMIN']);
$pageTitle = 'Panel administrativo';
$today = hoy();

$counts = [
    'usuarios' => (int) db()->query('SELECT COUNT(*) FROM usuarios WHERE activo = 1')->fetchColumn(),
    'clientes' => (int) db()->query('SELECT COUNT(*) FROM usuarios WHERE activo = 1 AND rol = "CLIENTE"')->fetchColumn(),
    'contratos_activos' => (int) db()->query('SELECT COUNT(*) FROM contratos_desechos WHERE estado = "ACTIVO"')->fetchColumn(),
    'contratos_pendientes' => (int) db()->query('SELECT COUNT(*) FROM contratos_desechos WHERE estado = "PENDIENTE"')->fetchColumn(),
    'confirmaciones_pendientes' => payment_confirmation_pending_count(db()),
    'servicios_abiertos' => (int) db()->query('SELECT COUNT(*) FROM servicios_funerarios WHERE estado IN ("SOLICITADO", "PAGADO", "EN_PROCESO")')->fetchColumn(),
];

$collectionStatement = db()->prepare(
    'SELECT COUNT(DISTINCT c.id) AS total,
            COUNT(DISTINCT r.contrato_id) AS recogidas
     FROM contratos_desechos c
     INNER JOIN asignacion_rutas a
        ON a.zona_calle_id = c.zona_calle_id AND a.fecha = :fecha_ruta
     LEFT JOIN recogidas_diarias r
        ON r.contrato_id = c.id AND r.fecha = :fecha_recogida
     WHERE c.estado = "ACTIVO"'
);
$collectionStatement->execute([':fecha_ruta' => $today, ':fecha_recogida' => $today]);
$collection = $collectionStatement->fetch() ?: ['total' => 0, 'recogidas' => 0];

$markedStatement = db()->prepare(
    'SELECT COUNT(*) FROM recogidas_diarias WHERE fecha = :fecha'
);
$markedStatement->execute([':fecha' => $today]);
$todayMarked = (int) $markedStatement->fetchColumn();

$pendingPayments = payment_confirmation_pending(db(), 5);

$pendingContracts = db()->query(
    'SELECT c.id, c.tipo, c.calle_reparto, c.numero_vivienda, c.tarifa_mensual, c.created_at,
            u.nombre, u.apellidos, z.nombre AS zona
     FROM contratos_desechos c
     INNER JOIN usuarios u ON u.id = c.usuario_id
     INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
     WHERE c.estado = "PENDIENTE"
     ORDER BY c.created_at ASC LIMIT 5'
)->fetchAll();

$openServices = db()->query(
    'SELECT s.id, s.fallecido_nombre, s.tipo, s.fecha_servicio, s.presupuesto, s.estado,
            u.nombre, u.apellidos
     FROM servicios_funerarios s
     INNER JOIN usuarios u ON u.id = s.usuario_id
     WHERE s.estado IN ("SOLICITADO", "PAGADO", "EN_PROCESO")
     ORDER BY FIELD(s.estado, "PAGADO", "SOLICITADO", "EN_PROCESO"), s.fecha_servicio ASC LIMIT 5'
)->fetchAll();

$routesStatement = db()->prepare(
    'SELECT a.id, a.estado, z.nombre AS zona, u.nombre AS cochero,
            (SELECT COUNT(*) FROM contratos_desechos c WHERE c.zona_calle_id = a.zona_calle_id AND c.estado = "ACTIVO") AS contratos,
            (SELECT COUNT(*) FROM recogidas_diarias r WHERE r.asignacion_id = a.id AND r.fecha = a.fecha) AS marcadas
     FROM asignacion_rutas a
     INNER JOIN zonas_calles z ON z.id = a.zona_calle_id
     INNER JOIN usuarios u ON u.id = a.cochero_id
     WHERE a.fecha = :fecha
     ORDER BY z.orden_ruta'
);
$routesStatement->execute([':fecha' => $today]);
$routes = $routesStatement->fetchAll();

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Administración municipal</p>
        <h1>Panel de control</h1>
        <p class="lead">Resumen operativo de Servicios Comunales de Pilón para hoy, <?= e(format_date($today)) ?>.</p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-primary" href="<?= e(url('/admin/rutas.php')) ?>">Asignar ruta</a>
        <a class="btn btn-secondary" href="<?= e(url('/pagos/admin_confirmaciones.php')) ?>">Confirmar pagos</a>
        <a class="btn btn-secondary" href="<?= e(url('/pagos/reporte_diario.php')) ?>">Cierre del día</a>
    </div>
</div>

<div class="container">
    <section class="stat-grid" aria-label="Indicadores">
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $counts['clientes']) ?></span>
            <span class="stat-label">Clientes activos</span>
            <small>de <?= e((string) $counts['usuarios']) ?> usuarios</small>
        </article>
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $counts['contratos_activos']) ?></span>
            <span class="stat-label">Contratos activos</span>
            <small><?= e((string) $counts['contratos_pendientes']) ?> por aprobar</small>
        </article>
        <article class="stat-card <?= $counts['confirmaciones_pendientes'] ? 'stat-alert' : '' ?>">
            <span class="stat-value"><?= e((string) $counts['confirmaciones_pendientes']) ?></span>
            <span class="stat-label">Transferencias por validar</span>
            <small>Requieren revisión</small>
        </article>
        <article class="stat-card">
            <span class="stat-value"><?= e((string) $todayMarked) ?>/<?= e((string) ($collection['total'] ?? 0)) ?></span>
            <span class="stat-label">Paradas marcadas hoy</span>
            <small><?= e((string) $counts['servicios_abiertos']) ?> servicios funerarios abiertos</small>
        </article>
    </section>

    <div class="dashboard-grid">
        <section class="card">
            <div class="card-head">
                <div><p class="eyebrow">Cobros</p><h2>Confirmaciones pendientes</h2></div>
                <a class="text-link" href="<?= e(url('/pagos/admin_confirmaciones.php')) ?>">Ver todas</a>
            </div>
            <?php if (!$pendingPayments): ?>
                <div class="empty-state compact"><p>No hay transferencias pendientes de validación.</p></div>
            <?php else: ?>
                <div class="simple-list">
                    <?php foreach ($pendingPayments as $payment): ?>
                        <article class="simple-item">
                            <div>
                                <strong><?= e(format_money($payment['monto'])) ?> · <?= e(payment_confirmation_type_label((string) $payment['tipo_servicio'])) ?></strong>
                                <small><?= e($payment['nombre'] . ' ' . $payment['apellidos']) ?></small>
                                <small>
                                    <?= e(payment_confirmation_describe($payment)) ?>
                                    · <?= e(format_datetime($payment['fecha_reporte'])) ?>
                                </small>
                            </div>
                            <?= status_badge('PENDIENTE') ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <div><p class="eyebrow">Desechos</p><h2>Contratos por aprobar</h2></div>
                <a class="text-link" href="<?= e(url('/admin/contratos.php?estado=PENDIENTE')) ?>">Gestionar</a>
            </div>
            <?php if (!$pendingContracts): ?>
                <div class="empty-state compact"><p>No hay solicitudes de contrato pendientes.</p></div>
            <?php else: ?>
                <div class="simple-list">
                    <?php foreach ($pendingContracts as $contract): ?>
                        <article class="simple-item">
                            <div>
                                <strong><?= e($contract['nombre'] . ' ' . $contract['apellidos']) ?></strong>
                                <small><?= e($contract['zona']) ?> · #<?= e($contract['numero_vivienda']) ?></small>
                                <small><?= e(contract_type_label((string) $contract['tipo'])) ?> · <?= e(format_money($contract['tarifa_mensual'])) ?>/mes</small>
                            </div>
                            <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/contratos.php?estado=PENDIENTE')) ?>">Revisar</a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="dashboard-grid">
        <section class="card">
            <div class="card-head">
                <div><p class="eyebrow">Cementerio</p><h2>Servicios funerarios abiertos</h2></div>
                <a class="text-link" href="<?= e(url('/operario/servicios.php')) ?>">Gestionar</a>
            </div>
            <?php if (!$openServices): ?>
                <div class="empty-state compact"><p>No hay servicios abiertos.</p></div>
            <?php else: ?>
                <div class="simple-list">
                    <?php foreach ($openServices as $service): ?>
                        <article class="simple-item">
                            <div>
                                <strong><?= e($service['fallecido_nombre']) ?></strong>
                                <small><?= e(service_type_label((string) $service['tipo'])) ?> · <?= e(format_date($service['fecha_servicio'])) ?></small>
                                <small>Solicita: <?= e($service['nombre'] . ' ' . $service['apellidos']) ?> · <?= e(format_money($service['presupuesto'])) ?></small>
                            </div>
                            <?= status_badge((string) $service['estado']) ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <div><p class="eyebrow">Hoy</p><h2>Rutas del día</h2></div>
                <a class="text-link" href="<?= e(url('/admin/rutas.php')) ?>">Asignar</a>
            </div>
            <?php if (!$routes): ?>
                <div class="empty-state compact">
                    <p>No hay rutas asignadas para hoy.</p>
                    <a class="btn btn-secondary btn-sm" href="<?= e(url('/admin/rutas.php')) ?>">Crear asignación</a>
                </div>
            <?php else: ?>
                <div class="simple-list">
                    <?php foreach ($routes as $route): ?>
                        <article class="simple-item">
                            <div>
                                <strong><?= e($route['zona']) ?></strong>
                                <small><?= e($route['cochero']) ?></small>
                                <small><?= (int) $route['marcadas'] ?> de <?= (int) $route['contratos'] ?> viviendas marcadas</small>
                            </div>
                            <?= status_badge((string) $route['estado']) ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="section-heading section-heading-left section-gap">
        <p class="eyebrow">Configuración</p>
        <h2>Territorio y catálogos</h2>
    </section>

    <section class="card">
        <div class="hero-actions">
            <a class="btn btn-secondary" href="<?= e(url('/admin/zonas.php')) ?>">Zonas y calles</a>
            <a class="btn btn-secondary" href="<?= e(url('/admin/servicios.php')) ?>">Catálogo de servicios</a>
            <a class="btn btn-ghost" href="<?= e(url('/admin/usuarios.php')) ?>">Usuarios y roles</a>
        </div>
        <p class="hint">
            Actualice las calles y repartos oficiales de Pilón, los precios y los servicios disponibles.
            Los cambios se reflejan de inmediato en las solicitudes y en la hoja de ruta.
        </p>
    </section>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
