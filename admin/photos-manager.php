<?php
declare(strict_types=1);

require_once __DIR__ . '/../download-auth-lib.php';

header('Content-Type: application/json; charset=utf-8');

$photosPath = __DIR__ . '/../content/photos.json';

$loadPhotos = static function () use ($photosPath): array {
    if (!is_file($photosPath)) {
        return [];
    }
    $loaded = json_decode((string) file_get_contents($photosPath), true);
    return is_array($loaded) ? $loaded : [];
};

$savePhotos = static function (array $photos) use ($photosPath): bool {
    $json = json_encode($photos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return false;
    }
    return file_put_contents($photosPath, $json . "\n", LOCK_EX) !== false;
};

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $project = isset($_GET['project']) && is_string($_GET['project']) ? strtolower(trim($_GET['project'])) : '';
    $project = preg_replace('/[^a-z0-9_-]/', '', $project);

    $photos = $loadPhotos();
    $result = [];
    foreach ($photos as $row) {
        if (!is_array($row)) {
            continue;
        }
        $rowProject = isset($row['project']) && is_string($row['project'])
            ? strtolower(trim($row['project']))
            : ($project !== '' ? $project : 'jodlerfest');
        if ($project !== '' && $rowProject !== $project) {
            continue;
        }

        $result[] = [
            'id' => (int) ($row['id'] ?? 0),
            'project' => $rowProject,
            'title' => (string) ($row['title'] ?? ''),
            'filename' => (string) ($row['filename'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'tags' => isset($row['tags']) && is_array($row['tags']) ? array_values($row['tags']) : [],
            'day' => (string) ($row['day'] ?? ''),
            'created' => (string) ($row['created'] ?? '')
        ];
    }

    usort($result, static fn(array $a, array $b): int => (($a['id'] ?? 0) <=> ($b['id'] ?? 0)));
    echo json_encode(['ok' => true, 'photos' => $result], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Nur GET oder POST erlaubt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = isset($_GET['action']) && is_string($_GET['action']) ? strtolower(trim($_GET['action'])) : '';
if ($action === 'delete') {
    $rawBody = (string) file_get_contents('php://input');
    $jsonBody = json_decode($rawBody, true);
    $photoId = 0;
    $projectKey = '';

    if (is_array($jsonBody)) {
        $photoId = isset($jsonBody['photoId']) ? (int) $jsonBody['photoId'] : 0;
        $projectKey = isset($jsonBody['projectKey']) && is_string($jsonBody['projectKey'])
            ? strtolower(trim($jsonBody['projectKey']))
            : '';
    }

    if ($photoId <= 0) {
        $photoId = isset($_POST['photoId']) ? (int) $_POST['photoId'] : 0;
    }
    if ($projectKey === '') {
        $projectKey = isset($_POST['projectKey']) && is_string($_POST['projectKey'])
            ? strtolower(trim((string) $_POST['projectKey']))
            : '';
    }

    $projectKey = preg_replace('/[^a-z0-9_-]/', '', $projectKey);
    if ($photoId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'photoId ist erforderlich.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $photos = $loadPhotos();
    $index = -1;
    for ($i = 0; $i < count($photos); $i++) {
        if (!is_array($photos[$i])) {
            continue;
        }
        $rowId = (int) ($photos[$i]['id'] ?? 0);
        $rowProject = isset($photos[$i]['project']) && is_string($photos[$i]['project'])
            ? strtolower(trim($photos[$i]['project']))
            : ($projectKey !== '' ? $projectKey : 'jodlerfest');
        if ($rowId !== $photoId) {
            continue;
        }
        if ($projectKey !== '' && $rowProject !== $projectKey) {
            continue;
        }
        $index = $i;
        break;
    }

    if ($index < 0) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Foto nicht gefunden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $row = $photos[$index];
    $filename = isset($row['filename']) && is_string($row['filename']) ? basename($row['filename']) : '';
    $removedPublic = false;
    $removedPrivate = false;

    if ($filename !== '') {
        $publicPath = downloadAuthGetPublicImagesDir() . DIRECTORY_SEPARATOR . $filename;
        if (is_file($publicPath)) {
            $removedPublic = @unlink($publicPath);
        }

        $base = pathinfo($filename, PATHINFO_FILENAME);
        $privateCandidate = downloadAuthBuildPrivateImagePath($base . '.jpg');
        if ($privateCandidate !== null && is_file($privateCandidate)) {
            $removedPrivate = @unlink($privateCandidate);
        }
    }

    array_splice($photos, $index, 1);
    if (!$savePhotos($photos)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Eintrag konnte nicht entfernt werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'message' => 'Foto geloescht.',
        'removedPublicFile' => $removedPublic,
        'removedPrivateFile' => $removedPrivate
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$title = isset($_POST['title']) ? trim((string) $_POST['title']) : '';
$description = isset($_POST['description']) ? trim((string) $_POST['description']) : '';
$day = isset($_POST['day']) ? trim((string) $_POST['day']) : '';
$tagsRaw = isset($_POST['tags']) ? (string) $_POST['tags'] : '';
$project = isset($_POST['project']) ? strtolower(trim((string) $_POST['project'])) : 'jodlerfest';
$project = preg_replace('/[^a-z0-9_-]/', '', $project);

if ($id <= 0 || $title === '' || $project === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'ID, Titel und Projekt sind erforderlich.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$photos = $loadPhotos();
$index = -1;
for ($i = 0; $i < count($photos); $i++) {
    if (is_array($photos[$i]) && (int) ($photos[$i]['id'] ?? 0) === $id) {
        $index = $i;
        break;
    }
}

if ($index < 0) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'Foto nicht gefunden.'], JSON_UNESCAPED_UNICODE);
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

$row = $photos[$index];
$filename = isset($row['filename']) && is_string($row['filename']) ? $row['filename'] : '';

if (!downloadAuthEnsurePrivateImagesDir() || !downloadAuthEnsurePublicImagesDir()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Bildordner konnten nicht vorbereitet werden.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$updatedImage = false;
if (isset($_FILES['photoFile']) && (int) ($_FILES['photoFile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagewebp')) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'JPEG zu WEBP Konvertierung ist auf dem Server nicht verfuegbar (GD fehlt).'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $file = $_FILES['photoFile'];
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Upload-Fehler: ' . $error], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $incomingName = basename((string) ($file['name'] ?? ''));
    if (!downloadAuthIsAllowedOriginalUploadFilename($incomingName)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Nur JPG/JPEG erlaubt.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $base = pathinfo($filename !== '' ? $filename : $incomingName, PATHINFO_FILENAME);
    $base = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $base);
    if ($base === '') {
        $base = 'photo_' . date('Ymd_His');
    }

    $privateFilename = $base . '.jpg';
    $privatePath = downloadAuthBuildPrivateImagePath($privateFilename);
    $webFilename = $base . '.webp';
    $webPath = downloadAuthGetPublicImagesDir() . DIRECTORY_SEPARATOR . $webFilename;

    if ($privatePath === null || !move_uploaded_file((string) $file['tmp_name'], $privatePath)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Original konnte nicht gespeichert werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!downloadAuthConvertJpegToWebp($privatePath, $webPath, 82)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'WEBP-Konvertierung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $filename = $webFilename;
    $updatedImage = true;
}

$photos[$index]['project'] = $project;
$photos[$index]['title'] = $title;
$photos[$index]['filename'] = $filename;
$photos[$index]['description'] = $description;
$photos[$index]['tags'] = $tagsList;
$photos[$index]['day'] = $day;

if (!$savePhotos($photos)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Eintrag konnte nicht gespeichert werden.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'message' => $updatedImage ? 'Foto und Bilddatei wurden aktualisiert.' : 'Foto-Metadaten wurden aktualisiert.',
    'photo' => $photos[$index]
], JSON_UNESCAPED_UNICODE);
