<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['ADMIN']);
$pageTitle = 'Contratos de desechos';
$today = hoy();
$allowedStatuses = ['PENDIENTE', 'ACTIVO', 'SUSPENDIDO', 'CANCELADO'];
$filter = clean_text($_GET['estado'] ?? '', 20);
if ($filter !== '' && !in_array($filter, $allowedStatuses, true)) {
    $filter = '';
}

if (is_post()) {
    require_csrf();
    $action = post_text('action', 20);
    $contractId = filter_var($_POST['contrato_id'] ?? null, FILTER_VALIDATE_INT);
    $returnFilter = post_text('estado_filtro', 20);
    if (!in_array($returnFilter, $allowedStatuses, true)) {
        $returnFilter = '';
    }
    $returnUrl = '/admin/contratos.php' . ($returnFilter !== '' ? '?estado=' . urlencode($returnFilter) : '');

    if ($action === 'guardar_tarifas') {
        $tariffTypes = ['RESIDENCIAL', 'COMERCIAL', 'ESTATAL'];
        $updatedTariffs = [];
        foreach ($tariffTypes as $type) {
            $amount = filter_var($_POST['tarifa_' . $type] ?? null, FILTER_VALIDATE_FLOAT);
            if ($amount === false || $amount < 0 || $amount > 999999.99) {
                flash('error', 'Todas las tarifas deben ser números entre 0.00 y 999999.99 CUP.');
                redirect($returnUrl);
            }
            $updatedTariffs[$type] = number_format((float) $amount, 2, '.', '');
        }

        $saveTariff = db()->prepare('UPDATE tarifas_desechos SET tarifa_mensual = :tarifa WHERE tipo = :tipo');
        foreach ($updatedTariffs as $type => $amount) {
            $saveTariff->execute([':tarifa' => $amount, ':tipo' => $type]);
        }
        flash('success', 'Tarifas predeterminadas actualizadas. Los contratos existentes mantienen su precio hasta que se editen.');
        redirect($returnUrl);
    }

    if ($action === 'actualizar_tarifa') {
        $amount = filter_var($_POST['tarifa_mensual'] ?? null, FILTER_VALIDATE_FLOAT);
        if (!$contractId || $amount === false || $amount < 0 || $amount > 999999.99) {
            flash('error', 'Indique un contrato y una tarifa válida entre 0.00 y 999999.99 CUP.');
            redirect($returnUrl);
        }
        db()->prepare('UPDATE contratos_desechos SET tarifa_mensual = :tarifa WHERE id = :id')->execute([
            ':tarifa' => number_format((float) $amount, 2, '.', ''),
            ':id' => (int) $contractId,
        ]);
        flash('success', 'Tarifa del contrato actualizada.');
        redirect($returnUrl);
    }

    if (!$contractId) {
        flash('error', 'Contrato no válido.');
        redirect($returnUrl);
    }

    $statement = db()->prepare('SELECT id, estado FROM contratos_desechos WHERE id = :id LIMIT 1');
    $statement->execute([':id' => $contractId]);
    $contract = $statement->fetch();
    if (!$contract) {
        flash('error', 'El contrato no existe.');
        redirect($returnUrl);
    }

    $update = null;
    switch ($action) {
        case 'aprobar':
            if ($contract['estado'] === 'PENDIENTE') {
                db()->prepare(
                    'UPDATE contratos_desechos
                     SET estado = "ACTIVO", fecha_inicio = :inicio, fecha_fin = NULL
                     WHERE id = :id'
                )->execute([':inicio' => $today, ':id' => $contractId]);
                $update = 'Contrato aprobado y activado.';
            }
            break;
        case 'suspender':
            if ($contract['estado'] === 'ACTIVO') {
                db()->prepare('UPDATE contratos_desechos SET estado = "SUSPENDIDO" WHERE id = :id')
                    ->execute([':id' => $contractId]);
                $update = 'Contrato suspendido temporalmente.';
            }
            break;
        case 'reactivar':
            if ($contract['estado'] === 'SUSPENDIDO') {
                db()->prepare('UPDATE contratos_desechos SET estado = "ACTIVO", fecha_fin = NULL WHERE id = :id')
                    ->execute([':id' => $contractId]);
                $update = 'Contrato reactivado.';
            }
            break;
        case 'cancelar':
            if ($contract['estado'] !== 'CANCELADO') {
                db()->prepare(
                    'UPDATE contratos_desechos SET estado = "CANCELADO", fecha_fin = :fin WHERE id = :id'
                )->execute([':fin' => $today, ':id' => $contractId]);
                $update = 'Contrato cancelado.';
            }
            break;
        default:
            break;
    }

    flash($update ? 'success' : 'warning', $update ?: 'La acción no corresponde al estado actual del contrato.');
    redirect($returnUrl);
}

