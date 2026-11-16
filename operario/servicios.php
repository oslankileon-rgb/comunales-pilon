<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['OPERARIO_FUNERARIO', 'ADMIN']);
$isAdmin = $user['rol'] === 'ADMIN';
$pageTitle = 'Órdenes funerarias';
$errors = [];

if (is_post()) {
    require_csrf();
    $serviceId = filter_var($_POST['servicio_id'] ?? null, FILTER_VALIDATE_INT);
    $newStatus = post_text('nuevo_estado', 20);

    if (!$serviceId || !in_array($newStatus, ['EN_PROCESO', 'FINALIZADO'], true)) {
        flash('error', 'La actualización no es válida.');
        redirect('/operario/servicios.php');
    }

    $statement = db()->prepare(
        'SELECT id, estado, operario_id FROM servicios_funerarios WHERE id = :id LIMIT 1'
    );
    $statement->execute([':id' => $serviceId]);
    $service = $statement->fetch();

    if (!$service || in_array($service['estado'], ['CANCELADO', 'FINALIZADO'], true)) {
        flash('error', 'La solicitud no existe o ya no puede modificarse.');
        redirect('/operario/servicios.php');
    }

    if (!$isAdmin && $service['operario_id'] !== null && (int) $service['operario_id'] !== (int) $user['id']) {
        flash('error', 'Esta orden está asignada a otro operario.');
        redirect('/operario/servicios.php');
    }

    if ($newStatus === 'EN_PROCESO' && !in_array($service['estado'], ['SOLICITADO', 'PAGADO'], true)) {
        flash('warning', 'La orden ya se encuentra en proceso.');
        redirect('/operario/servicios.php');
    }

    if ($newStatus === 'FINALIZADO' && $service['estado'] !== 'EN_PROCESO') {
        flash('warning', 'Primero debe iniciar la orden antes de finalizarla.');
        redirect('/operario/servicios.php');
    }

    $operatorId = !$isAdmin ? (int) $user['id'] : ($service['operario_id'] !== null ? (int) $service['operario_id'] : null);

    db()->prepare(
        'UPDATE servicios_funerarios
         SET estado = :estado, operario_id = :operario
         WHERE id = :id AND estado = :estado_actual'
    )->execute([
        ':estado' => $newStatus,
        ':operario' => $operatorId,
        ':id' => $serviceId,
        ':estado_actual' => $service['estado'],
    ]);

    flash('success', $newStatus === 'EN_PROCESO'
        ? 'Orden iniciada. Ya aparece como en proceso.'
        : 'Orden finalizada correctamente.');
    redirect('/operario/servicios.php');
}

$openSql = 'SELECT s.*, u.nombre, u.apellidos, u.telefono, u.calle_reparto, u.numero_vivienda,
                   o.nombre AS operario_nombre, o.apellidos AS operario_apellidos,
                   (SELECT GROUP_CONCAT(CONCAT(i.nombre_snapshot, " (", FORMAT(i.precio_snapshot, 2), " CUP)")
                            ORDER BY i.id SEPARATOR "||")
                    FROM servicios_funerarios_items i WHERE i.servicio_id = s.id) AS items
            FROM servicios_funerarios s
            INNER JOIN usuarios u ON u.id = s.usuario_id
            LEFT JOIN usuarios o ON o.id = s.operario_id
            WHERE s.estado IN ("SOLICITADO", "PAGADO", "EN_PROCESO")';
$params = [];
if (!$isAdmin) {
    $openSql .= ' AND (s.operario_id IS NULL OR s.operario_id = :operario)';
    $params[':operario'] = (int) $user['id'];
}
$openSql .= ' ORDER BY FIELD(s.estado, "PAGADO", "SOLICITADO", "EN_PROCESO"), s.fecha_servicio ASC, s.created_at ASC';
$openStatement = db()->prepare($openSql);
$openStatement->execute($params);
$openServices = $openStatement->fetchAll();

$closedSql = 'SELECT s.*, u.nombre, u.apellidos,
                     (SELECT GROUP_CONCAT(i.nombre_snapshot ORDER BY i.id SEPARATOR "||")
                      FROM servicios_funerarios_items i WHERE i.servicio_id = s.id) AS items
              FROM servicios_funerarios s
              INNER JOIN usuarios u ON u.id = s.usuario_id
              WHERE s.estado = "FINALIZADO"';
$closedParams = [];
if (!$isAdmin) {
    $closedSql .= ' AND s.operario_id = :operario';
    $closedParams[':operario'] = (int) $user['id'];
}
$closedSql .= ' ORDER BY s.updated_at DESC LIMIT 10';
$closedStatement = db()->prepare($closedSql);
$closedStatement->execute($closedParams);
$closedServices = $closedStatement->fetchAll();

$counts = ['solicitado' => 0, 'pagado' => 0, 'proceso' => 0];
foreach ($openServices as $service) {
    if ($service['estado'] === 'SOLICITADO') {
        $counts['solicitado']++;
    } elseif ($service['estado'] === 'PAGADO') {
        $counts['pagado']++;
    } else {
        $counts['proceso']++;
    }
}

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Cementerio municipal</p>
        <h1>Órdenes de servicio</h1>
        <p class="lead">Atienda las solicitudes funerarias y de mantenimiento de bóvedas, y actualice su estado en tiempo real.</p>
    </div>
    <?php if ($isAdmin): ?>
        <a class="btn btn-ghost" href="<?= e(url('/admin/dashboard.php')) ?>">Volver al panel</a>
    <?php endif; ?>
