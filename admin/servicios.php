<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

/**
 * Gestión del catálogo de servicios funerarios y mantenimiento de bóvedas.
 *
 * Los ítems inactivos dejan de mostrarse a los clientes, pero las solicitudes
 * ya creadas conservan el nombre y el precio guardados como instantánea.
 */

$user = require_roles(['ADMIN']);
$pageTitle = 'Catálogo de servicios';
$errors = [];
$paymentConfig = db()->query('SELECT * FROM configuracion_pagos WHERE id = 1')->fetch();

$categories = db()->query(
    'SELECT codigo, nombre FROM catalogo_categorias ORDER BY orden, nombre'
)->fetchAll(PDO::FETCH_KEY_PAIR);

$form = [
    'id' => 0,
    'codigo' => '',
    'nombre' => '',
    'descripcion' => '',
    'categoria' => 'FUNERARIO',
    'precio' => '',
    'unidad' => 'servicio',
    'orden' => '10',
];

$editId = filter_var($_GET['editar'] ?? null, FILTER_VALIDATE_INT);
if ($editId !== false && $editId !== null && $editId > 0) {
    $statement = db()->prepare('SELECT * FROM catalogo_servicios WHERE id = :id LIMIT 1');
    $statement->execute([':id' => (int) $editId]);
    $item = $statement->fetch();

    if (!$item) {
        flash('error', 'El servicio indicado no existe.');
        redirect('/admin/servicios.php');
    }

    $form = [
        'id' => (int) $item['id'],
        'codigo' => (string) $item['codigo'],
        'nombre' => (string) $item['nombre'],
        'descripcion' => (string) ($item['descripcion'] ?? ''),
        'categoria' => (string) $item['categoria'],
        'precio' => number_format((float) $item['precio'], 2, '.', ''),
        'unidad' => (string) $item['unidad'],
        'orden' => (string) $item['orden'],
    ];
}

