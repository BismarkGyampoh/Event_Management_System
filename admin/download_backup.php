<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['admin']);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

$filename = $_GET['file'] ?? null;
if (!is_string($filename)
    || !preg_match('/\A(?:backup_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.json\.gz|export_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.csv)\z/', $filename)) {
    http_response_code(404);
    exit;
}

$backupDir = realpath(__DIR__ . '/backups');
$filePath = realpath(__DIR__ . '/backups/' . $filename);
if ($backupDir === false || $filePath === false
    || strpos($filePath, $backupDir . DIRECTORY_SEPARATOR) !== 0
    || !is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit;
}

$contentType = substr($filename, -4) === '.csv' ? 'text/csv; charset=utf-8' : 'application/gzip';
header('Content-Type: ' . $contentType);
header('Content-Length: ' . filesize($filePath));
header('Content-Disposition: attachment; filename="' . basename($filename) . '"; filename*=UTF-8\'\'' . rawurlencode(basename($filename)));
header('Cache-Control: private, no-store, max-age=0');
readfile($filePath);
