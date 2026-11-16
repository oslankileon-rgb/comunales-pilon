<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_roles(['CLIENTE', 'ADMIN']);
$paymentId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

if (!$paymentId) {
    abort_request(404, 'El comprobante solicitado no existe.');
}

$statement = db()->prepare(
    'SELECT id, usuario_id, comprobante_path FROM pagos WHERE id = :id LIMIT 1'
);
$statement->execute([':id' => $paymentId]);
$payment = $statement->fetch();

$mayView = $payment && ($user['rol'] === 'ADMIN' || (int) $payment['usuario_id'] === (int) $user['id']);

if (!$mayView || empty($payment['comprobante_path'])) {
    abort_request(404, 'El comprobante solicitado no existe.');
}

$base = realpath(COMPROBANTES_PATH);
$file = realpath(COMPROBANTES_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $payment['comprobante_path']));

if ($base === false || $file === false || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
    abort_request(404, 'El archivo del comprobante no está disponible.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file) ?: 'application/octet-stream';
$allowed = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!in_array($mime, $allowed, true)) {
    abort_request(404, 'El archivo del comprobante no es válido.');
}

$extension = pathinfo($file, PATHINFO_EXTENSION);
$downloadName = 'comprobante-' . (int) $payment['id'] . '.' . preg_replace('/[^a-z0-9]/i', '', $extension);

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($file));
header('Content-Disposition: inline; filename="' . $downloadName . '"');
header('Content-Security-Policy: sandbox');
header('Cache-Control: private, no-store');
readfile($file);
exit;
