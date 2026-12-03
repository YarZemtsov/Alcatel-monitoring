<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$file=dirname(__DIR__).'/config.php';
$base=require is_file($file)?$file:dirname(__DIR__).'/config.example.php';
foreach (['JsonStore','RuntimeConfig','Presence','Parser','TelnetClient','Monitor'] as $class) {
    require_once dirname(__DIR__) . '/app/' . $class . '.php';
}
try {
    $config = (new RuntimeConfig($base))->effective();
    $snapshot = (new ConferenceMonitor($config))->snapshot();
    echo 'Updated: ', $snapshot['updatedAt'], PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Poll failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
