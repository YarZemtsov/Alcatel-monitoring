<?php
declare(strict_types=1);

$route = $_GET['api'];
if (!is_string($route)) {
    jsonOut(['ok' => false, 'error' => 'Некорректный маршрут.'], 400);
}

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    jsonOut(['ok' => false, 'error' => 'Метод не поддерживается.'], 405);
}

try {
    if ($method === 'POST') {
        if (!hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
            jsonOut(['ok' => false, 'error' => 'Обновите страницу: ошибка CSRF.'], 403);
        }

        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            jsonOut(['ok' => false, 'error' => 'Требуется JSON.'], 415);
        }

        $raw = file_get_contents('php://input', false, null, 0, 16385);
        if ($raw === false || strlen($raw) > 16384) {
            jsonOut(['ok' => false, 'error' => 'Запрос слишком большой.'], 413);
        }

        try {
            $input = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('Некорректный JSON.');
        }

        if (!is_array($input)) {
            throw new InvalidArgumentException('Ожидается объект JSON.');
        }

        if ($route === 'subscribers/delete') {
            if (array_keys($input) !== ['number'] || !is_string($input['number'])) {
                throw new InvalidArgumentException('Требуется только номер.');
            }
            $subscribers->delete($input['number']);
            jsonOut(['ok' => true]);
        }

        if ($route === 'subscribers') {
            jsonOut(['ok' => true, 'subscriber' => $subscribers->save($input)]);
        }

        if ($route === 'settings') {
            jsonOut(['ok' => true, 'settings' => $runtime->save($input)]);
        }

        // Ни один путь не отправляет команды mute / kick / произвольные команды.
        jsonOut(['ok' => false, 'error' => 'Маршрут записи недоступен.'], 405);
    }

    if ($route === 'bootstrap') {
        jsonOut([
            'ok' => true,
            'csrf' => $csrf,
            'settings' => $runtime->publicValues(),
            'title' => $config['app']['title'],
        ]);
    }

    if ($route === 'settings') {
        jsonOut(['ok' => true, 'settings' => $runtime->publicValues()]);
    }

    if ($route === 'subscribers') {
        jsonOut(['ok' => true, 'subscribers' => $subscribers->all()]);
    }

    if ($route === 'conferences') {
        $snapshot = $subscribers->enrich((new ConferenceMonitor($config))->snapshot());
        foreach ($snapshot['conferences'] as &$room) {
            $room['number'] = '48' . $room['code'];
        }
        unset($room);

        $snapshot['settings'] = $runtime->publicValues();
        $snapshot['pollSeconds'] = (int)$config['app']['poll_seconds'];
        jsonOut($snapshot);
    }

    jsonOut(['ok' => false, 'error' => 'Маршрут не найден.'], 404);
} 
catch (InvalidArgumentException $error) {
    jsonOut(['ok' => false, 'error' => $error->getMessage()], 400);
}
catch (Throwable $error) {
    error_log('Conference monitor: ' . $error->getMessage());
    jsonOut([
        'ok' => false,
        'error' => 'Не удалось получить или сохранить данные. Проверьте конфигурацию и журнал PHP.',
    ], 502);
}