<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

/**
 * Gestión de zonas y calles.
 *
 * Permite crear, editar, activar/desactivar y eliminar zonas de recogida.
 * Una zona con contratos o rutas asignadas no se puede eliminar; en ese caso
 * debe desactivarse para que deje de aparecer en nuevas solicitudes y rutas.
 */

$user = require_roles(['ADMIN']);
$pageTitle = 'Zonas y calles';
$errors = [];

$form = [
    'id' => 0,
    'nombre' => '',
    'sector' => '',
    'referencia' => '',
    'orden_ruta' => '0',
];

$editId = filter_var($_GET['editar'] ?? null, FILTER_VALIDATE_INT);
if ($editId !== false && $editId !== null && $editId > 0) {
    $statement = db()->prepare('SELECT * FROM zonas_calles WHERE id = :id LIMIT 1');
    $statement->execute([':id' => (int) $editId]);
    $zone = $statement->fetch();

    if (!$zone) {
        flash('error', 'La zona indicada no existe.');
        redirect('/admin/zonas.php');
    }

    $form = [
        'id' => (int) $zone['id'],
        'nombre' => (string) $zone['nombre'],
        'sector' => (string) $zone['sector'],
        'referencia' => (string) ($zone['referencia'] ?? ''),
        'orden_ruta' => (string) $zone['orden_ruta'],
    ];
}

