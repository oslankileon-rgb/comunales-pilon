<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['COCHERO']);
$pageTitle = 'Mi hoja de ruta';
$bodyClass = 'route-page';
$pageStyles = ['assets/vendor/leaflet/leaflet.css'];
$pageScripts = ['assets/vendor/leaflet/leaflet.js', 'assets/js/hoja-ruta.js'];
$hoy = hoy();

$assignmentStatement = db()->prepare(
    'SELECT a.id, a.estado, a.notas, z.nombre AS zona, z.sector, z.referencia, z.orden_ruta
     FROM asignacion_rutas a
     INNER JOIN zonas_calles z ON z.id = a.zona_calle_id
     WHERE a.cochero_id = :cochero AND a.fecha = :fecha
     ORDER BY z.orden_ruta, z.nombre'
);
$assignmentStatement->execute([':cochero' => (int) $user['id'], ':fecha' => $hoy]);
$assignments = $assignmentStatement->fetchAll();

$routeStatement = db()->prepare(
    'SELECT c.id AS contrato_id, c.calle_reparto, c.numero_vivienda, c.entrecalles,
            c.latitud, c.longitud, c.tipo, z.nombre AS zona, z.sector, a.id AS asignacion_id,
            u.nombre AS cliente_nombre, u.apellidos AS cliente_apellidos, u.telefono,
            r.estado AS recogida_estado, r.marcado_en, r.observaciones
     FROM contratos_desechos c
     INNER JOIN zonas_calles z ON z.id = c.zona_calle_id
     INNER JOIN usuarios u ON u.id = c.usuario_id
     INNER JOIN asignacion_rutas a
        ON a.zona_calle_id = c.zona_calle_id
       AND a.cochero_id = :cochero
       AND a.fecha = :fecha
     LEFT JOIN recogidas_diarias r ON r.contrato_id = c.id AND r.fecha = :fecha_recogida
     WHERE c.estado = "ACTIVO"
     ORDER BY z.orden_ruta, c.calle_reparto, CAST(c.numero_vivienda AS UNSIGNED), c.numero_vivienda'
);
$routeStatement->execute([
    ':cochero' => (int) $user['id'],
    ':fecha' => $hoy,
    ':fecha_recogida' => $hoy,
]);
$routeContracts = $routeStatement->fetchAll();

$contractsByAssignment = [];
$mapPoints = [];
$counts = ['total' => 0, 'recogido' => 0, 'pendiente' => 0, 'incidencia' => 0];

foreach ($routeContracts as $contract) {
    $contractsByAssignment[(int) $contract['asignacion_id']][] = $contract;
    $status = $contract['recogida_estado'] ?: 'PENDIENTE';
    $counts['total']++;
    if ($status === 'RECOGIDO') {
        $counts['recogido']++;
    } elseif ($status === 'INCIDENCIA') {
        $counts['incidencia']++;
    } else {
        $counts['pendiente']++;
    }

    $mapPoints[] = [
        'id' => (int) $contract['contrato_id'],
        'lat' => (float) $contract['latitud'],
        'lng' => (float) $contract['longitud'],
        'number' => $contract['numero_vivienda'],
        'address' => $contract['calle_reparto'] . ' #' . $contract['numero_vivienda'],
        'between' => $contract['entrecalles'],
        'client' => $contract['cliente_nombre'] . ' ' . $contract['cliente_apellidos'],
        'phone' => $contract['telefono'],
        'status' => $status,
        'zone' => $contract['zona'],
        'marked_at' => $contract['marcado_en'] ? date('g:i a', strtotime((string) $contract['marcado_en'])) : null,
    ];
}

$zoneNames = [];
foreach ($assignments as $assignment) {
    $zoneNames[] = $assignment['zona'];
}

require_once APP_ROOT . '/includes/header.php';
?>
<div class="container route-head">
    <div>
        <p class="eyebrow">Hoja de ruta · <?= e(format_date($hoy)) ?></p>
        <h1>Ruta de <?= e($user['nombre']) ?></h1>
        <p class="lead">
            <?= $assignments
                ? count($assignments) . ' zona(s) asignada(s): ' . e(implode(', ', $zoneNames))
                : 'No tiene zonas asignadas para hoy.' ?>
        </p>
    </div>
    <div class="route-head-meta">
        <span class="live-chip"><span class="pulse-dot"></span> Jornada en curso</span>
    </div>
</div>

