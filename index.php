<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Servicios comunales en línea';
$pageDescription = 'Contrate la recogida de desechos, solicite servicios funerarios y registre pagos de Servicios Comunales de Pilón.';
$bodyClass = 'home-page';
require_once APP_ROOT . '/includes/header.php';
?>
<section class="hero">
    <div class="container hero-grid">
        <div class="hero-copy">
            <p class="eyebrow">Empresa Municipal de Servicios Comunales</p>
            <h1>Pilón se organiza,<br><span>también en línea.</span></h1>
            <p class="lead">Recogida de desechos, servicios funerarios y pagos municipales en una plataforma ligera, pensada para el móvil y para la red cubana.</p>
            <div class="hero-actions">
                <a class="btn btn-primary btn-lg" href="<?= e(url('/auth/registro.php')) ?>">Crear cuenta de cliente</a>
                <a class="btn btn-secondary btn-lg" href="<?= e(url('/auth/login.php')) ?>">Ya tengo cuenta</a>
            </div>
            <ul class="hero-points" aria-label="Características principales">
                <li>Funciona con datos móviles lentos</li>
                <li>Mapas con OpenStreetMap</li>
                <li>Pagos Transfermóvil, EnZona y efectivo</li>
            </ul>
        </div>
        <div class="hero-art" aria-hidden="true">
            <div class="route-card">
                <div class="route-card-head">
                    <span class="pulse-dot"></span>
                    <span>Ruta de hoy · Calle Martí</span>
                </div>
                <div class="route-line">
                    <span class="route-pin pin-green"></span>
                    <div><strong>Casa #12</strong><small>Recogido · 8:42 a.m.</small></div>
                </div>
                <div class="route-line">
                    <span class="route-pin pin-orange"></span>
                    <div><strong>Casa #45</strong><small>Pendiente de recogida</small></div>
                </div>
                <div class="route-line">
                    <span class="route-pin pin-green"></span>
                    <div><strong>Bodega #8</strong><small>Recogido · 9:10 a.m.</small></div>
                </div>
                <div class="route-progress"><span></span></div>
                <small class="route-foot">3 paradas · 2 completadas</small>
            </div>
            <div class="floating-badge badge-pay">
                <strong>Pago verificado</strong>
                <small>Transfermóvil · 25 CUP</small>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-heading">
            <p class="eyebrow">Servicios de la empresa</p>
            <h2>Todo lo comunal, en un solo lugar</h2>
            <p>Cuatro módulos conectados para ciudadanos, cocheros, operarios y administración.</p>
        </div>
        <div class="feature-grid">
            <article class="feature-card">
                <span class="feature-icon" aria-hidden="true">01</span>
                <h3>Desechos sólidos</h3>
                <p>Contratos residenciales, comerciales y estatales con seguimiento de la recogida diaria.</p>
                <a class="text-link" href="<?= e(url('/auth/registro.php')) ?>">Solicitar contrato</a>
            </article>
            <article class="feature-card">
                <span class="feature-icon" aria-hidden="true">02</span>
                <h3>Hoja de ruta móvil</h3>
                <p>El cochero ve sus calles, llama al cliente y marca cada vivienda con un toque.</p>
                <span class="feature-note">Solo personal autorizado</span>
            </article>
            <article class="feature-card">
                <span class="feature-icon" aria-hidden="true">03</span>
                <h3>Servicios funerarios</h3>
                <p>Catálogo de capilla, ataúd, carroza, inhumación y mantenimiento de bóvedas.</p>
                <a class="text-link" href="<?= e(url('/auth/login.php')) ?>">Solicitar servicio</a>
            </article>
            <article class="feature-card">
                <span class="feature-icon" aria-hidden="true">04</span>
                <h3>Pagos y facturación</h3>
                <p>Registre su operación bancaria o efectivo y consulte la validación administrativa.</p>
                <a class="text-link" href="<?= e(url('/auth/login.php')) ?>">Registrar pago</a>
            </article>
        </div>
    </div>
</section>

<section class="section section-tint">
    <div class="container">
        <div class="section-heading">
            <p class="eyebrow">Cómo funciona</p>
            <h2>De la solicitud al servicio</h2>
        </div>
        <div class="steps-grid">
            <article class="step-card">
                <span class="step-number">1</span>
                <h3>Regístrese</h3>
                <p>Cree su cuenta con carnet, teléfono y la ubicación exacta de su vivienda.</p>
            </article>
            <article class="step-card">
                <span class="step-number">2</span>
                <h3>Contrate o solicite</h3>
                <p>Elija su contrato de desechos o los servicios funerarios que necesita.</p>
            </article>
            <article class="step-card">
                <span class="step-number">3</span>
                <h3>Pague y dé seguimiento</h3>
                <p>Registre la operación y consulte el estado del servicio desde su panel.</p>
            </article>
        </div>
    </div>
</section>

<section class="section">
    <div class="container split-panel">
        <div>
            <p class="eyebrow">Diseño para Cuba</p>
            <h2>Menos datos, más servicio</h2>
            <p class="lead">La plataforma evita librerías pesadas, usa mapas abiertos y guarda la interfaz en el teléfono para que pueda abrirla rápido incluso con señal débil.</p>
            <ul class="check-list">
                <li>Instalable como aplicación web (PWA).</li>
                <li>HTML, CSS y JavaScript nativos, sin frameworks pesados.</li>
                <li>Leaflet y sus iconos servidos desde el propio servidor.</li>
                <li>Consultas PDO preparadas y validación de roles en cada acción.</li>
            </ul>
        </div>
        <div class="role-panel">
            <h3>Accesos por rol</h3>
            <ul class="role-list">
                <li><span class="role-dot role-dot-client"></span><strong>Cliente</strong><span>Contratos, servicios y pagos</span></li>
                <li><span class="role-dot role-dot-driver"></span><strong>Cochero</strong><span>Ruta diaria y marcadores</span></li>
                <li><span class="role-dot role-dot-worker"></span><strong>Operario</strong><span>Órdenes funerarias</span></li>
                <li><span class="role-dot role-dot-admin"></span><strong>Administración</strong><span>Conciliación y control</span></li>
            </ul>
        </div>
    </div>
</section>

<section class="section">
    <div class="container cta-banner">
        <div>
            <p class="eyebrow">Empiece ahora</p>
            <h2>Su trámite comunal, sin filas.</h2>
            <p>El registro de clientes es gratuito y solo toma unos minutos.</p>
        </div>
        <div class="hero-actions">
            <a class="btn btn-primary btn-lg" href="<?= e(url('/auth/registro.php')) ?>">Registrarme</a>
            <a class="btn btn-ghost btn-lg" href="<?= e(url('/auth/login.php')) ?>">Entrar</a>
        </div>
    </div>
</section>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
