<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$statement = db()->query('SELECT qr_filename FROM configuracion_pagos WHERE id = 1');
$filename = $statement->fetchColumn();

if (!is_string($filename) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $filename)) {
    http_response_code(404);
    exit;
}

$path = STORAGE_PATH . DIRECTORY_SEPARATOR . 'pagos' . DIRECTORY_SEPARATOR . $filename;
if (!is_file($path)) {
    http_response_code(404);
    exit;
}

$mimeTypes = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
header('Content-Type: ' . $mimeTypes[$extension]);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
readfile($path);