<div class="container">
    <section class="route-summary" aria-label="Resumen de la jornada">
        <div class="summary-item" data-summary="total"><span><?= e((string) $counts['total']) ?></span><small>Paradas</small></div>
        <div class="summary-item status-green" data-summary="recogido"><span><?= e((string) $counts['recogido']) ?></span><small>Recogidas</small></div>
        <div class="summary-item status-orange" data-summary="pendiente"><span><?= e((string) $counts['pendiente']) ?></span><small>Pendientes</small></div>
        <div class="summary-item status-red" data-summary="incidencia"><span><?= e((string) $counts['incidencia']) ?></span><small>Incidencias</small></div>
    </section>

    <?php if (!$assignments || !$routeContracts): ?>
        <div class="card empty-state">
            <span class="empty-icon" aria-hidden="true">—</span>
            <h2><?= $assignments ? 'Sin viviendas activas' : 'Sin ruta asignada para hoy' ?></h2>
            <p>
                <?= $assignments
                    ? 'Las zonas asignadas no tienen contratos activos en este momento.'
                    : 'La administración debe asignarle una zona y una fecha. Consulte con el despacho de Servicios Comunales.' ?>
            </p>
            <a class="btn btn-secondary" href="<?= e(url('/cochero/hoja_ruta.php')) ?>">Actualizar</a>
        </div>
    <?php else: ?>
        <div class="route-layout">
            <div class="route-column">
                <?php foreach ($assignments as $assignment): ?>
                    <?php if (empty($contractsByAssignment[(int) $assignment['id']])) { continue; } ?>
                    <section class="route-zone">
                        <div class="route-zone-head">
                            <div>
                                <p class="eyebrow"><?= e($assignment['sector']) ?></p>
                                <h2><?= e($assignment['zona']) ?></h2>
                                <?php if ($assignment['referencia']): ?>
                                    <p class="hint"><?= e($assignment['referencia']) ?></p>
                                <?php endif; ?>
                            </div>
                            <?= status_badge((string) $assignment['estado']) ?>
                        </div>

                        <?php
                        $currentStreet = '';
                        foreach ($contractsByAssignment[(int) $assignment['id']] as $contract):
                            if ($currentStreet !== $contract['calle_reparto']):
                                $currentStreet = $contract['calle_reparto'];
                        ?>
                            <h3 class="street-title"><?= e($currentStreet) ?></h3>
                        <?php endif; ?>

                            <?php
                            $status = $contract['recogida_estado'] ?: 'PENDIENTE';
                            $statusClass = $status === 'RECOGIDO' ? 'is-recogido' : ($status === 'INCIDENCIA' ? 'is-incidencia' : 'is-pendiente');
                            ?>
                            <article class="stop-card <?= e($statusClass) ?>" id="parada-<?= (int) $contract['contrato_id'] ?>"
                                     data-stop-card data-contract-id="<?= (int) $contract['contrato_id'] ?>">
                                <div class="stop-head">
                                    <div class="stop-number" aria-hidden="true"><?= e($contract['numero_vivienda']) ?></div>
                                    <div class="stop-identity">
                                        <h4><?= e($contract['calle_reparto']) ?> #<?= e($contract['numero_vivienda']) ?></h4>
                                        <p>e/ <?= e($contract['entrecalles']) ?></p>
                                        <p class="stop-client"><?= e($contract['cliente_nombre'] . ' ' . $contract['cliente_apellidos']) ?></p>
                                    </div>
                                    <span class="stop-state" data-stop-status><?= status_badge((string) $status) ?></span>
                                </div>

                                <div class="stop-actions">
                                    <form action="<?= e(url('/cochero/marcar_recogida.php')) ?>" method="post"
                                          data-mark-form data-contract-id="<?= (int) $contract['contrato_id'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="contrato_id" value="<?= (int) $contract['contrato_id'] ?>">
                                        <div class="mark-buttons">
                                            <button class="btn btn-mark btn-mark-ok <?= $status === 'RECOGIDO' ? 'is-active' : '' ?>"
                                                    type="submit" name="estado" value="RECOGIDO">Recogido</button>
                                            <button class="btn btn-mark btn-mark-skip <?= $status === 'SIN_BASURA' ? 'is-active' : '' ?>"
                                                    type="submit" name="estado" value="SIN_BASURA">Sin basura</button>
                                            <button class="btn btn-mark btn-mark-incident <?= $status === 'INCIDENCIA' ? 'is-active' : '' ?>"
                                                    type="submit" name="estado" value="INCIDENCIA">Incidencia</button>
                                        </div>
                                    </form>
                                    <a class="btn btn-call" href="tel:<?= e(phone_tel((string) $contract['telefono'])) ?>"
                                       aria-label="Llamar a <?= e($contract['cliente_nombre'] . ' ' . $contract['cliente_apellidos']) ?>">
                                        <span aria-hidden="true">☎</span> Llamar
                                    </a>
                                </div>
                                <p class="mark-time" data-mark-time>
                                    <?= $contract['marcado_en'] ? 'Marcado a las ' . e(date('g:i a', strtotime((string) $contract['marcado_en']))) : 'Pendiente de marcar' ?>
                                </p>
                            </article>
                        <?php endforeach; ?>
                    </section>
                <?php endforeach; ?>
            </div>

            <aside class="route-map-column">
                <div class="route-map-card">
                    <div class="route-map-head">
                        <div>
                            <p class="eyebrow">Mapa de la jornada</p>
                            <h2>Paradas de hoy</h2>
                        </div>
                        <button type="button" class="btn btn-ghost btn-sm" data-map-recenter>Centrar</button>
                    </div>
                    <div class="map-legend" aria-label="Leyenda del mapa">
                        <span><i class="legend-dot dot-green"></i>Recogido</span>
                        <span><i class="legend-dot dot-orange"></i>Pendiente / sin basura</span>
                        <span><i class="legend-dot dot-red"></i>Incidencia</span>
                    </div>
                    <div id="mapa-ruta" class="map route-map" role="application" aria-label="Mapa de las viviendas de la ruta"></div>
                    <p class="map-footnote">Tiles de OpenStreetMap. Las marcas funcionan sin conexión y se sincronizan al recuperar la señal.</p>
                </div>
                <div class="card data-saver-card">
                    <h3>Uso responsable de datos</h3>
                    <p>El mapa carga solo las calles visibles. Las hojas de ruta y estilos quedan guardados en el teléfono.</p>
                </div>
            </aside>
        </div>
    <?php endif; ?>
</div>

<div class="sync-toast" role="status" aria-live="polite" data-sync-toast hidden></div>

<script type="application/json" id="route-data"><?= json_encode([
    'points' => $mapPoints,
    'today' => $hoy,
    'user_id' => (int) $user['id'],
    'center' => ['lat' => 19.9058, 'lng' => -77.3210],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
