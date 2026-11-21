<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['admin']);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
if (!validateCsrfToken()) {
    http_response_code(400);
    exit('Invalid form submission.');
}

$filename = $_POST['file'] ?? null;
if (!is_string($filename)
    || !preg_match('/\A(?:backup_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.json\.gz|export_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.csv)\z/', $filename)) {
    setFlashMessage('danger', 'The selected backup file is not available.');
    redirect('backup.php');
}

$backupDir = realpath(__DIR__ . '/backups');
$filePath = realpath(__DIR__ . '/backups/' . $filename);
if ($backupDir === false || $filePath === false
    || strpos($filePath, $backupDir . DIRECTORY_SEPARATOR) !== 0
    || !is_file($filePath) || !unlink($filePath)) {
    setFlashMessage('danger', 'The selected backup file could not be deleted.');
} else {
    setFlashMessage('success', 'Backup file deleted.');
}
redirect('backup.php');