if (is_post()) {
    require_csrf();
    $action = post_text('action', 20);

    if ($action === 'crear' || $action === 'editar') {
        $zoneId = (int) filter_var($_POST['zona_id'] ?? 0, FILTER_VALIDATE_INT);
        $form = [
            'id' => $action === 'editar' ? $zoneId : 0,
            'nombre' => post_text('nombre', 150),
            'sector' => post_text('sector', 100),
            'referencia' => post_text('referencia', 255),
            'orden_ruta' => post_text('orden_ruta', 6),
        ];

        if ($form['nombre'] === '') {
            $errors[] = 'El nombre de la calle o zona es obligatorio.';
        }
        if ($form['sector'] === '') {
            $errors[] = 'El sector o reparto es obligatorio.';
        }

        $order = filter_var($form['orden_ruta'], FILTER_VALIDATE_INT);
        if ($order === false || $order < 0 || $order > 9999) {
            $errors[] = 'El orden de ruta debe ser un número entre 0 y 9999.';
        }

        if (!preg_match('/^[\p{L}\p{N} .,#\/-]{2,150}$/u', $form['nombre'])) {
            $errors[] = 'El nombre contiene caracteres no permitidos.';
        }

        if (!$errors) {
            $duplicate = db()->prepare(
                'SELECT id FROM zonas_calles
                 WHERE nombre = :nombre AND sector = :sector AND id <> :id
                 LIMIT 1'
            );
            $duplicate->execute([
                ':nombre' => $form['nombre'],
                ':sector' => $form['sector'],
                ':id' => (int) $form['id'],
            ]);

            if ($duplicate->fetch()) {
                $errors[] = 'Ya existe una zona con ese nombre en el mismo sector.';
            }
        }

        if (!$errors) {
            if ($form['id'] > 0) {
                $statement = db()->prepare(
                    'UPDATE zonas_calles
                     SET nombre = :nombre, sector = :sector, referencia = :referencia, orden_ruta = :orden
                     WHERE id = :id'
                );
                $statement->execute([
                    ':nombre' => $form['nombre'],
                    ':sector' => $form['sector'],
                    ':referencia' => $form['referencia'] !== '' ? $form['referencia'] : null,
                    ':orden' => (int) $order,
                    ':id' => (int) $form['id'],
                ]);
                flash('success', 'Zona actualizada correctamente.');
            } else {
                $statement = db()->prepare(
                    'INSERT INTO zonas_calles (nombre, sector, referencia, orden_ruta, activo)
                     VALUES (:nombre, :sector, :referencia, :orden, 1)'
                );
                $statement->execute([
                    ':nombre' => $form['nombre'],
                    ':sector' => $form['sector'],
                    ':referencia' => $form['referencia'] !== '' ? $form['referencia'] : null,
                    ':orden' => (int) $order,
                ]);
                flash('success', 'Zona creada correctamente.');
            }

            redirect('/admin/zonas.php');
        }
    } elseif ($action === 'estado') {
        $zoneId = filter_var($_POST['zona_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$zoneId) {
            flash('error', 'Zona no válida.');
            redirect('/admin/zonas.php');
        }

        $statement = db()->prepare('SELECT activo FROM zonas_calles WHERE id = :id LIMIT 1');
        $statement->execute([':id' => (int) $zoneId]);
        $current = $statement->fetchColumn();

        if ($current === false) {
            flash('error', 'La zona indicada no existe.');
            redirect('/admin/zonas.php');
        }

        db()->prepare('UPDATE zonas_calles SET activo = :activo WHERE id = :id')->execute([
            ':activo' => (int) $current === 1 ? 0 : 1,
            ':id' => (int) $zoneId,
        ]);

        flash('success', 'Estado de la zona actualizado.');
        redirect('/admin/zonas.php');
    } elseif ($action === 'eliminar') {
        $zoneId = filter_var($_POST['zona_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$zoneId) {
            flash('error', 'Zona no válida.');
            redirect('/admin/zonas.php');
        }

        $contracts = db()->prepare('SELECT COUNT(*) FROM contratos_desechos WHERE zona_calle_id = :id');
        $contracts->execute([':id' => (int) $zoneId]);
        $routes = db()->prepare('SELECT COUNT(*) FROM asignacion_rutas WHERE zona_calle_id = :id');
        $routes->execute([':id' => (int) $zoneId]);

        if ((int) $contracts->fetchColumn() > 0 || (int) $routes->fetchColumn() > 0) {
            flash('error', 'No se puede eliminar una zona con contratos o rutas. Desactívela en su lugar.');
            redirect('/admin/zonas.php');
        }

        db()->prepare('DELETE FROM zonas_calles WHERE id = :id')->execute([':id' => (int) $zoneId]);
        flash('success', 'Zona eliminada.');
        redirect('/admin/zonas.php');
    } else {
        abort_request(403, 'Acción no permitida.');
    }
}

$zones = db()->query(
    'SELECT z.*,
            (SELECT COUNT(*) FROM contratos_desechos c WHERE c.zona_calle_id = z.id) AS contratos,
            (SELECT COUNT(*) FROM asignacion_rutas a WHERE a.zona_calle_id = z.id) AS rutas
     FROM zonas_calles z
     ORDER BY z.activo DESC, z.sector, z.orden_ruta, z.nombre'
)->fetchAll();

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Configuración territorial</p>
        <h1>Zonas y calles</h1>
        <p class="lead">
            Administre las calles, repartos y sectores que se usan en los contratos de desechos y en la hoja de ruta.
            Sustituya las zonas de demostración por las oficiales de Pilón.
        </p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-ghost" href="<?= e(url('/admin/rutas.php')) ?>">Asignación de rutas</a>
        <a class="btn btn-ghost" href="<?= e(url('/admin/dashboard.php')) ?>">Volver al panel</a>
    </div>
</div>

<div class="container">
    <?php if ($errors): ?>
        <div class="alert alert-error" role="alert">
            <div>
                <strong>No se pudo guardar la zona:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <section class="card">
        <div class="card-head">
            <div>
                <p class="eyebrow"><?= $form['id'] > 0 ? 'Edición' : 'Nueva zona' ?></p>
                <h2><?= $form['id'] > 0 ? 'Editar calle o zona' : 'Agregar calle o zona' ?></h2>
            </div>
            <?php if ($form['id'] > 0): ?>
                <a class="text-link" href="<?= e(url('/admin/zonas.php')) ?>">Cancelar edición</a>
            <?php endif; ?>
        </div>

        <form action="<?= e(url('/admin/zonas.php')) ?>" method="post" class="form-grid form-stack-mobile" data-disable-on-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $form['id'] > 0 ? 'editar' : 'crear' ?>">
            <input type="hidden" name="zona_id" value="<?= (int) $form['id'] ?>">

            <div class="field">
                <label for="nombre">Calle o zona <span class="required">*</span></label>
                <input id="nombre" name="nombre" type="text" maxlength="150" required
                       value="<?= e($form['nombre']) ?>" placeholder="Ej.: Calle José Martí">
            </div>
            <div class="field">
                <label for="sector">Sector o reparto <span class="required">*</span></label>
                <input id="sector" name="sector" type="text" maxlength="100" required
                       value="<?= e($form['sector']) ?>" placeholder="Ej.: Centro histórico">
            </div>
            <div class="field">
                <label for="orden_ruta">Orden en la hoja de ruta</label>
                <input id="orden_ruta" name="orden_ruta" type="number" min="0" max="9999" step="1"
                       value="<?= e($form['orden_ruta']) ?>">
                <p class="hint">Número menor aparece primero en la ruta.</p>
            </div>
            <div class="field">
                <label for="referencia">Referencia</label>
                <input id="referencia" name="referencia" type="text" maxlength="255"
                       value="<?= e($form['referencia']) ?>" placeholder="Ej.: entre Martí y Figueredo">
            </div>
            <div class="field field-submit">
                <button class="btn btn-primary" type="submit">
                    <?= $form['id'] > 0 ? 'Guardar cambios' : 'Agregar zona' ?>
                </button>
            </div>
        </form>
    </section>

    <div class="section-heading section-heading-left section-gap">
        <p class="eyebrow">Territorio</p>
        <h2><?= count($zones) ?> zona(s) registrada(s)</h2>
    </div>

    <div class="table-wrap card">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Calle / zona</th>
                    <th>Sector</th>
                    <th>Orden</th>
                    <th>Contratos</th>
                    <th>Rutas</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$zones): ?>
                    <tr><td colspan="7" class="empty-cell">No hay zonas registradas. Agregue la primera arriba.</td></tr>
                <?php endif; ?>
                <?php foreach ($zones as $zone): ?>
                    <tr>
                        <td>
                            <strong><?= e($zone['nombre']) ?></strong>
                            <?php if ($zone['referencia']): ?><br><small><?= e($zone['referencia']) ?></small><?php endif; ?>
                        </td>
                        <td><?= e($zone['sector']) ?></td>
                        <td><?= (int) $zone['orden_ruta'] ?></td>
                        <td><?= (int) $zone['contratos'] ?></td>
                        <td><?= (int) $zone['rutas'] ?></td>
                        <td><?= status_badge((int) $zone['activo'] === 1 ? 'ACTIVO' : 'SUSPENDIDO') ?></td>
                        <td>
                            <div class="table-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('/admin/zonas.php?editar=' . (int) $zone['id'])) ?>">Editar</a>

                                <form action="<?= e(url('/admin/zonas.php')) ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="estado">
                                    <input type="hidden" name="zona_id" value="<?= (int) $zone['id'] ?>">
                                    <button class="btn btn-secondary btn-sm" type="submit">
                                        <?= (int) $zone['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                    </button>
                                </form>

                                <?php if ((int) $zone['contratos'] === 0 && (int) $zone['rutas'] === 0): ?>
                                    <form action="<?= e(url('/admin/zonas.php')) ?>" method="post" data-confirm="¿Eliminar esta zona?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="eliminar">
                                        <input type="hidden" name="zona_id" value="<?= (int) $zone['id'] ?>">
                                        <button class="btn btn-danger btn-sm" type="submit">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="hint section-gap">
        Las zonas desactivadas no aparecen en nuevas solicitudes de contrato ni en la programación de rutas,
        pero los contratos y marcas históricas se conservan.
    </p>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
