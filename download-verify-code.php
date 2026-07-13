<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/download-auth-lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Nur POST erlaubt.'
    ], 405);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode((string) $raw, true);
if (!is_array($data)) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Ungueltige Anfrage.'
    ], 400);
    exit;
}

$email = isset($data['email']) && is_string($data['email'])
    ? downloadAuthNormalizeEmail($data['email'])
    : '';
$filename = isset($data['filename']) && is_string($data['filename'])
    ? basename(trim($data['filename']))
    : '';
$code = isset($data['code']) && is_string($data['code'])
    ? trim($data['code'])
    : '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !downloadAuthIsAllowedImageFilename($filename) || $code === '') {
    downloadAuthJson([
        'ok' => false,
        'authorized' => false,
        'message' => 'Eingaben ungueltig.'
    ], 400);
    exit;
}

$pending = downloadAuthLoadPendingConsents();
$matchedIndex = -1;
for ($i = 0; $i < count($pending); $i++) {
    $row = $pending[$i];
    if (!is_array($row)) {
        continue;
    }

    $rowEmail = isset($row['email']) && is_string($row['email'])
        ? downloadAuthNormalizeEmail($row['email'])
        : '';
    $rowFilename = isset($row['filename']) && is_string($row['filename'])
        ? basename(trim($row['filename']))
        : '';

    if ($rowEmail === $email && $rowFilename === $filename) {
        $matchedIndex = $i;
        break;
    }
}

if ($matchedIndex < 0) {
    downloadAuthJson([
        'ok' => false,
        'authorized' => false,
        'message' => 'Kein gueltiger Code gefunden oder abgelaufen.'
    ], 404);
    exit;
}

$entry = $pending[$matchedIndex];
$attempts = isset($entry['attempts']) && is_numeric($entry['attempts']) ? (int) $entry['attempts'] : 0;
if ($attempts >= 5) {
    unset($pending[$matchedIndex]);
    downloadAuthSavePendingConsents(array_values($pending));
    downloadAuthJson([
        'ok' => false,
        'authorized' => false,
        'message' => 'Zu viele Fehlversuche. Bitte neuen Code anfordern.'
    ], 429);
    exit;
}

$codeHash = isset($entry['codeHash']) && is_string($entry['codeHash']) ? $entry['codeHash'] : '';
if ($codeHash === '' || !password_verify($code, $codeHash)) {
    $entry['attempts'] = $attempts + 1;
    $pending[$matchedIndex] = $entry;
    downloadAuthSavePendingConsents(array_values($pending));

    downloadAuthJson([
        'ok' => false,
        'authorized' => false,
        'message' => 'Code ist nicht korrekt.'
    ], 401);
    exit;
}

unset($pending[$matchedIndex]);
downloadAuthSavePendingConsents(array_values($pending));

session_regenerate_id(true);
$_SESSION['download_authorized'] = true;
$_SESSION['download_authorized_email'] = $email;
$_SESSION['download_authorized_at'] = gmdate('c');

$downloadLogEntry = [
    'timestamp' => gmdate('c'),
    'email' => $email,
    'filename' => $filename,
    'consent' => isset($entry['consent']) && is_array($entry['consent']) ? $entry['consent'] : [],
    'ip' => downloadAuthClientIp(),
    'userAgent' => downloadAuthClientAgent(),
    'status' => 'authorized'
];

downloadAuthAppendJsonLog(DOWNLOAD_AUTH_DOWNLOAD_LOG_FILE, $downloadLogEntry);

downloadAuthJson([
    'ok' => true,
    'authorized' => true,
    'message' => 'Code verifiziert.'
]);