$statusCounts = array_fill_keys($allowedStatuses, 0);
foreach (db()->query('SELECT estado, COUNT(*) AS total FROM contratos_desechos GROUP BY estado')->fetchAll() as $row) {
    $statusCounts[$row['estado']] = (int) $row['total'];
}

$sql = 'SELECT c.*, u.nombre, u.apellidos, u.carnet_identidad, u.telefono,
               z.nombre AS zona, z.sector
        FROM contratos_desechos c
        INNER JOIN usuarios u ON u.id = c.usuario_id
        INNER JOIN zonas_calles z ON z.id = c.zona_calle_id';
$params = [];
if ($filter !== '') {
    $sql .= ' WHERE c.estado = :estado';
    $params[':estado'] = $filter;
}
$sql .= ' ORDER BY FIELD(c.estado, "PENDIENTE", "ACTIVO", "SUSPENDIDO", "CANCELADO"), c.created_at DESC LIMIT 200';

$statement = db()->prepare($sql);
$statement->execute($params);
$contracts = $statement->fetchAll();
$tariffs = db()->query('SELECT tipo, tarifa_mensual FROM tarifas_desechos')->fetchAll(PDO::FETCH_KEY_PAIR);

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Desechos sólidos</p>
        <h1>Contratos y solicitudes</h1>
        <p class="lead">Apruebe nuevas solicitudes, suspenda servicios y mantenga actualizado el padrón de recogida.</p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-primary" href="<?= e(url('/admin/rutas.php')) ?>">Asignar rutas</a>
        <a class="btn btn-ghost" href="<?= e(url('/admin/dashboard.php')) ?>">Panel</a>
    </div>
</div>

