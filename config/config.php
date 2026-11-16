<?php
declare(strict_types=1);

/**
 * Configuración general de la plataforma.
 *
 * En hosting compartido puede definir las variables de entorno APP_ENV,
 * APP_BASE_URL, APP_TIMEZONE y las credenciales DB_* desde el panel del
 * proveedor. Si no es posible, ajuste los valores por defecto de forma local.
 */

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

if (!defined('APP_NAME')) {
    define('APP_NAME', 'Servicios Comunales de Pilón');
}

if (!defined('APP_ENV')) {
    define('APP_ENV', getenv('APP_ENV') ?: 'production');
}

if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', getenv('APP_TIMEZONE') ?: 'America/Havana');
}

if (!defined('APP_CURRENCY')) {
    define('APP_CURRENCY', 'CUP');
}

date_default_timezone_set(APP_TIMEZONE);

if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}

/*
 * Registro de errores en un archivo que sí podemos leer desde el hosting.
 * Es lo que hace el proyecto Edu_Asistencia con su errores.log: sin esto,
 * un error 500 del servidor no deja rastro visible y es imposible diagnosticar.
 */
$appLogDir = APP_ROOT . DIRECTORY_SEPARATOR . 'storage';
if (@is_dir($appLogDir) && @is_writable($appLogDir)) {
    @ini_set('log_errors', '1');
    @ini_set('error_log', $appLogDir . DIRECTORY_SEPARATOR . 'php-error.log');
}

/*
 * Base URL calculada automáticamente para funcionar tanto en la raíz del
 * dominio como en una subcarpeta (por ejemplo /comunales-pilon).
 */
$configuredBase = getenv('APP_BASE_URL');
if (is_string($configuredBase) && trim($configuredBase) !== '') {
    $baseUrl = rtrim(trim($configuredBase), '/');
} else {
    $baseUrl = '';
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT'])
        ? str_replace('\\', '/', (string) (realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']))
        : '';
    $appRoot = str_replace('\\', '/', (string) (realpath(APP_ROOT) ?: APP_ROOT));

    if ($documentRoot !== '' && strpos($appRoot, $documentRoot) === 0) {
        $baseUrl = rtrim(substr($appRoot, strlen($documentRoot)), '/');
    }
}

if (!defined('BASE_URL')) {
    define('BASE_URL', $baseUrl);
}

if (!defined('STORAGE_PATH')) {
    define('STORAGE_PATH', APP_ROOT . DIRECTORY_SEPARATOR . 'storage');
}

if (!defined('COMPROBANTES_PATH')) {
    define('COMPROBANTES_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'comprobantes');
}

if (!defined('MAX_UPLOAD_BYTES')) {
    define('MAX_UPLOAD_BYTES', 4 * 1024 * 1024);
}

if (!defined('SESSION_NAME')) {
    define('SESSION_NAME', 'COMUNALES_PILON');
}
