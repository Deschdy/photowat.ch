<?php
declare(strict_types=1);

require_once __DIR__ . '/../download-auth-lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$configPath = __DIR__ . '/../content/site-config.json';
$photosPath = __DIR__ . '/../content/photos.json';

$default = [
    'activeProject' => 'jodlerfest',
    'projects' => [
        'jodlerfest' => [
            'label' => 'Jodlerfest',
            'pageTitle' => 'Eidgenoessisches Jodlerfest Basel',
            'headerTitle' => 'Eidgenoessisches Jodlerfest Basel 2026',
            'headerSubtitle' => 'Eine Tradition voller Energie und Musik'
        ]
    ]
];

$loadConfig = static function () use ($configPath, $default): array {
    if (!is_file($configPath)) {
        return $default;
    }
    $raw = file_get_contents($configPath);
    $loaded = json_decode((string) $raw, true);
    if (!is_array($loaded)) {
        return $default;
    }
    return array_replace_recursive($default, $loaded);
};

$saveConfig = static function (array $config) use ($configPath): bool {
    $dir = dirname($configPath);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    $json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return false;
    }
    return file_put_contents($configPath, $json . "\n", LOCK_EX) !== false;
};

$loadPhotos = static function () use ($photosPath): array {
    if (!is_file($photosPath)) {
        return [];
    }
    $raw = file_get_contents($photosPath);
    $loaded = json_decode((string) $raw, true);
    return is_array($loaded) ? $loaded : [];
};

$savePhotos = static function (array $photos) use ($photosPath): bool {
    $json = json_encode($photos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return false;
    }
    return file_put_contents($photosPath, $json . "\n", LOCK_EX) !== false;
};

$deleteProjectFiles = static function (array $rows, string $projectKey): array {
    $publicDir = downloadAuthGetPublicImagesDir();
    $privateDir = downloadAuthGetPrivateImagesDir();
    $deletedPublicFiles = 0;
    $deletedPrivateFiles = 0;

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $filename = isset($row['filename']) && is_string($row['filename']) ? basename(trim($row['filename'])) : '';
        if ($filename === '' || !downloadAuthIsAllowedImageFilename($filename)) {
            continue;
        }

        $publicPath = $publicDir . DIRECTORY_SEPARATOR . $filename;
        if (is_file($publicPath) && @unlink($publicPath)) {
            $deletedPublicFiles++;
        }

        $base = pathinfo($filename, PATHINFO_FILENAME);
        foreach ([$base . '.jpg', $base . '.jpeg'] as $privateName) {
            $privatePath = $privateDir . DIRECTORY_SEPARATOR . $privateName;
            if (is_file($privatePath) && @unlink($privatePath)) {
                $deletedPrivateFiles++;
            }
        }
    }

    return [$deletedPublicFiles, $deletedPrivateFiles];
};

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    echo json_encode(['ok' => true, 'config' => $loadConfig()], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Nur GET oder POST erlaubt.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode((string) $raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$config = $loadConfig();
$action = isset($data['action']) && is_string($data['action']) ? $data['action'] : '';

if ($action === 'saveProject') {
    $projectKey = isset($data['projectKey']) && is_string($data['projectKey']) ? strtolower(trim($data['projectKey'])) : '';
    $projectKey = preg_replace('/[^a-z0-9_-]/', '', $projectKey);

    if ($projectKey === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Projekt-Schluessel fehlt.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $label = isset($data['label']) && is_string($data['label']) ? trim($data['label']) : $projectKey;
    $pageTitle = isset($data['pageTitle']) && is_string($data['pageTitle']) ? trim($data['pageTitle']) : $label;
    $headerTitle = isset($data['headerTitle']) && is_string($data['headerTitle']) ? trim($data['headerTitle']) : $label;
    $headerSubtitle = isset($data['headerSubtitle']) && is_string($data['headerSubtitle']) ? trim($data['headerSubtitle']) : '';

    $config['projects'][$projectKey] = [
        'label' => $label !== '' ? $label : $projectKey,
        'pageTitle' => $pageTitle,
        'headerTitle' => $headerTitle,
        'headerSubtitle' => $headerSubtitle
    ];

    if (isset($data['makeActive']) && (string) $data['makeActive'] === '1') {
        $config['activeProject'] = $projectKey;
    }

    if (!$saveConfig($config)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Konfiguration konnte nicht gespeichert werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => true, 'config' => $config], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'setActiveProject') {
    $projectKey = isset($data['projectKey']) && is_string($data['projectKey']) ? trim($data['projectKey']) : '';
    if ($projectKey === '' || !isset($config['projects'][$projectKey])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Projekt nicht gefunden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $config['activeProject'] = $projectKey;
    if (!$saveConfig($config)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Aktives Projekt konnte nicht gespeichert werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => true, 'config' => $config], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'resetProject') {
    $projectKey = isset($data['projectKey']) && is_string($data['projectKey']) ? strtolower(trim($data['projectKey'])) : '';
    $projectKey = preg_replace('/[^a-z0-9_-]/', '', $projectKey);

    if ($projectKey === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Projekt-Schluessel fehlt.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $photos = $loadPhotos();
    $remaining = [];
    $removedRows = [];

    foreach ($photos as $row) {
        if (!is_array($row)) {
            continue;
        }

        $rowProject = isset($row['project']) && is_string($row['project']) ? strtolower(trim($row['project'])) : '';
        if ($rowProject === $projectKey) {
            $removedRows[] = $row;
            continue;
        }

        $remaining[] = $row;
    }

    [$deletedPublicFiles, $deletedPrivateFiles] = $deleteProjectFiles($removedRows, $projectKey);

    if (isset($config['projects'][$projectKey])) {
        unset($config['projects'][$projectKey]);
    }

    $remainingProjectKeys = array_keys((array) ($config['projects'] ?? []));
    $currentActiveProject = isset($config['activeProject']) && is_string($config['activeProject'])
        ? trim($config['activeProject'])
        : '';

    if ($currentActiveProject === $projectKey || !isset($config['projects'][$currentActiveProject])) {
        $config['activeProject'] = count($remainingProjectKeys) > 0 ? (string) $remainingProjectKeys[0] : '';
    }

    $originalConfig = $loadConfig();

    if (!$saveConfig($config)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Konfiguration konnte nicht aktualisiert werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!$savePhotos($remaining)) {
        $saveConfig($originalConfig);
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Fotos konnten nicht geloescht werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'config' => $config,
        'deletedPhotos' => count($removedRows),
        'deletedPublicFiles' => $deletedPublicFiles,
        'deletedPrivateFiles' => $deletedPrivateFiles
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'message' => 'Ungueltige Aktion.'], JSON_UNESCAPED_UNICODE);
