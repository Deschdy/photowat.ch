<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/download-auth-lib.php';

if (empty($_SESSION['download_authorized'])) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Download gesperrt. Bitte zuerst Passwort eingeben.';
    exit;
}

$file = $_GET['file'] ?? '';
if (!is_string($file) || $file === '') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Datei fehlt.';
    exit;
}

$filename = basename($file);
if (!downloadAuthIsAllowedImageFilename($filename)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ungueltiger Dateiname.';
    exit;
}

$resolved = downloadAuthResolvePrivateDownloadTarget($filename);
if ($resolved === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Originaldatei nicht gefunden. Bitte im Admin unter "Originale (geschuetzt)" hochladen.';
    exit;
}

$realFilePath = (string) $resolved['path'];
$downloadName = (string) $resolved['downloadName'];

$mime = mime_content_type($realFilePath);
if (!is_string($mime) || $mime === '') {
    $mime = 'application/octet-stream';
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($realFilePath));
header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
header('X-Content-Type-Options: nosniff');
readfile($realFilePath);
