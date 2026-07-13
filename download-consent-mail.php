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
$consent = isset($data['consent']) && is_array($data['consent'])
    ? $data['consent']
    : [];

$requiredConsentKeys = [
    'nonCommercial',
    'noModification',
    'privacyCompliant',
    'photographerCredit',
    'legalAccepted'
];

$consentFlags = [];
foreach ($requiredConsentKeys as $key) {
    $consentFlags[$key] = !empty($consent[$key]);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Bitte gueltige E-Mail angeben.'
    ], 400);
    exit;
}

if (!downloadAuthIsAllowedImageFilename($filename)) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Ungueltiger Dateiname.'
    ], 400);
    exit;
}

foreach ($consentFlags as $accepted) {
    if ($accepted !== true) {
        downloadAuthJson([
            'ok' => false,
            'message' => 'Bitte alle Einwilligungen akzeptieren.'
        ], 400);
        exit;
    }
}

$verificationCode = downloadAuthGenerateVerificationCode();
$codeHash = password_hash($verificationCode, PASSWORD_DEFAULT);
if (!is_string($codeHash) || $codeHash === '') {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Code konnte nicht erzeugt werden.'
    ], 500);
    exit;
}

$pending = downloadAuthLoadPendingConsents();
$nowIso = gmdate('c');
$expiresAt = gmdate('c', time() + 15 * 60);

$filtered = [];
foreach ($pending as $row) {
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
        continue;
    }

    $filtered[] = $row;
}

$pendingEntry = [
    'id' => bin2hex(random_bytes(8)),
    'email' => $email,
    'filename' => $filename,
    'codeHash' => $codeHash,
    'createdAt' => $nowIso,
    'expiresAt' => $expiresAt,
    'attempts' => 0,
    'consent' => $consentFlags,
    'ip' => downloadAuthClientIp(),
    'userAgent' => downloadAuthClientAgent()
];

$filtered[] = $pendingEntry;
if (!downloadAuthSavePendingConsents($filtered)) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Consent-Daten konnten nicht gespeichert werden.'
    ], 500);
    exit;
}

$site = $_SERVER['HTTP_HOST'] ?? 'photowat.ch';
$subject = 'Download-Code fuer Foto-Anfrage';
$message = "Hallo,\n\n";
$message .= "dein Download-Code fuer das Bild {$filename} lautet: {$verificationCode}\n\n";
$message .= "Der Code ist 15 Minuten gueltig.\n";
$message .= "Website: {$site}\n\n";
$message .= "Viele Gruesse\nFotoprojekt";

$headers = [
    'MIME-Version: 1.0',
    'Content-type: text/plain; charset=UTF-8',
    'From: mail@angelikapulfer.ch',
    'Reply-To: mail@angelikapulfer.ch',
    'X-Mailer: PHP/' . phpversion()
];

$mailSent = @mail($email, $subject, $message, implode("\r\n", $headers));

$consentLogEntry = [
    'timestamp' => $nowIso,
    'email' => $email,
    'filename' => $filename,
    'consent' => $consentFlags,
    'mailSent' => (bool) $mailSent,
    'codeExpiresAt' => $expiresAt,
    'ip' => downloadAuthClientIp(),
    'userAgent' => downloadAuthClientAgent()
];
downloadAuthAppendJsonLog(DOWNLOAD_AUTH_CONSENT_LOG_FILE, $consentLogEntry);

if (!$mailSent) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'E-Mail konnte nicht gesendet werden. Bitte spaeter erneut versuchen.'
    ], 502);
    exit;
}

downloadAuthJson([
    'ok' => true,
    'message' => 'Code wurde versendet.'
]);
