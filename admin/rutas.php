<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['ADMIN']);
$pageTitle = 'Asignación de rutas';
$today = hoy();

$selectedDate = clean_text($_GET['fecha'] ?? $today, 10);
$dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate);
if (!$dateObject || $dateObject->format('Y-m-d') !== $selectedDate) {
    $selectedDate = $today;
    $dateObject = new DateTimeImmutable('today');
}

if (is_post()) {
    require_csrf();
    $action = post_text('action', 20);
    $redirectDate = post_text('fecha_redirect', 10);
    $redirectDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $redirectDate);
    if (!$redirectDateObject || $redirectDateObject->format('Y-m-d') !== $redirectDate) {
        $redirectDate = $today;
    }
    $redirectUrl = '/admin/rutas.php?fecha=' . urlencode($redirectDate);

    if ($action === 'crear') {
        $zoneId = filter_var($_POST['zona_calle_id'] ?? null, FILTER_VALIDATE_INT);
        $driverId = filter_var($_POST['cochero_id'] ?? null, FILTER_VALIDATE_INT);
        $date = post_text('fecha', 10);
        $notes = post_text('notas', 255);

        $routeDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$routeDate || $routeDate->format('Y-m-d') !== $date) {
            flash('error', 'Seleccione una fecha válida.');
            redirect($redirectUrl);
        }
        if ($routeDate < new DateTimeImmutable('today')) {
            flash('error', 'No se pueden crear rutas para fechas pasadas.');
            redirect('/admin/rutas.php?fecha=' . urlencode($date));
        }
        if (!$zoneId || !$driverId) {
            flash('error', 'Seleccione la zona y el cochero.');
            redirect('/admin/rutas.php?fecha=' . urlencode($date));
        }

        $zoneStatement = db()->prepare('SELECT id FROM zonas_calles WHERE id = :id AND activo = 1 LIMIT 1');
        $zoneStatement->execute([':id' => $zoneId]);
        if (!$zoneStatement->fetch()) {
            flash('error', 'La zona seleccionada no está activa.');
            redirect('/admin/rutas.php?fecha=' . urlencode($date));
        }

        $driverStatement = db()->prepare(
            'SELECT id FROM usuarios WHERE id = :id AND rol = "COCHERO" AND activo = 1 LIMIT 1'
        );
        $driverStatement->execute([':id' => $driverId]);
        if (!$driverStatement->fetch()) {
            flash('error', 'El cochero seleccionado no está activo.');
            redirect('/admin/rutas.php?fecha=' . urlencode($date));
        }

        try {
            db()->prepare(
                'INSERT INTO asignacion_rutas (zona_calle_id, cochero_id, fecha, estado, notas)
                 VALUES (:zona, :cochero, :fecha, "PROGRAMADA", :notas)'
            )->execute([
                ':zona' => $zoneId,
                ':cochero' => $driverId,
                ':fecha' => $date,
                ':notas' => $notes !== '' ? $notes : null,
            ]);
            flash('success', 'Ruta asignada para el ' . format_date($date) . '.');
            redirect('/admin/rutas.php?fecha=' . urlencode($date));
        } catch (PDOException $exception) {
            error_log('Route assignment error: ' . $exception->getMessage());
            flash('error', $exception->getCode() === '23000'
                ? 'Ese cochero ya tiene asignada la misma zona en esa fecha.'
                : 'No fue posible asignar la ruta.');
            redirect('/admin/rutas.php?fecha=' . urlencode($date));
        }
    }

    if ($action === 'eliminar') {
        $assignmentId = filter_var($_POST['asignacion_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$assignmentId) {
            flash('error', 'Asignación no válida.');
            redirect($redirectUrl);
        }

        $countStatement = db()->prepare('SELECT COUNT(*) FROM recogidas_diarias WHERE asignacion_id = :id');
        $countStatement->execute([':id' => $assignmentId]);
        if ((int) $countStatement->fetchColumn() > 0) {
            flash('error', 'No se puede eliminar una ruta que ya tiene marcaciones. Puede dejarla completada.');
            redirect($redirectUrl);
        }

        db()->prepare('DELETE FROM asignacion_rutas WHERE id = :id')->execute([':id' => $assignmentId]);
        flash('success', 'Asignación eliminada.');
        redirect($redirectUrl);
    }

    abort_request(403, 'Acción no permitida.');
}

$zones = db()->query(
    'SELECT id, nombre, sector FROM zonas_calles WHERE activo = 1 ORDER BY sector, orden_ruta, nombre'
)->fetchAll();
$drivers = db()->query(
    'SELECT id, nombre, apellidos FROM usuarios
     WHERE rol = "COCHERO" AND activo = 1
     ORDER BY nombre, apellidos'
)->fetchAll();

$routesStatement = db()->prepare(
    'SELECT a.id, a.estado, a.notas, z.nombre AS zona, z.sector,
            u.nombre, u.apellidos, u.telefono,
            (SELECT COUNT(*) FROM contratos_desechos c
             WHERE c.zona_calle_id = a.zona_calle_id AND c.estado = "ACTIVO") AS contratos,
            (SELECT COUNT(*) FROM recogidas_diarias r
             WHERE r.asignacion_id = a.id AND r.fecha = a.fecha) AS marcadas
     FROM asignacion_rutas a
     INNER JOIN zonas_calles z ON z.id = a.zona_calle_id
     INNER JOIN usuarios u ON u.id = a.cochero_id
     WHERE a.fecha = :fecha
     ORDER BY z.orden_ruta, u.nombre'
);
$routesStatement->execute([':fecha' => $selectedDate]);
$routes = $routesStatement->fetchAll();

