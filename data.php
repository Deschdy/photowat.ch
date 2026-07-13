<?php
declare(strict_types=1);

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$configPath = __DIR__ . '/content/site-config.json';
$photosPath = __DIR__ . '/content/photos.json';

$config = [
    'activeProject' => 'jodlerfest',
    'projects' => [
        'jodlerfest' => [
            'label' => 'Jodlerfest',
            'pageTitle' => 'Eidgenoessisches Jodlerfest Basel',
            'headerTitle' => 'Eidgenoessisches Jodlerfest Basel 2026',
            'headerSubtitle' => 'Eine interaktive Tag-Wolke'
        ]
    ]
];

if (is_file($configPath)) {
    $raw = file_get_contents($configPath);
    $loaded = json_decode((string) $raw, true);
    if (is_array($loaded)) {
        $config = array_replace_recursive($config, $loaded);
    }
}

$activeProject = isset($config['activeProject']) && is_string($config['activeProject'])
    ? trim($config['activeProject'])
    : 'jodlerfest';
if ($activeProject === '' || !isset($config['projects'][$activeProject])) {
    $projectKeys = array_keys((array) ($config['projects'] ?? []));
    $activeProject = count($projectKeys) > 0 ? (string) $projectKeys[0] : 'jodlerfest';
}

$photos = [];
if (is_file($photosPath)) {
    $rawPhotos = file_get_contents($photosPath);
    $loadedPhotos = json_decode((string) $rawPhotos, true);
    if (is_array($loadedPhotos)) {
        $photos = $loadedPhotos;
    }
}

$images = [];
foreach ($photos as $row) {
    if (!is_array($row)) {
        continue;
    }

    $project = isset($row['project']) && is_string($row['project']) ? trim($row['project']) : $activeProject;
    if ($project !== $activeProject) {
        continue;
    }

    if (!isset($row['id'], $row['title'], $row['filename']) || !is_scalar($row['id']) || !is_string($row['title']) || !is_string($row['filename'])) {
        continue;
    }

    $tags = [];
    if (isset($row['tags']) && is_array($row['tags'])) {
        foreach ($row['tags'] as $tag) {
            if (is_string($tag) && trim($tag) !== '') {
                $tags[] = trim(mb_strtolower($tag));
            }
        }
    }

    $images[] = [
        'id' => (int) $row['id'],
        'title' => $row['title'],
        'filename' => $row['filename'],
        'description' => isset($row['description']) && is_string($row['description']) ? $row['description'] : '',
        'tags' => $tags,
        'day' => isset($row['day']) && is_string($row['day']) ? $row['day'] : '',
        'created' => isset($row['created']) && is_string($row['created']) ? $row['created'] : ''
    ];
}

usort($images, static function (array $a, array $b): int {
    return ($a['id'] <=> $b['id']);
});

$allTags = [];
$days = [];
foreach ($images as $img) {
    foreach ((array) $img['tags'] as $tag) {
        $allTags[$tag] = true;
    }
    $day = trim((string) $img['day']);
    if ($day !== '') {
        $days[$day] = true;
    }
}

$allTagsList = array_keys($allTags);
sort($allTagsList, SORT_NATURAL | SORT_FLAG_CASE);
$daysList = array_keys($days);

$categories = [];
foreach ($allTagsList as $tag) {
    $categories[] = mb_convert_case($tag, MB_CASE_TITLE, 'UTF-8');
    if (count($categories) >= 10) {
        break;
    }
}
if (count($categories) === 0) {
    $categories = ['Fotos'];
}

$siteConfig = [
    'activeProject' => $activeProject,
    'project' => $config['projects'][$activeProject] ?? [],
    'projects' => $config['projects'] ?? []
];

echo 'window.siteConfig = ' . json_encode($siteConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';' . "\n";
echo 'const images = ' . json_encode($images, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';' . "\n";
echo 'const allTags = ' . json_encode($allTagsList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';' . "\n";
echo 'const days = ' . json_encode($daysList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';' . "\n";
echo 'const categories = ' . json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';' . "\n";
