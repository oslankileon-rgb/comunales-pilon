<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Conexión PDO única y segura para MySQL/MariaDB.
 *
 * Credenciales por variables de entorno o, si el hosting no las permite,
 * mediante config/db.local.php (no incluido en el repositorio).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'comunales_pilon',
        'user' => 'root',
        'pass' => '',
    ];

    $localConfigFile = __DIR__ . '/db.local.php';
    if (is_file($localConfigFile)) {
        $localConfig = require $localConfigFile;
        if (is_array($localConfig)) {
            $config = array_merge($config, $localConfig);
        }
    }

    $databaseUrl = getenv('DATABASE_URL');
    if (is_string($databaseUrl) && trim($databaseUrl) !== '') {
        $url = parse_url(trim($databaseUrl));
        if ($url === false
            || !isset($url['scheme'], $url['host'], $url['path'])
            || !in_array(strtolower($url['scheme']), ['mysql', 'mariadb'], true)
            || trim($url['path'], '/') === '') {
            throw new RuntimeException('DATABASE_URL must be a valid MySQL/MariaDB connection URL.');
        }

        $config = array_merge($config, [
            'host' => $url['host'],
            'port' => isset($url['port']) ? (string) $url['port'] : '3306',
            'name' => rawurldecode(trim($url['path'], '/')),
            'user' => isset($url['user']) ? rawurldecode($url['user']) : $config['user'],
            'pass' => isset($url['pass']) ? rawurldecode($url['pass']) : $config['pass'],
        ]);
    }

    $environmentVariables = [
        'host' => ['DB_HOST'],
        'port' => ['DB_PORT'],
        'name' => ['DB_NAME', 'DB_DATABASE'],
        'user' => ['DB_USER', 'DB_USERNAME'],
        'pass' => ['DB_PASS', 'DB_PASSWORD'],
    ];
    foreach ($environmentVariables as $key => $names) {
        foreach ($names as $name) {
            $value = getenv($name);
            if ($value !== false && $value !== '') {
                $config[$key] = (string) $value;
                break;
            }
        }
    }

    $connection = getenv('DB_CONNECTION');
    if ($connection !== false
        && $connection !== ''
        && !in_array(strtolower((string) $connection), ['mysql', 'mariadb'], true)) {
        throw new RuntimeException('DB_CONNECTION must be mysql or mariadb.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['name']
    );

    try {
        $pdo = new PDO($dsn, $config['user'], $config['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_PERSISTENT => false,
        ]);

        // Refuerza el modo estricto cuando el servidor lo permite.
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $exception) {
        $detalle = $exception->getMessage();
        error_log('DB connection error: ' . $detalle);

        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
        }

        // El detalle técnico solo se muestra en desarrollo. En producción se
        // oculta al público y queda en el registro del servidor.
        $mostrarDetalle = APP_ENV === 'development';
        $safeDetalle = htmlspecialchars($detalle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Pista segura según el tipo de error: no revela host, usuario ni ruta.
        $pista = '';
        if (stripos($detalle, 'Unknown database') !== false
            || stripos($detalle, '[1049]') !== false) {
            $pista = 'La base de datos indicada no existe en el servidor. Revise el nombre exacto en el panel del hosting.';
        } elseif (stripos($detalle, 'Access denied') !== false
            || stripos($detalle, '[1045]') !== false
            || stripos($detalle, '[2054]') !== false
            || stripos($detalle, 'authentication method') !== false) {
            $pista = 'El servidor rechazó el usuario o la contraseña. Cópielos de nuevo desde el panel del hosting.';
        } elseif (stripos($detalle, 'getaddrinfo') !== false
            || stripos($detalle, 'php_network_getaddresses') !== false
            || stripos($detalle, '[2002]') !== false
            || stripos($detalle, '[2005]') !== false
            || stripos($detalle, 'Connection refused') !== false
            || stripos($detalle, 'No connection could be made') !== false
            || stripos($detalle, 'No such host') !== false
            || stripos($detalle, 'timed out') !== false
            || stripos($detalle, 'No route to host') !== false) {
            $pista = 'No se pudo contactar con el servidor de base de datos. Revise el host y el puerto.';
        }

        echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Base de datos sin configurar</title>'
            . '<style>body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f4f0e8;'
            . 'color:#1d2b28;margin:0;padding:2rem 1rem}main{max-width:44rem;margin:0 auto;background:#fff;'
            . 'padding:2rem;border-radius:1rem;box-shadow:0 10px 30px #0001}h1{color:#8a2b1f;margin-top:0}'
            . 'code{background:#f1eee6;padding:.1rem .3rem;border-radius:4px;word-break:break-word}'
            . 'li{margin:.4rem 0;line-height:1.5}a{color:#1f6f5c;font-weight:700}</style></head><body><main>'
            . '<h1>La base de datos no está configurada</h1>'
            . '<p>La página se ejecuta, pero no pudo conectar con MySQL/MariaDB. '
            . 'Revise estos puntos en orden:</p>'
            . '<ol>'
            . '<li>Cree <code>config/db.local.php</code> a partir de <code>config/db.local.example.php</code> '
            . 'con el host, el nombre de la base, el usuario y la contraseña del panel del hosting.</li>'
            . '<li>Compruebe que esa base existe en el panel. Si el nombre no coincide, el servidor la rechaza.</li>'
            . '<li>Importe el esquema en phpMyAdmin:'
            . '<ul>'
            . '<li>Base <strong>vacía o nueva</strong>: <code>sql-instalacion-completa.sql</code>.</li>'
            . '<li>Base que <strong>ya tiene datos</strong> (clientes, contratos o pagos): '
            . '<code>sql/instalar-o-actualizar.sql</code>. <strong>No</strong> importe '
            . '<code>sql-instalacion-completa.sql</code>: borra las 13 tablas y pierde la información.</li>'
            . '</ul></li>'
            . '</ol>';

        if ($pista !== '') {
            echo '<p><strong>Posible causa:</strong> ' . htmlspecialchars($pista, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        }


        if ($mostrarDetalle) {
            echo '<p><strong>Detalle técnico:</strong> <code>' . $safeDetalle . '</code></p>';
        } else {
            echo '<p>Contacte al administrador del sistema.</p>';
        }

        echo '</main></body></html>';
        exit;
    }

    return $pdo;
}