$previousDate = $dateObject->modify('-1 day')->format('Y-m-d');
$nextDate = $dateObject->modify('+1 day')->format('Y-m-d');

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Planificación</p>
        <h1>Asignación de rutas</h1>
        <p class="lead">Organice qué cochero cubre cada calle o sector en una fecha determinada.</p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-ghost" href="<?= e(url('/admin/zonas.php')) ?>">Gestionar zonas</a>
        <a class="btn btn-ghost" href="<?= e(url('/admin/dashboard.php')) ?>">Volver al panel</a>
    </div>
</div>

<div class="container">
    <div class="date-navigator">
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/admin/rutas.php?fecha=' . $previousDate)) ?>" aria-label="Día anterior">&larr; Anterior</a>
        <div>
            <strong><?= e(format_date($selectedDate)) ?></strong>
            <small><?= $selectedDate === $today ? 'Hoy' : 'Fecha seleccionada' ?></small>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('/admin/rutas.php?fecha=' . $nextDate)) ?>" aria-label="Día siguiente">Siguiente &rarr;</a>
        <?php if ($selectedDate !== $today): ?>
            <a class="text-link" href="<?= e(url('/admin/rutas.php')) ?>">Ir a hoy</a>
        <?php endif; ?>
    </div>

    <section class="card">
        <div class="card-head">
            <div><p class="eyebrow">Nueva asignación</p><h2>Programar ruta</h2></div>
        </div>
        <form action="<?= e(url('/admin/rutas.php')) ?>" method="post" class="form-grid form-stack-mobile" data-disable-on-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="crear">
            <input type="hidden" name="fecha_redirect" value="<?= e($selectedDate) ?>">
            <div class="field">
                <label for="fecha">Fecha</label>
                <input id="fecha" name="fecha" type="date" min="<?= e($today) ?>" value="<?= e($selectedDate) ?>" required>
            </div>
            <div class="field">
                <label for="zona_calle_id">Zona / calle</label>
                <select id="zona_calle_id" name="zona_calle_id" required>
                    <option value="">Seleccione</option>
                    <?php foreach ($zones as $zone): ?>
                        <option value="<?= (int) $zone['id'] ?>"><?= e($zone['nombre']) ?> · <?= e($zone['sector']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="cochero_id">Cochero</label>
                <select id="cochero_id" name="cochero_id" required>
                    <option value="">Seleccione</option>
                    <?php foreach ($drivers as $driver): ?>
                        <option value="<?= (int) $driver['id'] ?>"><?= e($driver['nombre'] . ' ' . $driver['apellidos']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="notas">Nota</label>
                <input id="notas" name="notas" type="text" maxlength="255" placeholder="Ej.: ruta de la mañana">
            </div>
            <div class="field field-submit">
                <button class="btn btn-primary" type="submit">Asignar ruta</button>
            </div>
        </form>
        <?php if (!$drivers): ?>
            <p class="hint">No hay cocheros activos. <a href="<?= e(url('/admin/usuarios.php')) ?>">Cree una cuenta de cochero</a>.</p>
        <?php endif; ?>
        <?php if (!$zones): ?>
            <p class="hint">No hay zonas activas. <a href="<?= e(url('/admin/zonas.php')) ?>">Cree o active una zona</a>.</p>
        <?php endif; ?>
    </section>

    <div class="section-heading section-heading-left section-gap">
        <p class="eyebrow">Programación</p>
        <h2>Rutas del <?= e(format_date($selectedDate)) ?></h2>
    </div>

    <?php if (!$routes): ?>
        <div class="card empty-state"><p>No hay rutas programadas para esta fecha.</p></div>
    <?php else: ?>
        <div class="route-admin-grid">
            <?php foreach ($routes as $route): ?>
                <article class="card route-admin-card">
                    <div class="card-head">
                        <div>
                            <p class="eyebrow"><?= e($route['sector']) ?></p>
                            <h3><?= e($route['zona']) ?></h3>
                        </div>
                        <?= status_badge((string) $route['estado']) ?>
                    </div>
                    <p class="route-driver"><?= e($route['nombre'] . ' ' . $route['apellidos']) ?> · <a href="tel:<?= e(phone_tel((string) $route['telefono'])) ?>"><?= e($route['telefono']) ?></a></p>
                    <div class="progress-line" aria-hidden="true">
                        <?php $progress = (int) $route['contratos'] > 0 ? min(100, round(((int) $route['marcadas'] / (int) $route['contratos']) * 100)) : 0; ?>
                        <span style="width: <?= (int) $progress ?>%"></span>
                    </div>
                    <p class="hint"><?= (int) $route['marcadas'] ?> de <?= (int) $route['contratos'] ?> viviendas marcadas (<?= (int) $progress ?>%).</p>
                    <?php if ($route['notas']): ?><p class="hint"><?= e($route['notas']) ?></p><?php endif; ?>
                    <?php if ((int) $route['marcadas'] === 0): ?>
                        <form action="<?= e(url('/admin/rutas.php')) ?>" method="post" data-confirm="¿Eliminar esta asignación?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="eliminar">
                            <input type="hidden" name="asignacion_id" value="<?= (int) $route['id'] ?>">
                            <input type="hidden" name="fecha_redirect" value="<?= e($selectedDate) ?>">
                            <button class="btn btn-danger btn-sm" type="submit">Eliminar</button>
                        </form>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
