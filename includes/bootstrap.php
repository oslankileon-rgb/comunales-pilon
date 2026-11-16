<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "base-uri 'self'; frame-ancestors 'none'; form-action 'self'; "
        . "script-src 'self'; worker-src 'self'; "
        . "style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob: https://*.tile.openstreetmap.org https://tile.openstreetmap.org; "
        . "connect-src 'self'; font-src 'self'; object-src 'none'"
    );
    header('Cache-Control: no-store, private');

    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

$isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
$cookiePath = BASE_URL !== '' ? BASE_URL . '/' : '/';

ini_set('session.use_only_cookies', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.cookie_secure', $isHttps ? '1' : '0');
ini_set('session.cookie_path', $cookiePath);
ini_set('session.gc_maxlifetime', '28800');
ini_set('session.sid_length', '48');
ini_set('session.sid_bits_per_character', '6');
session_name(SESSION_NAME);
session_cache_limiter('nocache');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once APP_ROOT . '/includes/auth.php';

set_exception_handler(static function (Throwable $exception) {
    error_log(sprintf(
        'Unhandled error [%s]: %s in %s:%d',
        get_class($exception),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }

    if (APP_ENV === 'development') {
        $detail = htmlspecialchars(
            $exception->getMessage() . "\n\n" . $exception->getTraceAsString(),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Error de desarrollo</title>'
            . '<style>body{font-family:system-ui;margin:2rem;color:#1d2b28}pre{white-space:pre-wrap;'
            . 'background:#f4f0e8;padding:1rem;border-radius:12px}</style><h1>Error de desarrollo</h1><pre>'
            . $detail . '</pre></html>';
    } else {
        echo '<!doctype html><html lang="es"><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Error del servidor</title>'
            . '<style>body{font-family:system-ui;background:#f4f0e8;color:#1d2b28;display:grid;'
            . 'place-items:center;min-height:100vh;margin:0;padding:1rem}main{background:#fff;'
            . 'max-width:38rem;padding:2rem;border-radius:1rem;box-shadow:0 10px 30px #0002}'
            . 'a{color:#1f6f5c;font-weight:700}</style><main><h1>Servicio temporalmente no disponible</h1>'
            . '<p>Ocurrió un error al procesar la solicitud. Intente nuevamente en unos minutos.</p>'
            . '<p><a href="' . htmlspecialchars(BASE_URL . '/', ENT_QUOTES, 'UTF-8') . '">Volver al inicio</a></p></main></html>';
    }
    exit;
});
