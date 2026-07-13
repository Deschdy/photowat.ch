<?php
declare(strict_types=1);

require_once __DIR__ . '/../download-auth-lib.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Nur POST ist erlaubt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!downloadAuthEnsurePrivateImagesDir() || !downloadAuthEnsurePublicImagesDir()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Bildordner konnten nicht vorbereitet werden.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!function_exists('imagecreatefromjpeg') || !function_exists('imagewebp')) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'JPEG zu WEBP Konvertierung ist auf dem Server nicht verfuegbar (GD fehlt).'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_FILES['photoFile'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Bilddatei fehlt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$file = $_FILES['photoFile'];
$error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
if ($error !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Upload-Fehler: ' . $error], JSON_UNESCAPED_UNICODE);
    exit;
}

$originalName = basename((string) ($file['name'] ?? ''));
if (!downloadAuthIsAllowedOriginalUploadFilename($originalName)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Nur JPG/JPEG erlaubt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$title = isset($_POST['title']) ? trim((string) $_POST['title']) : '';
$description = isset($_POST['description']) ? trim((string) $_POST['description']) : '';
$day = isset($_POST['day']) ? trim((string) $_POST['day']) : '';
$tagsRaw = isset($_POST['tags']) ? (string) $_POST['tags'] : '';
$project = isset($_POST['project']) ? strtolower(trim((string) $_POST['project'])) : 'jodlerfest';
$project = preg_replace('/[^a-z0-9_-]/', '', $project);

if ($title === '' || $project === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Titel und Projekt sind erforderlich.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$tags = [];
foreach (explode(',', $tagsRaw) as $tag) {
    $clean = trim(mb_strtolower($tag));
    if ($clean !== '') {
        $tags[$clean] = true;
    }
}
$tagsList = array_keys($tags);

$base = pathinfo($originalName, PATHINFO_FILENAME);
$base = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $base);
if ($base === '') {
    $base = 'photo_' . date('Ymd_His');
}

$privateFilename = $base . '.jpg';
$privatePath = downloadAuthBuildPrivateImagePath($privateFilename);
if ($privatePath === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Dateiname ungueltig.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (file_exists($privatePath)) {
    $privateFilename = $base . '_' . date('Ymd_His') . '.jpg';
    $privatePath = downloadAuthBuildPrivateImagePath($privateFilename);
}

if ($privatePath === null || !move_uploaded_file((string) $file['tmp_name'], $privatePath)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Original konnte nicht gespeichert werden.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$webFilename = preg_replace('/\.jpe?g$/i', '.webp', $privateFilename);
$webPath = downloadAuthGetPublicImagesDir() . DIRECTORY_SEPARATOR . $webFilename;
if (!downloadAuthConvertJpegToWebp($privatePath, $webPath, 82)) {
    @unlink($privatePath);
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'WEBP-Konvertierung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$photosPath = __DIR__ . '/../content/photos.json';
$photos = [];
if (is_file($photosPath)) {
    $loaded = json_decode((string) file_get_contents($photosPath), true);
    if (is_array($loaded)) {
        $photos = $loaded;
    }
}

$maxId = 0;
foreach ($photos as $row) {
    if (is_array($row) && isset($row['id'])) {
        $maxId = max($maxId, (int) $row['id']);
    }
}

$newEntry = [
    'id' => $maxId + 1,
    'project' => $project,
    'title' => $title,
    'filename' => $webFilename,
    'description' => $description,
    'tags' => $tagsList,
    'day' => $day,
    'created' => date('Y-m-d')
];

$existingIndex = -1;
for ($i = 0; $i < count($photos); $i++) {
    if (!is_array($photos[$i])) {
        continue;
    }
    $rowProject = isset($photos[$i]['project']) && is_string($photos[$i]['project'])
        ? strtolower(trim((string) $photos[$i]['project']))
        : 'jodlerfest';
    $rowFilename = isset($photos[$i]['filename']) && is_string($photos[$i]['filename'])
        ? trim((string) $photos[$i]['filename'])
        : '';

    if ($rowProject === $project && $rowFilename !== '' && strcasecmp($rowFilename, $webFilename) === 0) {
        $existingIndex = $i;
        break;
    }
}

if ($existingIndex >= 0) {
    $photos[$existingIndex]['project'] = $project;
    $photos[$existingIndex]['title'] = $title;
    $photos[$existingIndex]['description'] = $description;
    $photos[$existingIndex]['tags'] = $tagsList;
    $photos[$existingIndex]['day'] = $day;
    $photos[$existingIndex]['filename'] = $webFilename;
    $newEntry = $photos[$existingIndex];
} else {
    $photos[] = $newEntry;
}
$json = json_encode($photos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if (!is_string($json) || file_put_contents($photosPath, $json . "\n", LOCK_EX) === false) {
    @unlink($privatePath);
    @unlink($webPath);
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Metadaten konnten nicht gespeichert werden.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'message' => 'Foto erfolgreich angelegt (Original + WEBP + Metadaten).',
    'photo' => $newEntry,
    'privateFilename' => $privateFilename,
    'webFilename' => $webFilename
], JSON_UNESCAPED_UNICODE);
