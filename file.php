<?php
require_once 'config.php';
require_once 'database.php';

$db = new Database();
$noteId = isset($_GET['id']) ? (string)$_GET['id'] : '';
$fileId = isset($_GET['file']) ? (string)$_GET['file'] : '';
$token = isset($_GET['token']) ? (string)$_GET['token'] : '';

if ($noteId === '' || $fileId === '' || $token === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad request';
    exit;
}

$file = $db->getFile($noteId, $fileId, $token);
$db->close();

if (!$file) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'File not found or expired';
    exit;
}

$filename = sanitizeFileName($file['filename']);
$asciiName = preg_replace('/[^\x20-\x7E]/', '_', $filename);
$asciiName = str_replace(['"', '\\'], '_', $asciiName);

header('Content-Type: application/octet-stream');
header('Content-Length: ' . strlen($file['data']));
header('Content-Disposition: attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

echo $file['data'];
