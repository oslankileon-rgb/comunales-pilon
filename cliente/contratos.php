<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['CLIENTE']);
$pageTitle = 'Contratos de desechos';
$errors = [];
$hoy = hoy();

$tariffs = db()->query('SELECT tipo, tarifa_mensual FROM tarifas_desechos')->fetchAll(PDO::FETCH_KEY_PAIR);

if (is_post()) {
    require_csrf();

    $zoneId = filter_var($_POST['zona_calle_id'] ?? null, FILTER_VALIDATE_INT);
    $type = post_text('tipo', 30);
    $frequency = filter_var($_POST['frecuencia_semanal'] ?? null, FILTER_VALIDATE_INT);
    $notes = post_text('notas', 500);

    if (!array_key_exists($type, $tariffs)) {
        $errors[] = 'Seleccione un tipo de contrato válido.';
    }
    if (!$zoneId) {
        $errors[] = 'Seleccione la calle o zona de recogida.';
    }
    if ($frequency === false || $frequency < 1 || $frequency > 7) {
        $errors[] = 'La frecuencia debe estar entre 1 y 7 días por semana.';
    }

    if (!$errors) {
        $zoneStatement = db()->prepare('SELECT id FROM zonas_calles WHERE id = :id AND activo = 1 LIMIT 1');
        $zoneStatement->execute([':id' => $zoneId]);
        if (!$zoneStatement->fetch()) {
            $errors[] = 'La zona seleccionada no está disponible.';
        }
    }

    if (!$errors) {
        $duplicate = db()->prepare(
            'SELECT id FROM contratos_desechos
             WHERE usuario_id = :usuario AND zona_calle_id = :zona
               AND estado IN ("PENDIENTE", "ACTIVO")
             LIMIT 1'
        );
        $duplicate->execute([':usuario' => (int) $user['id'], ':zona' => $zoneId]);
        if ($duplicate->fetch()) {
            $errors[] = 'Ya tiene una solicitud o un contrato vigente para esa zona.';
        }
    }

    if (!$errors) {
        try {
            $statement = db()->prepare(
                'INSERT INTO contratos_desechos
                    (usuario_id, zona_calle_id, tipo, calle_reparto, numero_vivienda, entrecalles,
                     latitud, longitud, tarifa_mensual, frecuencia_semanal, estado, fecha_inicio, notas)
                 VALUES
                    (:usuario, :zona, :tipo, :calle, :numero, :entrecalles,
                     :latitud, :longitud, :tarifa, :frecuencia, "PENDIENTE", :inicio, :notas)'
            );
            $statement->execute([
                ':usuario' => (int) $user['id'],
                ':zona' => $zoneId,
                ':tipo' => $type,
                ':calle' => $user['calle_reparto'],
                ':numero' => $user['numero_vivienda'],
                ':entrecalles' => $user['entrecalles'],
                ':latitud' => $user['latitud'],
                ':longitud' => $user['longitud'],
                ':tarifa' => $tariffs[$type],
                ':frecuencia' => $frequency,
                ':inicio' => $hoy,
                ':notas' => $notes !== '' ? $notes : null,
            ]);

            flash('success', 'Solicitud enviada. La administración revisará el contrato antes de activarlo.');
            redirect('/cliente/contratos.php');
        } catch (PDOException $exception) {
            error_log('Contract request error: ' . $exception->getMessage());
            $errors[] = 'No fue posible registrar la solicitud. Intente nuevamente.';
        }
    }
}

$zones = db()->query(
    'SELECT id, nombre, sector, referencia FROM zonas_calles WHERE activo = 1 ORDER BY sector, orden_ruta, nombre'
)->fetchAll();

$contractsStatement = db()->prepare(
    'SELECT c.*, z.nombre AS zona, z.sector, r.estado AS recogida_estado, r.marcado_en
     FROM contratos_desechos c
     INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
     LEFT JOIN recogidas_diarias r ON r.contrato_id = c.id AND r.fecha = :hoy
     WHERE c.usuario_id = :usuario
     ORDER BY FIELD(c.estado, "PENDIENTE", "ACTIVO", "SUSPENDIDO", "CANCELADO"), c.created_at DESC'
);
$contractsStatement->execute([':hoy' => $hoy, ':usuario' => (int) $user['id']]);
$contracts = $contractsStatement->fetchAll();

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container page-head">
    <div>
        <p class="eyebrow">Desechos sólidos</p>
        <h1>Mis contratos</h1>
        <p class="lead">Solicite la recogida para su vivienda, comercio o entidad estatal y consulte el servicio de hoy.</p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url('/cliente/dashboard.php')) ?>">Volver al panel</a>
</div>