if (is_post()) {
    require_csrf();
    $action = post_text('action', 20);

    if ($action === 'qr') {
        $beneficiary = post_text('beneficiario', 120);
        $account = post_text('cuenta', 60);
        $upload = $_FILES['qr_transfermovil'] ?? null;
        $newFilename = null;
        $uploadPath = null;

        if (is_array($upload) && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadError = (int) $upload['error'];
            if ($uploadError !== UPLOAD_ERR_OK) {
                $errors[] = 'No fue posible recibir la imagen QR.';
            } elseif ((int) $upload['size'] > 2 * 1024 * 1024) {
                $errors[] = 'La imagen QR no puede superar 2 MB.';
            } elseif (!is_uploaded_file($upload['tmp_name'])) {
                $errors[] = 'El archivo QR no es válido.';
            } else {
                $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
                $mime = $finfo ? $finfo->file($upload['tmp_name']) : null;
                $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!$mime || !isset($allowedMimes[$mime])) {
                    $errors[] = 'El QR debe ser una imagen JPG, PNG o WEBP.';
                } else {
                    $directory = STORAGE_PATH . DIRECTORY_SEPARATOR . 'pagos';
                    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                        $errors[] = 'No fue posible preparar el almacenamiento del QR.';
                    } else {
                        $newFilename = bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
                        $uploadPath = $directory . DIRECTORY_SEPARATOR . $newFilename;
                        if (!move_uploaded_file($upload['tmp_name'], $uploadPath)) {
                            $errors[] = 'No fue posible guardar la imagen QR.';
                            $newFilename = null;
                            $uploadPath = null;
                        }
                    }
                }
            }
        }

        if (!$errors) {
            $removeQr = isset($_POST['quitar_qr']);
            $filename = $newFilename ?: ($removeQr ? null : $paymentConfig['qr_filename']);
            db()->prepare(
                'UPDATE configuracion_pagos
                 SET beneficiario = :beneficiario, cuenta = :cuenta, qr_filename = :qr
                 WHERE id = 1'
            )->execute([
                ':beneficiario' => $beneficiary !== '' ? $beneficiary : null,
                ':cuenta' => $account !== '' ? $account : null,
                ':qr' => $filename,
            ]);

            if (($newFilename || $removeQr) && !empty($paymentConfig['qr_filename'])) {
                $oldPath = STORAGE_PATH . DIRECTORY_SEPARATOR . 'pagos' . DIRECTORY_SEPARATOR . basename($paymentConfig['qr_filename']);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
            flash('success', 'Datos de Transfermóvil actualizados.');
            redirect('/admin/servicios.php');
        }
    } elseif ($action === 'categoria') {
        $categoryCode = strtoupper(post_text('codigo_categoria', 30));
        $categoryName = post_text('nombre_categoria', 80);
        $categoryType = post_text('tipo_categoria', 30);

        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $categoryCode)) {
            $errors[] = 'El código de categoría debe tener entre 2 y 30 caracteres: letras, números, guion o guion bajo.';
        }
        if ($categoryName === '') {
            $errors[] = 'El nombre de la categoría es obligatorio.';
        }
        if (!in_array($categoryType, ['FUNERARIO', 'MANTENIMIENTO_BOVEDA'], true)) {
            $errors[] = 'Seleccione el tipo de trámite válido para la categoría.';
        }

        if (!$errors) {
            $duplicate = db()->prepare('SELECT codigo FROM catalogo_categorias WHERE codigo = :codigo LIMIT 1');
            $duplicate->execute([':codigo' => $categoryCode]);
            if ($duplicate->fetch()) {
                $errors[] = 'Ya existe una categoría con ese código.';
            }
        }

        if (!$errors) {
            db()->prepare(
                'INSERT INTO catalogo_categorias (codigo, nombre, tipo_servicio, orden)
                 VALUES (:codigo, :nombre, :tipo, 100)'
            )->execute([
                ':codigo' => $categoryCode,
                ':nombre' => $categoryName,
                ':tipo' => $categoryType,
            ]);
            flash('success', 'Categoría agregada al catálogo.');
            redirect('/admin/servicios.php');
        }
    } elseif ($action === 'crear' || $action === 'editar') {
        $itemId = (int) filter_var($_POST['servicio_id'] ?? 0, FILTER_VALIDATE_INT);
        $form = [
            'id' => $action === 'editar' ? $itemId : 0,
            'codigo' => strtoupper(post_text('codigo', 30)),
            'nombre' => post_text('nombre', 150),
            'descripcion' => post_text('descripcion', 500),
            'categoria' => strtoupper(post_text('categoria', 30)),
            'precio' => post_text('precio', 12),
            'unidad' => post_text('unidad', 50),
            'orden' => post_text('orden', 6),
        ];

        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,29}$/', $form['codigo'])) {
            $errors[] = 'El código debe tener entre 2 y 30 caracteres: letras, números, punto, guion o guion bajo.';
        }
        if ($form['nombre'] === '') {
            $errors[] = 'El nombre del servicio es obligatorio.';
        }
        if (!array_key_exists($form['categoria'], $categories)) {
            $errors[] = 'Seleccione una categoría válida.';
        }

        $price = filter_var($form['precio'], FILTER_VALIDATE_FLOAT);
        if ($price === false || $price < 0 || $price > 999999.99) {
            $errors[] = 'El precio debe ser un número entre 0.00 y 999999.99.';
        }

        $order = filter_var($form['orden'], FILTER_VALIDATE_INT);
        if ($order === false || $order < 0 || $order > 9999) {
            $errors[] = 'El orden debe ser un número entre 0 y 9999.';
        }

        if ($form['unidad'] === '') {
            $form['unidad'] = 'servicio';
        }

        if (!$errors) {
            $duplicate = db()->prepare(
                'SELECT id FROM catalogo_servicios WHERE codigo = :codigo AND id <> :id LIMIT 1'
            );
            $duplicate->execute([':codigo' => $form['codigo'], ':id' => (int) $form['id']]);

            if ($duplicate->fetch()) {
                $errors[] = 'Ya existe un servicio con ese código.';
            }
        }

        if (!$errors) {
            $params = [
                ':codigo' => $form['codigo'],
                ':nombre' => $form['nombre'],
                ':descripcion' => $form['descripcion'] !== '' ? $form['descripcion'] : null,
                ':categoria' => $form['categoria'],
                ':precio' => number_format((float) $price, 2, '.', ''),
                ':unidad' => $form['unidad'],
                ':orden' => (int) $order,
            ];

            if ($form['id'] > 0) {
                $params[':id'] = (int) $form['id'];
                db()->prepare(
                    'UPDATE catalogo_servicios
                     SET codigo = :codigo, nombre = :nombre, descripcion = :descripcion,
                         categoria = :categoria, precio = :precio, unidad = :unidad, orden = :orden
                     WHERE id = :id'
                )->execute($params);
                flash('success', 'Servicio actualizado correctamente.');
            } else {
                db()->prepare(
                    'INSERT INTO catalogo_servicios
                        (codigo, nombre, descripcion, categoria, precio, unidad, activo, orden)
                     VALUES
                        (:codigo, :nombre, :descripcion, :categoria, :precio, :unidad, 1, :orden)'
                )->execute($params);
                flash('success', 'Servicio agregado al catálogo.');
            }

            redirect('/admin/servicios.php');
        }
    } elseif ($action === 'estado') {
        $itemId = filter_var($_POST['servicio_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$itemId) {
            flash('error', 'Servicio no válido.');
            redirect('/admin/servicios.php');
        }

        $statement = db()->prepare('SELECT activo FROM catalogo_servicios WHERE id = :id LIMIT 1');
        $statement->execute([':id' => (int) $itemId]);
        $current = $statement->fetchColumn();

        if ($current === false) {
            flash('error', 'El servicio indicado no existe.');
            redirect('/admin/servicios.php');
        }

        db()->prepare('UPDATE catalogo_servicios SET activo = :activo WHERE id = :id')->execute([
            ':activo' => (int) $current === 1 ? 0 : 1,
            ':id' => (int) $itemId,
        ]);

        flash('success', 'Estado del servicio actualizado.');
        redirect('/admin/servicios.php');
    } elseif ($action === 'eliminar') {
        $itemId = filter_var($_POST['servicio_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$itemId) {
            flash('error', 'Servicio no válido.');
            redirect('/admin/servicios.php');
        }

        $usage = db()->prepare('SELECT COUNT(*) FROM servicios_funerarios_items WHERE catalogo_id = :id');
        $usage->execute([':id' => (int) $itemId]);

        if ((int) $usage->fetchColumn() > 0) {
            flash('error', 'No se puede eliminar un servicio ya usado en solicitudes. Desactívelo en su lugar.');
            redirect('/admin/servicios.php');
        }

        db()->prepare('DELETE FROM catalogo_servicios WHERE id = :id')->execute([':id' => (int) $itemId]);
        flash('success', 'Servicio eliminado del catálogo.');
        redirect('/admin/servicios.php');
    } else {
        abort_request(403, 'Acción no permitida.');
    }
}

$services = db()->query(
    'SELECT s.*,
            (SELECT COUNT(*) FROM servicios_funerarios_items i WHERE i.catalogo_id = s.id) AS usos
     FROM catalogo_servicios s
     INNER JOIN catalogo_categorias c ON c.codigo = s.categoria
     ORDER BY s.activo DESC,
              c.orden, c.nombre, s.orden, s.nombre'
)->fetchAll();

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Configuración de servicios</p>
        <h1>Catálogo de servicios</h1>
        <p class="lead">
            Agregue, actualice o retire servicios funerarios y de mantenimiento de bóvedas.
            Los precios y el catálogo pueden cambiar sin afectar las solicitudes ya registradas.
        </p>
    </div>
    <div class="page-head-actions">
        <a class="btn btn-ghost" href="<?= e(url('/servicios/funerario.php')) ?>">Ver catálogo público</a>
        <a class="btn btn-ghost" href="<?= e(url('/admin/dashboard.php')) ?>">Volver al panel</a>
    </div>
</div>

<div class="container">
    <?php if ($errors): ?>
        <div class="alert alert-error" role="alert">
            <div>
                <strong>No se pudo guardar la información:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <section class="card section-gap">
        <div class="card-head">
            <div>
                <p class="eyebrow">Cobros digitales</p>
                <h2>Transfermóvil y código QR</h2>
            </div>
        </div>
        <form action="<?= e(url('/admin/servicios.php')) ?>" method="post" enctype="multipart/form-data"
              class="form-grid form-stack-mobile" data-disable-on-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="qr">
            <div class="field">
                <label for="beneficiario">Titular de la cuenta</label>
                <input id="beneficiario" name="beneficiario" type="text" maxlength="120"
                       value="<?= e((string) ($paymentConfig['beneficiario'] ?? '')) ?>">
            </div>
            <div class="field">
                <label for="cuenta">Número de cuenta o teléfono</label>
                <input id="cuenta" name="cuenta" type="text" maxlength="60"
                       value="<?= e((string) ($paymentConfig['cuenta'] ?? '')) ?>">
            </div>
            <div class="field">
                <label for="qr_transfermovil">Imagen QR oficial</label>
                <input id="qr_transfermovil" name="qr_transfermovil" type="file" accept="image/jpeg,image/png,image/webp">
                <p class="hint">JPG, PNG o WEBP; máximo 2 MB. Solo se muestra en pagos por transferencia.</p>
            </div>
            <div class="field field-submit">
                <button class="btn btn-primary" type="submit">Guardar datos de pago</button>
            </div>
            <?php if (!empty($paymentConfig['qr_filename'])): ?>
                <label class="field field-span">
                    <span><input type="checkbox" name="quitar_qr" value="1"> Quitar el QR cargado</span>
                </label>
            <?php endif; ?>
        </form>
        <?php if (!empty($paymentConfig['qr_filename'])): ?>
            <div class="payment-qr-preview">
                <img src="<?= e(url('/pagos/qr_transfermovil.php')) ?>" alt="QR de Transfermóvil configurado">
                <span>QR actualmente publicado</span>
            </div>
        <?php else: ?>
            <p class="hint">Todavía no hay un QR configurado. Cargue la imagen emitida para la cuenta receptora.</p>
        <?php endif; ?>
    </section>

    <section class="card section-gap">
        <div class="card-head">
            <div>
                <p class="eyebrow">Organización del catálogo</p>
                <h2>Crear categoría</h2>
            </div>
        </div>
        <form action="<?= e(url('/admin/servicios.php')) ?>" method="post" class="form-grid form-stack-mobile">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="categoria">
            <div class="field">
                <label for="nombre_categoria">Nombre <span class="required">*</span></label>
                <input id="nombre_categoria" name="nombre_categoria" type="text" maxlength="80" required>
            </div>
            <div class="field">
                <label for="codigo_categoria">Código <span class="required">*</span></label>
                <input id="codigo_categoria" name="codigo_categoria" type="text" maxlength="30" required
                       pattern="[A-Za-z0-9][A-Za-z0-9_-]{1,29}" placeholder="Ej.: LIMPIEZA">
            </div>
            <div class="field">
                <label for="tipo_categoria">Tipo de trámite <span class="required">*</span></label>
                <select id="tipo_categoria" name="tipo_categoria" required>
                    <option value="FUNERARIO">Servicio funerario</option>
                    <option value="MANTENIMIENTO_BOVEDA">Mantenimiento de bóveda</option>
                </select>
            </div>
            <div class="field field-submit">
                <button class="btn btn-secondary" type="submit">Agregar categoría</button>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <p class="eyebrow"><?= $form['id'] > 0 ? 'Edición' : 'Nuevo servicio' ?></p>
                <h2><?= $form['id'] > 0 ? 'Editar servicio' : 'Agregar servicio al catálogo' ?></h2>
            </div>
            <?php if ($form['id'] > 0): ?>
                <a class="text-link" href="<?= e(url('/admin/servicios.php')) ?>">Cancelar edición</a>
            <?php endif; ?>
        </div>

        <form action="<?= e(url('/admin/servicios.php')) ?>" method="post" class="form-grid form-stack-mobile" data-disable-on-submit>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $form['id'] > 0 ? 'editar' : 'crear' ?>">
            <input type="hidden" name="servicio_id" value="<?= (int) $form['id'] ?>">

            <div class="field">
                <label for="codigo">Código <span class="required">*</span></label>
                <input id="codigo" name="codigo" type="text" maxlength="30" required
                       value="<?= e($form['codigo']) ?>" placeholder="Ej.: FUN-CAPILLA">
                <p class="hint">Identificador único. Se guarda en mayúsculas.</p>
            </div>
            <div class="field">
                <label for="categoria">Categoría <span class="required">*</span></label>
                <select id="categoria" name="categoria" required>
                    <?php foreach ($categories as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= selected($form['categoria'], $value) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="nombre">Nombre del servicio <span class="required">*</span></label>
                <input id="nombre" name="nombre" type="text" maxlength="150" required
                       value="<?= e($form['nombre']) ?>" placeholder="Ej.: Inhumación y apertura de fosa">
            </div>
            <div class="field">
                <label for="precio">Precio (CUP) <span class="required">*</span></label>
                <input id="precio" name="precio" type="number" min="0" max="999999.99" step="0.01" required
                       inputmode="decimal" value="<?= e($form['precio']) ?>">
            </div>
            <div class="field">
                <label for="unidad">Unidad</label>
                <input id="unidad" name="unidad" type="text" maxlength="50"
                       value="<?= e($form['unidad']) ?>" placeholder="servicio, unidad, hora…">
            </div>
            <div class="field">
                <label for="orden">Orden</label>
                <input id="orden" name="orden" type="number" min="0" max="9999" step="1"
                       value="<?= e($form['orden']) ?>">
                <p class="hint">Número menor aparece primero en el catálogo.</p>
            </div>
            <div class="field field-span">
                <label for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion" maxlength="500" rows="2"
                          placeholder="Detalle breve del servicio"><?= e($form['descripcion']) ?></textarea>
            </div>
            <div class="field field-submit">
                <button class="btn btn-primary" type="submit">
                    <?= $form['id'] > 0 ? 'Guardar cambios' : 'Agregar servicio' ?>
                </button>
            </div>
        </form>
    </section>

    <div class="section-heading section-heading-left section-gap">
        <p class="eyebrow">Catálogo actual</p>
        <h2><?= count($services) ?> servicio(s) registrado(s)</h2>
    </div>

    <div class="table-wrap card">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Servicio</th>
                    <th>Categoría</th>
                    <th>Precio</th>
                    <th>Unidad</th>
                    <th>Usos</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$services): ?>
                    <tr><td colspan="8" class="empty-cell">No hay servicios en el catálogo. Agregue el primero arriba.</td></tr>
                <?php endif; ?>
                <?php foreach ($services as $service): ?>
                    <tr>
                        <td><strong><?= e($service['codigo']) ?></strong></td>
                        <td>
                            <?= e($service['nombre']) ?>
                            <?php if ($service['descripcion']): ?><br><small><?= e($service['descripcion']) ?></small><?php endif; ?>
                        </td>
                        <td><?= e($categories[$service['categoria']] ?? $service['categoria']) ?></td>
                        <td><?= e(format_money($service['precio'])) ?></td>
                        <td><?= e($service['unidad']) ?></td>
                        <td><?= (int) $service['usos'] ?></td>
                        <td><?= status_badge((int) $service['activo'] === 1 ? 'ACTIVO' : 'SUSPENDIDO') ?></td>
                        <td>
                            <div class="table-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('/admin/servicios.php?editar=' . (int) $service['id'])) ?>">Editar</a>

                                <form action="<?= e(url('/admin/servicios.php')) ?>" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="estado">
                                    <input type="hidden" name="servicio_id" value="<?= (int) $service['id'] ?>">
                                    <button class="btn btn-secondary btn-sm" type="submit">
                                        <?= (int) $service['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                    </button>
                                </form>

                                <?php if ((int) $service['usos'] === 0): ?>
                                    <form action="<?= e(url('/admin/servicios.php')) ?>" method="post" data-confirm="¿Eliminar este servicio del catálogo?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="eliminar">
                                        <input type="hidden" name="servicio_id" value="<?= (int) $service['id'] ?>">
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
        Cambiar un precio no modifica las solicitudes ya creadas: cada una conserva el precio vigente al momento de solicitarla.
        Los servicios desactivados dejan de mostrarse a los clientes.
    </p>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
