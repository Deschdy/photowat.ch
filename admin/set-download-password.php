<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../download-auth-lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Nur POST ist erlaubt.'
    ], 405);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode((string) $raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$currentPassword = isset($data['currentPassword']) && is_string($data['currentPassword'])
    ? $data['currentPassword']
    : '';
$newPassword = isset($data['newPassword']) && is_string($data['newPassword'])
    ? $data['newPassword']
    : '';

if ($currentPassword === '' || $newPassword === '') {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Aktuelles und neues Passwort sind erforderlich.'
    ], 400);
    exit;
}

if (!downloadAuthVerifyPassword($currentPassword)) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Aktuelles Passwort ist nicht korrekt.'
    ], 401);
    exit;
}

if (!downloadAuthSetPassword($newPassword)) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Neues Passwort muss 6 bis 128 Zeichen lang sein.'
    ], 400);
    exit;
}

$_SESSION['download_authorized'] = false;

downloadAuthJson([
    'ok' => true,
    'message' => 'Download-Passwort wurde aktualisiert.'
]);
