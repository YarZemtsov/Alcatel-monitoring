<?php
declare(strict_types=1);

umask(0077);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

$file = dirname(__DIR__) . '/config.php';
$base = require is_file($file)
    ? $file
    : dirname(__DIR__) . '/config.example.php';

foreach (
    [
        'JsonStore',
        'RuntimeConfig',
        'Subscribers',
        'Presence',
        'Parser',
        'TelnetClient',
        'Monitor',
    ] as $class
) {
    require_once __DIR__ . '/' . $class . '.php';
}

JsonStore::directory($base['storage_dir']);

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

session_name('conference_monitor');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();

if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf'];

session_write_close();

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header(
    "Content-Security-Policy: default-src 'self'; script-src 'self'; "
    . "style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'"
);

$runtime = new RuntimeConfig($base);
$config  = $runtime->effective();

$dataDir = $config['storage_dir']
    . (!empty($config['app']['test_mode']) ? '/demo' : '');

$subscribers = new Subscribers($dataDir . '/subscribers.json');

function jsonOut(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );

    exit;
}

function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}
