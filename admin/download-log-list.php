<?php
declare(strict_types=1);

require_once __DIR__ . '/../download-auth-lib.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    downloadAuthJson([
        'ok' => false,
        'message' => 'Nur GET erlaubt.'
    ], 405);
    exit;
}

$consentLog = downloadAuthReadJsonFile(__DIR__ . '/../content/download-consent-log.json');
$downloadLog = downloadAuthReadJsonFile(__DIR__ . '/../content/download-log.json');
$pending = downloadAuthLoadPendingConsents();

$normalizeRows = static function (array $rows): array {
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $out[] = [
            'timestamp' => isset($row['timestamp']) && is_string($row['timestamp']) ? $row['timestamp'] : '',
            'email' => isset($row['email']) && is_string($row['email']) ? $row['email'] : '',
            'filename' => isset($row['filename']) && is_string($row['filename']) ? $row['filename'] : '',
            'status' => isset($row['status']) && is_string($row['status']) ? $row['status'] : '',
            'mailSent' => !empty($row['mailSent']),
            'consent' => isset($row['consent']) && is_array($row['consent']) ? $row['consent'] : [],
            'ip' => isset($row['ip']) && is_string($row['ip']) ? $row['ip'] : '',
            'userAgent' => isset($row['userAgent']) && is_string($row['userAgent']) ? $row['userAgent'] : ''
        ];
    }
    return $out;
};

$consentRows = $normalizeRows($consentLog);
$downloadRows = $normalizeRows($downloadLog);
$pendingRows = [];
foreach ($pending as $row) {
    if (!is_array($row)) {
        continue;
    }
    $pendingRows[] = [
        'createdAt' => isset($row['createdAt']) && is_string($row['createdAt']) ? $row['createdAt'] : '',
        'expiresAt' => isset($row['expiresAt']) && is_string($row['expiresAt']) ? $row['expiresAt'] : '',
        'email' => isset($row['email']) && is_string($row['email']) ? $row['email'] : '',
        'filename' => isset($row['filename']) && is_string($row['filename']) ? $row['filename'] : '',
        'attempts' => isset($row['attempts']) && is_numeric($row['attempts']) ? (int) $row['attempts'] : 0,
        'consent' => isset($row['consent']) && is_array($row['consent']) ? $row['consent'] : []
    ];
}

usort($consentRows, static fn(array $a, array $b): int => strcmp((string) ($b['timestamp'] ?? ''), (string) ($a['timestamp'] ?? '')));
usort($downloadRows, static fn(array $a, array $b): int => strcmp((string) ($b['timestamp'] ?? ''), (string) ($a['timestamp'] ?? '')));
usort($pendingRows, static fn(array $a, array $b): int => strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? '')));

downloadAuthJson([
    'ok' => true,
    'summary' => [
        'consentCount' => count($consentRows),
        'downloadCount' => count($downloadRows),
        'pendingCount' => count($pendingRows)
    ],
    'consents' => $consentRows,
    'downloads' => $downloadRows,
    'pending' => $pendingRows
]);
