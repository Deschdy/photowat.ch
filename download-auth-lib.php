<?php
declare(strict_types=1);

const DOWNLOAD_AUTH_CONFIG_FILE = __DIR__ . '/content/download-auth-config.php';
const DOWNLOAD_AUTH_DEFAULT_PASSWORD = 'jodler2026';
const DOWNLOAD_AUTH_DEFAULT_PRIVATE_IMAGES_DIR = __DIR__ . '/_private-originals';
const DOWNLOAD_AUTH_DEFAULT_PUBLIC_IMAGES_DIR = __DIR__ . '/images';
const DOWNLOAD_AUTH_CONSENT_PENDING_FILE = __DIR__ . '/content/download-consent-pending.json';
const DOWNLOAD_AUTH_CONSENT_LOG_FILE = __DIR__ . '/content/download-consent-log.json';
const DOWNLOAD_AUTH_DOWNLOAD_LOG_FILE = __DIR__ . '/content/download-log.json';

function downloadAuthResolvePrivateImagesDir(string $configuredDir): string
{
    $configuredDir = trim($configuredDir);
    if ($configuredDir === '') {
        return DOWNLOAD_AUTH_DEFAULT_PRIVATE_IMAGES_DIR;
    }

    if (!preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/', $configuredDir)) {
        $configuredDir = __DIR__ . DIRECTORY_SEPARATOR . ltrim($configuredDir, "\\/");
    }

    $configuredDir = rtrim($configuredDir, "\\/");
    $projectRoot = realpath(__DIR__);
    if ($projectRoot === false) {
        return DOWNLOAD_AUTH_DEFAULT_PRIVATE_IMAGES_DIR;
    }

    $resolved = realpath($configuredDir);
    if ($resolved !== false) {
        return strpos($resolved, $projectRoot) === 0
            ? $resolved
            : DOWNLOAD_AUTH_DEFAULT_PRIVATE_IMAGES_DIR;
    }

    $parentResolved = realpath(dirname($configuredDir));
    if ($parentResolved === false || strpos($parentResolved, $projectRoot) !== 0) {
        return DOWNLOAD_AUTH_DEFAULT_PRIVATE_IMAGES_DIR;
    }

    return $configuredDir;
}

function downloadAuthJson(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}

function downloadAuthLoadConfig(): array
{
    $config = [];
    $needsSave = false;

    if (is_file(DOWNLOAD_AUTH_CONFIG_FILE)) {
        $loaded = include DOWNLOAD_AUTH_CONFIG_FILE;
        if (is_array($loaded)) {
            $config = $loaded;
        }
    }

    if (!isset($config['password_hash']) || !is_string($config['password_hash']) || $config['password_hash'] === '') {
        $config['password_hash'] = password_hash(DOWNLOAD_AUTH_DEFAULT_PASSWORD, PASSWORD_DEFAULT);
        $needsSave = true;
    }

    $resolvedPrivateDir = downloadAuthResolvePrivateImagesDir(
        isset($config['private_images_dir']) && is_string($config['private_images_dir'])
            ? $config['private_images_dir']
            : ''
    );
    if (!isset($config['private_images_dir']) || !is_string($config['private_images_dir']) || trim($config['private_images_dir']) !== $resolvedPrivateDir) {
        $config['private_images_dir'] = $resolvedPrivateDir;
        $needsSave = true;
    }

    if (!isset($config['updated_at']) || !is_string($config['updated_at']) || $config['updated_at'] === '') {
        $config['updated_at'] = gmdate('c');
        $needsSave = true;
    }

    if ($needsSave) {
        downloadAuthSaveConfig($config);
    }

    return $config;
}

function downloadAuthSaveConfig(array $config): bool
{
    if (!isset($config['password_hash']) || !is_string($config['password_hash']) || $config['password_hash'] === '') {
        return false;
    }

    $dir = dirname(DOWNLOAD_AUTH_CONFIG_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }

    $export = var_export([
        'password_hash' => $config['password_hash'],
        'private_images_dir' => $config['private_images_dir'] ?? DOWNLOAD_AUTH_DEFAULT_PRIVATE_IMAGES_DIR,
        'updated_at' => $config['updated_at'] ?? gmdate('c')
    ], true);

    $phpContent = "<?php\nreturn " . $export . ";\n";
    $tmpFile = DOWNLOAD_AUTH_CONFIG_FILE . '.tmp';

    if (file_put_contents($tmpFile, $phpContent, LOCK_EX) === false) {
        return false;
    }

    return rename($tmpFile, DOWNLOAD_AUTH_CONFIG_FILE);
}

function downloadAuthVerifyPassword(string $password): bool
{
    $config = downloadAuthLoadConfig();
    return password_verify($password, (string) $config['password_hash']);
}

