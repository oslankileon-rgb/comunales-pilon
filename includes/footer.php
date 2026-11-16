<?php
declare(strict_types=1);
?>
</main>

<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <p class="footer-brand"><span class="brand-mark brand-mark-sm" aria-hidden="true">CP</span> <?= e(APP_NAME) ?></p>
            <p class="muted">Gestión comunal para Pilón, Granma. Diseñada para conexiones lentas y uso desde el móvil.</p>
        </div>
        <div>
            <p class="footer-title">Accesos</p>
            <ul class="footer-links">
                <li><a href="<?= e(url('/index.php')) ?>">Inicio</a></li>
                <?php if (current_user()): ?>
                    <li><a href="<?= e(url(role_home((string) current_user()['rol']))) ?>">Mi panel</a></li>
                    <li><a href="<?= e(url('/perfil.php')) ?>">Mi perfil</a></li>
                <?php else: ?>
                    <li><a href="<?= e(url('/auth/login.php')) ?>">Iniciar sesión</a></li>
                    <li><a href="<?= e(url('/auth/registro.php')) ?>">Crear cuenta</a></li>
                <?php endif; ?>
            </ul>
        </div>
        <div>
            <p class="footer-title">Contacto</p>
            <p class="muted">Empresa Municipal de Servicios Comunales<br>Pilón, Granma, Cuba</p>
        </div>
    </div>
    <div class="container footer-bottom">
        <span>&copy; <?= e(date('Y')) ?> Servicios Comunales de Pilón</span>
        <span>Hecho para la red nacional · PWA ligera</span>
    </div>
</footer>

<button class="install-app" type="button" hidden data-install-app>Instalar aplicación</button>

<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
<?php foreach ($pageScripts as $script): ?>
    <script src="<?= e(asset($script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
