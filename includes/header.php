<?php
declare(strict_types=1);

$currentUser = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
$pageDescription = $pageDescription ?? 'Plataforma municipal para contratar, gestionar y pagar los servicios comunales de Pilón, Granma.';
$bodyClass = $bodyClass ?? '';
$pageStyles = $pageStyles ?? [];
$pageScripts = $pageScripts ?? [];
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

$navItems = [];
if (!$currentUser) {
    $navItems = [
        ['/index.php', 'Inicio'],
        ['/auth/registro.php', 'Registrarse'],
    ];
} elseif ($currentUser['rol'] === 'CLIENTE') {
    $navItems = [
        ['/cliente/dashboard.php', 'Mi panel'],
        ['/cliente/contratos.php', 'Desechos'],
        ['/servicios/funerario.php', 'Funerarios'],
        ['/pagos/reportar_transferencia.php', 'Confirmar pago'],
    ];
} elseif ($currentUser['rol'] === 'CAJERO_COMUNALES') {
    $navItems = [
        ['/pagos/admin_confirmaciones.php', 'Confirmaciones'],
        ['/pagos/reporte_diario.php', 'Cierre del día'],
    ];
} elseif ($currentUser['rol'] === 'COCHERO') {
    $navItems = [
        ['/cochero/hoja_ruta.php', 'Mi hoja de ruta'],
    ];
} elseif ($currentUser['rol'] === 'OPERARIO_FUNERARIO') {
    $navItems = [
        ['/operario/servicios.php', 'Órdenes funerarias'],
    ];
} elseif ($currentUser['rol'] === 'ADMIN') {
    $navItems = [
        ['/admin/dashboard.php', 'Panel'],
        ['/admin/contratos.php', 'Contratos'],
        ['/admin/rutas.php', 'Rutas'],
        ['/admin/zonas.php', 'Zonas'],
        ['/admin/servicios.php', 'Catálogo'],
        ['/admin/usuarios.php', 'Usuarios'],
        ['/servicios/funerario.php', 'Funerarios'],
        ['/operario/servicios.php', 'Órdenes'],
        ['/pagos/admin_confirmaciones.php', 'Confirmaciones'],
        ['/pagos/reporte_diario.php', 'Cierre del día'],
        ['/pagos/registrar_pago.php', 'Efectivo / otros'],
    ];
}

$isActive = static function (string $path) use ($currentPath): string {
    $cleanPath = parse_url(url($path), PHP_URL_PATH) ?: $path;
    return strpos($currentPath, $cleanPath) === 0 ? ' aria-current="page"' : '';
};
?>
<!doctype html>
<html lang="es" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="theme-color" content="#145044">
    <meta name="color-scheme" content="light">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="manifest" href="<?= e(asset('manifest.webmanifest')) ?>">
    <link rel="icon" href="<?= e(asset('assets/icons/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="apple-touch-icon" href="<?= e(asset('assets/icons/icon-192.png')) ?>">
    <?php foreach ($pageStyles as $style): ?>
        <link rel="stylesheet" href="<?= e(asset($style)) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>" data-base-url="<?= e(url('/')) ?>">
<a class="skip-link" href="#contenido">Saltar al contenido principal</a>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('/index.php')) ?>" aria-label="<?= e(APP_NAME) ?>, ir al inicio">
            <span class="brand-mark" aria-hidden="true">CP</span>
            <span class="brand-text">
                <strong>Comunales Pilón</strong>
                <small>Granma · Cuba</small>
            </span>
        </a>

        <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="menu-principal" data-nav-toggle>
            <span class="nav-toggle-lines" aria-hidden="true"></span>
            <span class="sr-only">Abrir menú</span>
        </button>

        <nav class="main-nav" id="menu-principal" aria-label="Navegación principal" data-nav>
            <ul>
                <?php foreach ($navItems as [$path, $label]): ?>
                    <li><a href="<?= e(url($path)) ?>"<?= $isActive($path) ?>><?= e($label) ?></a></li>
                <?php endforeach; ?>
            </ul>

            <?php if ($currentUser): ?>
                <div class="user-menu">
                    <span class="user-chip">
                        <span class="user-initial" aria-hidden="true"><?= e(strtoupper(substr($currentUser['nombre'], 0, 1))) ?></span>
                        <span>
                            <strong><?= e($currentUser['nombre']) ?></strong>
                            <small><?= e(role_label((string) $currentUser['rol'])) ?></small>
                        </span>
                    </span>
                    <div class="user-actions">
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('/perfil.php')) ?>">Mi perfil</a>
                        <form action="<?= e(url('/auth/logout.php')) ?>" method="post" class="logout-form">
                            <?= csrf_field() ?>
                            <button class="btn btn-ghost btn-sm" type="submit">Salir</button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <a class="btn btn-primary btn-sm" href="<?= e(url('/auth/login.php')) ?>">Iniciar sesión</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<?php $flashMessages = flashes(); ?>
<?php if ($flashMessages): ?>
    <div class="container flash-stack" aria-live="polite">
        <?php foreach ($flashMessages as $flashMessage): ?>
            <div class="alert alert-<?= e($flashMessage['type']) ?>" role="status" data-flash>
                <span><?= e($flashMessage['message']) ?></span>
                <button type="button" class="alert-close" aria-label="Cerrar aviso" data-dismiss-alert>&times;</button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<main id="contenido" class="site-main">
