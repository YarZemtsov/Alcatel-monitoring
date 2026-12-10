<?php
declare(strict_types=1);

try {
    require dirname(__DIR__) . '/app/bootstrap.php';

    if (isset($_GET['api'])) {
        require dirname(__DIR__) . '/app/api.php';
    }

    require dirname(__DIR__) . '/views/layout.php';
} catch (Throwable $error) {
    error_log('Conference startup: ' . $error->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Не удалось запустить приложение. Проверьте журнал PHP и доступ к каталогу var/.';
}