<div class="container form-layout">
    <section class="card">
        <div class="card-head">
            <div>
                <p class="eyebrow">Nueva solicitud</p>
                <h2>Contratar recogida</h2>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-error" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="address-note">
            <span aria-hidden="true">📍</span>
            <div>
                <strong>Dirección registrada</strong>
                <p><?= e($user['calle_reparto']) ?> #<?= e($user['numero_vivienda']) ?>, e/ <?= e($user['entrecalles']) ?></p>
                <small>La recogida se asociará a esta ubicación. Si es incorrecta, contacte a la administración.</small>
            </div>
        </div>

        <form action="<?= e(url('/cliente/contratos.php')) ?>" method="post" class="form-stack" data-disable-on-submit>
            <?= csrf_field() ?>
            <div class="form-grid">
                <div class="field field-wide">
                    <label for="zona_calle_id">Calle o zona de recogida <span class="required">*</span></label>
                    <select id="zona_calle_id" name="zona_calle_id" required>
                        <option value="">Seleccione una zona</option>
                        <?php foreach ($zones as $zone): ?>
                            <option value="<?= (int) $zone['id'] ?>">
                                <?= e($zone['nombre']) ?> · <?= e($zone['sector']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="tipo">Tipo de contrato <span class="required">*</span></label>
                    <select id="tipo" name="tipo" required data-contract-type>
                        <option value="RESIDENCIAL" data-tarifa="<?= e($tariffs['RESIDENCIAL']) ?>">Residencial · <?= e(format_money($tariffs['RESIDENCIAL'])) ?>/mes</option>
                        <option value="COMERCIAL" data-tarifa="<?= e($tariffs['COMERCIAL']) ?>">Comercial · <?= e(format_money($tariffs['COMERCIAL'])) ?>/mes</option>
                        <option value="ESTATAL" data-tarifa="<?= e($tariffs['ESTATAL']) ?>">Estatal · <?= e(format_money($tariffs['ESTATAL'])) ?>/mes</option>
                    </select>
                </div>
                <div class="field">
                    <label for="frecuencia_semanal">Frecuencia semanal <span class="required">*</span></label>
                    <select id="frecuencia_semanal" name="frecuencia_semanal" required>
                        <option value="1">1 día por semana</option>
                        <option value="2">2 días por semana</option>
                        <option value="3" selected>3 días por semana</option>
                        <option value="4">4 días por semana</option>
                        <option value="5">5 días por semana</option>
                        <option value="6">6 días por semana</option>
                        <option value="7">Todos los días</option>
                    </select>
                </div>
                <div class="field field-wide">
                    <label for="notas">Notas para la administración</label>
                    <textarea id="notas" name="notas" maxlength="500" rows="3"
                              placeholder="Ej.: negocio con mayor volumen de residuos, horario preferido..."></textarea>
                </div>
            </div>

            <div class="tariff-summary" data-tariff-summary>
                <span>Tarifa mensual estimada</span>
                <strong data-tariff-value><?= e(format_money($tariffs['RESIDENCIAL'])) ?></strong>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary" type="submit">Enviar solicitud</button>
                <span class="hint">La solicitud queda pendiente hasta que la administración la active.</span>
            </div>
        </form>
    </section>

    <aside class="card info-card">
        <h2>Tarifas de referencia</h2>
        <dl class="detail-list">
            <div><dt>Residencial</dt><dd><?= e(format_money($tariffs['RESIDENCIAL'])) ?> / mes</dd></div>
            <div><dt>Comercial</dt><dd><?= e(format_money($tariffs['COMERCIAL'])) ?> / mes</dd></div>
            <div><dt>Estatal</dt><dd><?= e(format_money($tariffs['ESTATAL'])) ?> / mes</dd></div>
        </dl>
        <p class="hint">Las tarifas son de demostración y deben ajustarse a la resolución vigente de la empresa.</p>
    </aside>
</div>

<div class="container section-gap">
    <div class="section-heading section-heading-left">
        <p class="eyebrow">Historial</p>
        <h2>Contratos y solicitudes</h2>
    </div>

    <?php if (!$contracts): ?>
        <div class="card empty-state">
            <h3>No hay contratos registrados</h3>
            <p>Use el formulario de arriba para enviar su primera solicitud.</p>
        </div>
    <?php else: ?>
        <div class="contract-grid">
            <?php foreach ($contracts as $contract): ?>
                <?php $displayStatus = $contract['estado'] === 'ACTIVO' ? ($contract['recogida_estado'] ?: 'PENDIENTE') : $contract['estado']; ?>
                <article class="contract-card">
                    <div class="card-head">
                        <div>
                            <span class="badge badge-tipo"><?= e(contract_type_label((string) $contract['tipo'])) ?></span>
                            <h3><?= e($contract['zona']) ?></h3>
                        </div>
                        <?= status_badge((string) $contract['estado']) ?>
                    </div>
                    <p class="contract-address"><?= e($contract['calle_reparto']) ?> #<?= e($contract['numero_vivienda']) ?><br><small>e/ <?= e($contract['entrecalles']) ?></small></p>
                    <dl class="mini-details">
                        <div><dt>Tarifa</dt><dd><?= e(format_money($contract['tarifa_mensual'])) ?>/mes</dd></div>
                        <div><dt>Frecuencia</dt><dd><?= (int) $contract['frecuencia_semanal'] ?> días/sem.</dd></div>
                        <div><dt>Inicio</dt><dd><?= e(format_date($contract['fecha_inicio'])) ?></dd></div>
                        <?php if ($contract['ultimo_periodo_pagado']): ?>
                            <div>
                                <dt>Último pago</dt>
                                <dd><?= e(ucfirst(month_name((int) $contract['ultimo_mes_pagado'])) . ' ' . (int) $contract['ultimo_periodo_pagado']) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($contract['estado'] === 'ACTIVO'): ?>
                        <div class="today-strip">
                            <span>Hoy:</span>
                            <?= status_badge((string) $displayStatus) ?>
                        </div>
                    <?php elseif ($contract['estado'] === 'PENDIENTE'): ?>
                        <p class="hint">Solicitud en revisión. La administración confirmará la activación.</p>
                    <?php elseif ($contract['estado'] === 'SUSPENDIDO'): ?>
                        <p class="hint">Servicio suspendido. Contacte a la oficina para reactivarlo.</p>
                    <?php endif; ?>
                    <a class="text-link" href="<?= e(url('/pagos/reportar_transferencia.php?destino=DESECHOS_SOLIDOS:' . $contract['id'])) ?>">Confirmar transferencia</a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
