<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/download-auth-lib.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET' && $action === 'status') {
    downloadAuthJson([
        'ok' => true,
        'authorized' => !empty($_SESSION['download_authorized'])
    ]);
    exit;
}

if ($method === 'POST' && $action === 'unlock') {
    $raw = file_get_contents('php://input');
    $data = json_decode((string) $raw, true);
    $password = '';

    if (is_array($data) && isset($data['password']) && is_string($data['password'])) {
        $password = $data['password'];
    } elseif (isset($_POST['password']) && is_string($_POST['password'])) {
        $password = $_POST['password'];
    }

    if ($password === '' || !downloadAuthVerifyPassword($password)) {
        $_SESSION['download_authorized'] = false;
        downloadAuthJson([
            'ok' => false,
            'authorized' => false,
            'message' => 'Passwort nicht korrekt.'
        ], 401);
        exit;
    }

    session_regenerate_id(true);
    $_SESSION['download_authorized'] = true;

    downloadAuthJson([
        'ok' => true,
        'authorized' => true
    ]);
    exit;
}

if ($method === 'POST' && $action === 'lock') {
    $_SESSION['download_authorized'] = false;
    downloadAuthJson([
        'ok' => true,
        'authorized' => false
    ]);
    exit;
}

downloadAuthJson([
    'ok' => false,
    'message' => 'Ungueltige Anfrage.'
], 400);
