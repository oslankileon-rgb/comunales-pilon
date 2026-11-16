<?php
declare(strict_types=1);

require_once APP_ROOT . '/config/config.php';

/** Escapa cualquier valor para salida HTML. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Construye una URL interna respetando la subcarpeta de instalación. */
function url(string $path = ''): string
{
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    $path = '/' . ltrim($path, '/');
    if ($path === '/') {
        return BASE_URL . '/';
    }

    return BASE_URL . $path;
}

/** Alias semántico para recursos estáticos. */
function asset(string $path): string
{
    return url($path);
}

/** Redirección interna segura. */
function redirect(string $path, int $status = 302)
{
    header('Location: ' . url($path), true, $status);
    exit;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_get(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
}

function hoy(): string
{
    return date('Y-m-d');
}

function flash(string $type, string $message)
{
    if (!isset($_SESSION['_flashes']) || !is_array($_SESSION['_flashes'])) {
        $_SESSION['_flashes'] = [];
    }

    $_SESSION['_flashes'][] = [
        'type' => in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info',
        'message' => $message,
    ];
}

/** @return array<int, array{type:string,message:string}> */
function flashes(): array
{
    $items = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);

    return is_array($items) ? $items : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['_csrf'] ?? '';
    return is_string($token)
        && $token !== ''
        && !empty($_SESSION['_csrf'])
        && hash_equals((string) $_SESSION['_csrf'], $token);
}

function require_csrf()
{
    if (!verify_csrf()) {
        abort_request(419, 'La sesión del formulario expiró o no es válida. Actualice la página e inténtelo de nuevo.');
    }
}

/** Limpia texto de formularios sin confiar en que el cliente lo haya hecho. */
function clean_text($value, int $maxLength = 255): string
{
    $text = strip_tags((string) $value);
    $text = str_replace("\0", '', $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $maxLength, 'UTF-8');
    }

    return substr($text, 0, $maxLength);
}

function post_text(string $key, int $maxLength = 255): string
{
    return clean_text($_POST[$key] ?? '', $maxLength);
}

function valid_ci(string $ci): bool
{
    return (bool) preg_match('/^\d{11}$/', $ci);
}

/** Acepta 5XXXXXXX, +535XXXXXXX o 535XXXXXXX y devuelve 5XXXXXXX. */
function normalize_phone(string $phone)
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';

    if (strlen($digits) === 10 && strpos($digits, '53') === 0) {
        $digits = substr($digits, 2);
    }

    if (strlen($digits) === 8 && $digits[0] === '5') {
        return $digits;
    }

    return null;
}

function phone_tel(string $phone): string
{
    return '+53' . preg_replace('/\D+/', '', $phone);
}

/**
 * Valida latitud/longitud. El mapa está centrado en Pilón, pero se acepta
 * cualquier coordenada válida de Cuba para no bloquear zonas rurales.
 */
function valid_coordinates($lat, $lng): bool
{
    if (!is_numeric($lat) || !is_numeric($lng)) {
        return false;
    }

    $latitude = (float) $lat;
    $longitude = (float) $lng;

    return $latitude >= 19.0 && $latitude <= 24.0
        && $longitude >= -85.5 && $longitude <= -73.0;
}

function password_strength_error(string $password)
{
    if (strlen($password) < 8) {
        return 'La contraseña debe tener al menos 8 caracteres.';
    }

    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'La contraseña debe incluir al menos una letra y un número.';
    }

    return null;
}

function role_label(string $role): string
{
    $labels = [
        'ADMIN' => 'Administración',
        'CAJERO_COMUNALES' => 'Cajero de comunales',
        'CLIENTE' => 'Cliente',
        'COCHERO' => 'Cochero / Chofer',
        'OPERARIO_FUNERARIO' => 'Operario funerario',
    ];

    return $labels[$role] ?? $role;
}

function role_home(string $role): string
{
    $routes = [
        'ADMIN' => '/admin/dashboard.php',
        'CAJERO_COMUNALES' => '/pagos/admin_confirmaciones.php',
        'CLIENTE' => '/cliente/dashboard.php',
        'COCHERO' => '/cochero/hoja_ruta.php',
        'OPERARIO_FUNERARIO' => '/operario/servicios.php',
    ];

    return $routes[$role] ?? '/index.php';
}

