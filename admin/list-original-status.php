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

$raw = file_get_contents('php://input');
$data = json_decode((string) $raw, true);
$filenames = [];
$projectFilter = null;

if (is_array($data) && isset($data['filenames']) && is_array($data['filenames'])) {
    $filenames = $data['filenames'];
}

if (is_array($data) && isset($data['project']) && is_string($data['project'])) {
    $candidate = strtolower(trim($data['project']));
    $candidate = preg_replace('/[^a-z0-9_-]/', '', $candidate);
    if ($candidate !== '') {
        $projectFilter = $candidate;
    }
}

if (count($filenames) === 0 && $projectFilter !== null) {
    $photosPath = __DIR__ . '/../content/photos.json';
    if (is_file($photosPath)) {
        $loaded = json_decode((string) file_get_contents($photosPath), true);
        if (is_array($loaded)) {
            foreach ($loaded as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rowProject = isset($row['project']) && is_string($row['project']) ? strtolower(trim($row['project'])) : '';
                if ($rowProject !== $projectFilter) {
                    continue;
                }
                if (isset($row['filename']) && is_string($row['filename'])) {
                    $filenames[] = $row['filename'];
                }
            }
        }
    }
}

$expected = [];
foreach ($filenames as $name) {
    if (!is_string($name)) {
        continue;
    }
    $safe = basename(trim($name));
    if ($safe === '' || !downloadAuthIsAllowedImageFilename($safe)) {
        continue;
    }
    $expected[$safe] = true;
}

$expectedList = array_keys($expected);
sort($expectedList, SORT_NATURAL | SORT_FLAG_CASE);

$present = [];
$missing = [];
foreach ($expectedList as $filename) {
    if (downloadAuthResolvePrivateDownloadTarget($filename) !== null) {
        $present[] = $filename;
    } else {
        $missing[] = $filename;
    }
}

$privateDir = downloadAuthGetPrivateImagesDir();
$allPrivateFiles = [];
if (is_dir($privateDir)) {
    $entries = scandir($privateDir);
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (downloadAuthIsAllowedImageFilename($entry)) {
                $allPrivateFiles[] = $entry;
            }
        }
    }
}

sort($allPrivateFiles, SORT_NATURAL | SORT_FLAG_CASE);

downloadAuthJson([
    'ok' => true,
    'privateDir' => $privateDir,
    'expectedCount' => count($expectedList),
    'presentCount' => count($present),
    'missingCount' => count($missing),
    'present' => $present,
    'missing' => $missing,
    'allPrivateFiles' => $allPrivateFiles
]);
