<?php
declare(strict_types=1);

require_once __DIR__ . '/../download-auth-lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Nur POST ist erlaubt.'
    ], 405);
    exit;
}

if (!downloadAuthEnsurePrivateImagesDir()) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Geschuetzter Ordner konnte nicht erstellt werden.'
    ], 500);
    exit;
}

if (!downloadAuthEnsurePublicImagesDir()) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Web-Bildordner konnte nicht erstellt werden.'
    ], 500);
    exit;
}

if (!function_exists('imagecreatefromjpeg') || !function_exists('imagewebp')) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'JPEG zu WEBP Konvertierung ist auf dem Server nicht verfuegbar (GD fehlt).'
    ], 500);
    exit;
}

if (!isset($_FILES['originalFiles'])) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Keine Dateien empfangen.'
    ], 400);
    exit;
}

$files = $_FILES['originalFiles'];
$names = is_array($files['name'] ?? null) ? $files['name'] : [($files['name'] ?? '')];
$tmpNames = is_array($files['tmp_name'] ?? null) ? $files['tmp_name'] : [($files['tmp_name'] ?? '')];
$errors = is_array($files['error'] ?? null) ? $files['error'] : [($files['error'] ?? UPLOAD_ERR_NO_FILE)];

$uploaded = [];
$generatedWebp = [];
$failed = [];

for ($i = 0; $i < count($names); $i++) {
    $originalName = (string) ($names[$i] ?? '');
    $tmpName = (string) ($tmpNames[$i] ?? '');
    $errorCode = (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE);

    if ($errorCode !== UPLOAD_ERR_OK) {
        if ($errorCode !== UPLOAD_ERR_NO_FILE) {
            $failed[] = ['file' => $originalName, 'reason' => 'Upload-Fehler ' . $errorCode];
        }
        continue;
    }

    $safeName = basename($originalName);
    if (!downloadAuthIsAllowedOriginalUploadFilename($safeName)) {
        $failed[] = ['file' => $originalName, 'reason' => 'Nur JPG/JPEG als Original erlaubt'];
        continue;
    }

    $target = downloadAuthBuildPrivateImagePath($safeName);
    if ($target === null) {
        $failed[] = ['file' => $originalName, 'reason' => 'Ungueltiger Dateiname'];
        continue;
    }

    if (!move_uploaded_file($tmpName, $target)) {
        $failed[] = ['file' => $originalName, 'reason' => 'Konnte Datei nicht speichern'];
        continue;
    }

    $webpTarget = downloadAuthBuildWebpPathFromOriginalFilename($safeName);
    if ($webpTarget === null || !downloadAuthConvertJpegToWebp($target, $webpTarget, 82)) {
        $failed[] = ['file' => $originalName, 'reason' => 'WEBP Konvertierung fehlgeschlagen'];
        continue;
    }

    $uploaded[] = $safeName;
    $generatedWebp[] = basename($webpTarget);
}

if (count($uploaded) === 0) {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Keine Datei vollstaendig verarbeitet.',
        'uploaded' => $uploaded,
        'generatedWebp' => $generatedWebp,
        'failed' => $failed
    ], 400);
    exit;
}

downloadAuthJson([
    'ok' => true,
    'message' => count($uploaded) . ' Datei(en) verarbeitet (Original + WEBP).',
    'privateDir' => downloadAuthGetPrivateImagesDir(),
    'publicDir' => downloadAuthGetPublicImagesDir(),
    'uploaded' => $uploaded,
    'generatedWebp' => $generatedWebp,
    'failed' => $failed
]);