</div>

<div class="container">
    <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <section class="stat-grid stat-grid-compact" aria-label="Resumen de órdenes">
        <article class="stat-card"><span class="stat-value"><?= e((string) $counts['solicitado']) ?></span><span class="stat-label">Solicitadas</span></article>
        <article class="stat-card"><span class="stat-value"><?= e((string) $counts['pagado']) ?></span><span class="stat-label">Pagadas por iniciar</span></article>
        <article class="stat-card"><span class="stat-value"><?= e((string) $counts['proceso']) ?></span><span class="stat-label">En proceso</span></article>
        <article class="stat-card"><span class="stat-value"><?= e((string) count($closedServices)) ?></span><span class="stat-label">Finalizadas recientes</span></article>
    </section>

    <div class="section-heading section-heading-left">
        <p class="eyebrow">Trabajo abierto</p>
        <h2>Órdenes pendientes</h2>
    </div>

    <?php if (!$openServices): ?>
        <div class="card empty-state">
            <h3>No hay órdenes pendientes</h3>
            <p>Las nuevas solicitudes aparecerán automáticamente en esta bandeja.</p>
        </div>
    <?php else: ?>
        <div class="work-order-list">
            <?php foreach ($openServices as $service): ?>
                <article class="work-order <?= $service['estado'] === 'EN_PROCESO' ? 'is-in-progress' : '' ?>">
                    <div class="work-order-head">
                        <div>
                            <div class="payment-title">
                                <?= status_badge((string) $service['estado']) ?>
                                <span class="badge badge-tipo"><?= e(service_type_label((string) $service['tipo'])) ?></span>
                                <span class="request-id">Orden #<?= (int) $service['id'] ?></span>
                            </div>
                            <h3><?= e($service['fallecido_nombre']) ?></h3>
                            <p class="hint">CI <?= e($service['fallecido_ci']) ?> · Servicio: <?= e(format_date($service['fecha_servicio'])) ?></p>
                        </div>
                        <strong class="work-order-budget"><?= e(format_money($service['presupuesto'])) ?></strong>
                    </div>

                    <div class="work-order-body">
                        <div>
                            <h4>Ubicación</h4>
                            <p><?= e($service['cementerio']) ?><br><?= e($service['ubicacion_boveda']) ?></p>
                        </div>
                        <div>
                            <h4>Cliente</h4>
                            <p><?= e($service['nombre'] . ' ' . $service['apellidos']) ?><br>
                                <a href="tel:<?= e(phone_tel((string) $service['telefono'])) ?>"><?= e($service['telefono']) ?></a><br>
                                <small><?= e($service['calle_reparto']) ?> #<?= e($service['numero_vivienda']) ?></small>
                            </p>
                        </div>
                        <div class="work-order-items">
                            <h4>Servicios contratados</h4>
                            <p><?= e(str_replace('||', ' · ', (string) ($service['items'] ?? 'Sin detalle'))) ?></p>
                        </div>
                    </div>

                    <?php if ($service['notas']): ?>
                        <p class="request-notes"><strong>Notas:</strong> <?= e($service['notas']) ?></p>
                    <?php endif; ?>
                    <?php if ($service['operario_nombre']): ?>
                        <p class="hint">Asignada a <?= e($service['operario_nombre'] . ' ' . $service['operario_apellidos']) ?></p>
                    <?php endif; ?>

                    <div class="work-order-actions">
                        <?php if (in_array($service['estado'], ['SOLICITADO', 'PAGADO'], true)): ?>
                            <form action="<?= e(url('/operario/servicios.php')) ?>" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="servicio_id" value="<?= (int) $service['id'] ?>">
                                <input type="hidden" name="nuevo_estado" value="EN_PROCESO">
                                <button class="btn btn-primary" type="submit"><?= $isAdmin ? 'Marcar en proceso' : 'Tomar e iniciar' ?></button>
                            </form>
                        <?php else: ?>
                            <form action="<?= e(url('/operario/servicios.php')) ?>" method="post"
                                  data-confirm="¿Confirma que el servicio fue finalizado?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="servicio_id" value="<?= (int) $service['id'] ?>">
                                <input type="hidden" name="nuevo_estado" value="FINALIZADO">
                                <button class="btn btn-primary" type="submit">Marcar finalizado</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="section-heading section-heading-left section-gap">
        <p class="eyebrow">Historial reciente</p>
        <h2>Órdenes finalizadas</h2>
    </div>
    <?php if (!$closedServices): ?>
        <div class="card empty-state compact"><p>Aún no hay órdenes finalizadas.</p></div>
    <?php else: ?>
        <div class="table-wrap card">
            <table class="data-table">
                <thead><tr><th>Fallecido</th><th>Servicio</th><th>Fecha</th><th>Presupuesto</th><th>Cliente</th><th>Estado</th></tr></thead>
                <tbody>
                    <?php foreach ($closedServices as $service): ?>
                        <tr>
                            <td><strong><?= e($service['fallecido_nombre']) ?></strong></td>
                            <td><?= e(service_type_label((string) $service['tipo'])) ?></td>
                            <td><?= e(format_date($service['fecha_servicio'])) ?></td>
                            <td><?= e(format_money($service['presupuesto'])) ?></td>
                            <td><?= e($service['nombre'] . ' ' . $service['apellidos']) ?></td>
                            <td><?= status_badge((string) $service['estado']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