function downloadAuthSetPassword(string $newPassword): bool
{
    $newPassword = trim($newPassword);
    $len = strlen($newPassword);
    if ($len < 6 || $len > 128) {
        return false;
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    if (!is_string($hash) || $hash === '') {
        return false;
    }

    $config = downloadAuthLoadConfig();
    $config['password_hash'] = $hash;
    $config['updated_at'] = gmdate('c');

    return downloadAuthSaveConfig($config);
}

function downloadAuthIsAllowedImageFilename(string $filename): bool
{
    $filename = trim($filename);
    if ($filename === '' || basename($filename) !== $filename) {
        return false;
    }

    return (bool) preg_match('/\.(jpe?g|png|webp|gif|avif)$/i', $filename);
}

function downloadAuthIsAllowedOriginalUploadFilename(string $filename): bool
{
    $filename = trim($filename);
    if ($filename === '' || basename($filename) !== $filename) {
        return false;
    }

    return (bool) preg_match('/\.(jpe?g)$/i', $filename);
}

function downloadAuthGetPublicImagesDir(): string
{
    return DOWNLOAD_AUTH_DEFAULT_PUBLIC_IMAGES_DIR;
}

function downloadAuthEnsurePublicImagesDir(): bool
{
    $dir = downloadAuthGetPublicImagesDir();
    if (is_dir($dir)) {
        return true;
    }
    return mkdir($dir, 0775, true);
}

function downloadAuthGetPrivateImagesDir(): string
{
    $config = downloadAuthLoadConfig();
    $dir = downloadAuthResolvePrivateImagesDir((string) ($config['private_images_dir'] ?? ''));
    return rtrim($dir, "\\/");
}

function downloadAuthEnsurePrivateImagesDir(): bool
{
    $dir = downloadAuthGetPrivateImagesDir();
    if (is_dir($dir)) {
        return true;
    }
    return mkdir($dir, 0775, true);
}

function downloadAuthBuildPrivateImagePath(string $filename): ?string
{
    if (!downloadAuthIsAllowedImageFilename($filename)) {
        return null;
    }
    return downloadAuthGetPrivateImagesDir() . DIRECTORY_SEPARATOR . basename($filename);
}

function downloadAuthGetExistingPrivateImagePath(string $filename): ?string
{
    $target = downloadAuthBuildPrivateImagePath($filename);
    if ($target === null || !is_file($target)) {
        return null;
    }

    $realFile = realpath($target);
    $realDir = realpath(downloadAuthGetPrivateImagesDir());
    if ($realFile === false || $realDir === false || strpos($realFile, $realDir) !== 0) {
        return null;
    }

    return $realFile;
}

function downloadAuthGetRequestedExtension(string $filename): string
{
    $ext = pathinfo($filename, PATHINFO_EXTENSION);
    return strtolower((string) $ext);
}

function downloadAuthResolvePrivateDownloadTarget(string $requestedFilename): ?array
{
    $safeRequested = basename(trim($requestedFilename));
    if (!downloadAuthIsAllowedImageFilename($safeRequested)) {
        return null;
    }

    $nameWithoutExt = pathinfo($safeRequested, PATHINFO_FILENAME);
    $ext = downloadAuthGetRequestedExtension($safeRequested);

    $candidates = [];
    if ($ext === 'webp') {
      $candidates[] = $nameWithoutExt . '.jpg';
      $candidates[] = $nameWithoutExt . '.jpeg';
    }
    $candidates[] = $safeRequested;

    foreach ($candidates as $candidate) {
        $realPath = downloadAuthGetExistingPrivateImagePath($candidate);
        if ($realPath !== null) {
            return [
                'path' => $realPath,
                'downloadName' => basename($candidate)
            ];
        }
    }

    return null;
}

function downloadAuthBuildWebpPathFromOriginalFilename(string $originalFilename): ?string
{
    if (!downloadAuthIsAllowedOriginalUploadFilename($originalFilename)) {
        return null;
    }

    $base = pathinfo($originalFilename, PATHINFO_FILENAME);
    return downloadAuthGetPublicImagesDir() . DIRECTORY_SEPARATOR . $base . '.webp';
}

function downloadAuthConvertJpegToWebp(string $sourceJpegPath, string $targetWebpPath, int $quality = 82): bool
{
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagewebp')) {
        return false;
    }

    $image = @imagecreatefromjpeg($sourceJpegPath);
    if (!$image) {
        return false;
    }

    $ok = @imagewebp($image, $targetWebpPath, $quality);
    imagedestroy($image);
    return (bool) $ok;
}

function downloadAuthReadJsonFile(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function downloadAuthWriteJsonFile(string $path, array $data): bool
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }

    $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (!is_string($encoded)) {
        return false;
    }

    $tmp = $path . '.tmp';
    if (@file_put_contents($tmp, $encoded . "\n", LOCK_EX) === false) {
        return false;
    }

    return @rename($tmp, $path);
}

function downloadAuthAppendJsonLog(string $path, array $entry): bool
{
    $rows = downloadAuthReadJsonFile($path);
    $rows[] = $entry;
    return downloadAuthWriteJsonFile($path, $rows);
}

function downloadAuthNormalizeEmail(string $email): string
{
    return mb_strtolower(trim($email));
}

function downloadAuthClientIp(): string
{
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    if (!is_string($ip)) {
        return '';
    }
    $parts = explode(',', $ip);
    return trim((string) ($parts[0] ?? ''));
}

function downloadAuthClientAgent(): string
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return is_string($ua) ? trim($ua) : '';
}

function downloadAuthGenerateVerificationCode(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function downloadAuthLoadPendingConsents(): array
{
    $rows = downloadAuthReadJsonFile(DOWNLOAD_AUTH_CONSENT_PENDING_FILE);
    $now = time();
    $valid = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $expiresAt = isset($row['expiresAt']) && is_string($row['expiresAt']) ? strtotime($row['expiresAt']) : false;
        if ($expiresAt === false || $expiresAt < $now) {
            continue;
        }
        $valid[] = $row;
    }

    return $valid;
}

function downloadAuthSavePendingConsents(array $rows): bool
{
    return downloadAuthWriteJsonFile(DOWNLOAD_AUTH_CONSENT_PENDING_FILE, $rows);
}