/** Nombre del mes en español (1 = enero). */
function month_name($month): string
{
    if ($month === null || $month < 1 || $month > 12) {
        return '—';
    }

    $months = [
        1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    return $months[$month];
}

function contract_type_label(string $type): string
{
    $labels = [
        'RESIDENCIAL' => 'Residencial',
        'COMERCIAL' => 'Comercial',
        'ESTATAL' => 'Estatal',
    ];

    return $labels[$type] ?? $type;
}

function service_type_label(string $type): string
{
    $labels = [
        'FUNERARIO' => 'Servicios funerarios',
        'MANTENIMIENTO_BOVEDA' => 'Mantenimiento de bóveda',
        'MIXTO' => 'Funerario y bóveda',
    ];

    return $labels[$type] ?? $type;
}

function payment_method_label(string $method): string
{
    $labels = [
        'TRANSFERMOVIL' => 'Transfermóvil',
        'ENZONA' => 'EnZona',
        'EFECTIVO' => 'Efectivo',
    ];

    return $labels[$method] ?? $method;
}

function status_label(string $status): string
{
    $labels = [
        'PENDIENTE' => 'Pendiente',
        'ACTIVO' => 'Activo',
        'SUSPENDIDO' => 'Suspendido',
        'CANCELADO' => 'Cancelado',
        'PROGRAMADA' => 'Programada',
        'EN_CURSO' => 'En curso',
        'COMPLETADA' => 'Completada',
        'RECOGIDO' => 'Recogido',
        'SIN_BASURA' => 'Sin basura',
        'INCIDENCIA' => 'Incidencia',
        'SOLICITADO' => 'Solicitado',
        'PAGADO' => 'Pagado',
        'EN_PROCESO' => 'En proceso',
        'FINALIZADO' => 'Finalizado',
        'APROBADO' => 'Aprobado',
        'RECHAZADO' => 'Rechazado',
    ];

    return $labels[$status] ?? $status;
}

function status_badge(string $status): string
{
    $key = strtolower($status);
    return '<span class="badge badge-' . e($key) . '">' . e(status_label($status)) . '</span>';
}

function format_money($amount): string
{
    return number_format((float) $amount, 2, ',', '.') . ' ' . APP_CURRENCY;
}

function format_date($date): string
{
    if (!$date) {
        return '—';
    }

    try {
        $value = new DateTimeImmutable($date);
    } catch (Exception $exception) {
        return '—';
    }

    $months = [
        1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun',
        'jul', 'ago', 'sep', 'oct', 'nov', 'dic',
    ];

    return $value->format('d') . ' ' . $months[(int) $value->format('n')] . ' ' . $value->format('Y');
}

function format_datetime($date): string
{
    if (!$date) {
        return '—';
    }

    try {
        return (new DateTimeImmutable($date))->format('d/m/Y H:i');
    } catch (Exception $exception) {
        return '—';
    }
}

function json_response(array $payload, int $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function abort_request(int $status, string $message)
{
    http_response_code($status);
    $safeMessage = e($message);
    $home = e(url('/'));

    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Error ' . $status . ' · ' . e(APP_NAME) . '</title>'
        . '<link rel="stylesheet" href="' . e(asset('assets/css/app.css')) . '"></head>'
        . '<body class="error-page"><main class="error-card">'
        . '<p class="eyebrow">Error ' . $status . '</p>'
        . '<h1>No se pudo completar la operación</h1>'
        . '<p>' . $safeMessage . '</p>'
        . '<a class="btn btn-primary" href="' . $home . '">Volver al inicio</a>'
        . '</main></body></html>';
    exit;
}

function selected($value, $expected): string
{
    return (string) $value === (string) $expected ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

/** Extrae el tipo y el ID de un destino de pago (contrato:N o servicio:N). */
function parse_payment_target(string $target)
{
    if (!preg_match('/^(contrato|servicio):(\d+)$/', $target, $matches)) {
        return null;
    }

    return [
        'tipo' => $matches[1],
        'id' => (int) $matches[2],
    ];
}

/** Describe el destino de un pago a partir de filas con contrato/zona o servicio. */
function payment_target_description(array $payment): string
{
    if (!empty($payment['contrato_id'])) {
        $zone = $payment['zona'] ?? 'Contrato de desechos';
        return 'Desechos · ' . $zone;
    }

    if (!empty($payment['servicio_funerario_id'])) {
        $deceased = $payment['fallecido_nombre'] ?? 'Servicio funerario';
        return 'Funerario · ' . $deceased;
    }

    return 'Destino no disponible';
}