<div class="container">
    <section class="card section-gap">
        <div class="card-head">
            <div>
                <p class="eyebrow">Tarifario para nuevas solicitudes</p>
                <h2>Tarifas mensuales de desechos</h2>
            </div>
        </div>
        <form action="<?= e(url('/admin/contratos.php')) ?>" method="post" class="form-grid form-stack-mobile">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="guardar_tarifas">
            <?php foreach (['RESIDENCIAL' => 'Residencial', 'COMERCIAL' => 'Comercial', 'ESTATAL' => 'Estatal'] as $type => $label): ?>
                <div class="field">
                    <label for="tarifa_<?= e($type) ?>"><?= e($label) ?> (CUP/mes)</label>
                    <input id="tarifa_<?= e($type) ?>" name="tarifa_<?= e($type) ?>" type="number"
                           min="0" max="999999.99" step="0.01" required value="<?= e($tariffs[$type]) ?>">
                </div>
            <?php endforeach; ?>
            <div class="field field-submit">
                <button class="btn btn-primary" type="submit">Guardar tarifas</button>
            </div>
        </form>
        <p class="hint">Los cambios se aplican a nuevas solicitudes. Para actualizar un contrato vigente, edite su tarifa en la fila correspondiente.</p>
    </section>

    <nav class="filter-tabs" aria-label="Filtrar contratos">
        <a class="filter-tab<?= $filter === '' ? ' is-active' : '' ?>" href="<?= e(url('/admin/contratos.php')) ?>">
            Todos <span><?= array_sum($statusCounts) ?></span>
        </a>
        <?php foreach ($allowedStatuses as $status): ?>
            <a class="filter-tab<?= $filter === $status ? ' is-active' : '' ?>"
               href="<?= e(url('/admin/contratos.php?estado=' . $status)) ?>">
                <?= e(status_label($status)) ?> <span><?= e((string) $statusCounts[$status]) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="table-wrap card">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Cliente / contrato</th>
                    <th>Dirección</th>
                    <th>Tipo y tarifa</th>
                    <th>Vigencia</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$contracts): ?>
                    <tr><td colspan="6" class="empty-cell">No hay contratos con este estado.</td></tr>
                <?php endif; ?>
                <?php foreach ($contracts as $contract): ?>
                    <tr>
                        <td>
                            <strong><?= e($contract['nombre'] . ' ' . $contract['apellidos']) ?></strong><br>
                            <small>CI <?= e($contract['carnet_identidad']) ?> · <a href="tel:<?= e(phone_tel((string) $contract['telefono'])) ?>"><?= e($contract['telefono']) ?></a></small><br>
                            <small>#<?= (int) $contract['id'] ?> · <?= e(format_datetime($contract['created_at'])) ?></small>
                        </td>
                        <td>
                            <strong><?= e($contract['zona']) ?></strong><br>
                            <small><?= e($contract['calle_reparto']) ?> #<?= e($contract['numero_vivienda']) ?></small><br>
                            <small>e/ <?= e($contract['entrecalles']) ?></small>
                        </td>
                        <td>
                            <?= e(contract_type_label((string) $contract['tipo'])) ?><br>
                            <small><?= e(format_money($contract['tarifa_mensual'])) ?>/mes · <?= (int) $contract['frecuencia_semanal'] ?> días/sem.</small>
                            <form action="<?= e(url('/admin/contratos.php')) ?>" method="post" class="tariff-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="actualizar_tarifa">
                                <input type="hidden" name="contrato_id" value="<?= (int) $contract['id'] ?>">
                                <input type="hidden" name="estado_filtro" value="<?= e($filter) ?>">
                                <label class="sr-only" for="tarifa-contrato-<?= (int) $contract['id'] ?>">Nueva tarifa mensual</label>
                                <input id="tarifa-contrato-<?= (int) $contract['id'] ?>" name="tarifa_mensual" type="number"
                                       min="0" max="999999.99" step="0.01" required
                                       value="<?= e(number_format((float) $contract['tarifa_mensual'], 2, '.', '')) ?>">
                                <button class="btn btn-ghost btn-sm" type="submit">Guardar precio</button>
                            </form>
                        </td>
                        <td>
                            <small>Inicio: <?= e(format_date($contract['fecha_inicio'])) ?></small><br>
                            <small>Fin: <?= e($contract['fecha_fin'] ? format_date($contract['fecha_fin']) : '—') ?></small>
                        </td>
                        <td><?= status_badge((string) $contract['estado']) ?></td>
                        <td>
                            <div class="table-actions">
                                <?php if ($contract['estado'] === 'PENDIENTE'): ?>
                                    <form action="<?= e(url('/admin/contratos.php')) ?>" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="aprobar">
                                        <input type="hidden" name="contrato_id" value="<?= (int) $contract['id'] ?>">
                                        <input type="hidden" name="estado_filtro" value="<?= e($filter) ?>">
                                        <button class="btn btn-primary btn-sm" type="submit">Aprobar</button>
                                    </form>
                                <?php elseif ($contract['estado'] === 'ACTIVO'): ?>
                                    <form action="<?= e(url('/admin/contratos.php')) ?>" method="post"
                                          data-confirm="¿Suspender temporalmente este contrato?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="suspender">
                                        <input type="hidden" name="contrato_id" value="<?= (int) $contract['id'] ?>">
                                        <input type="hidden" name="estado_filtro" value="<?= e($filter) ?>">
                                        <button class="btn btn-secondary btn-sm" type="submit">Suspender</button>
                                    </form>
                                <?php elseif ($contract['estado'] === 'SUSPENDIDO'): ?>
                                    <form action="<?= e(url('/admin/contratos.php')) ?>" method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reactivar">
                                        <input type="hidden" name="contrato_id" value="<?= (int) $contract['id'] ?>">
                                        <input type="hidden" name="estado_filtro" value="<?= e($filter) ?>">
                                        <button class="btn btn-primary btn-sm" type="submit">Reactivar</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($contract['estado'] !== 'CANCELADO'): ?>
                                    <form action="<?= e(url('/admin/contratos.php')) ?>" method="post"
                                          data-confirm="¿Cancelar definitivamente este contrato?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancelar">
                                        <input type="hidden" name="contrato_id" value="<?= (int) $contract['id'] ?>">
                                        <input type="hidden" name="estado_filtro" value="<?= e($filter) ?>">
                                        <button class="btn btn-danger btn-sm" type="submit">Cancelar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="hint">Los contratos cancelados no aparecen en las hojas de ruta ni aceptan nuevos pagos.</p>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
