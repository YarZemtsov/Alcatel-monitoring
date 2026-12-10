<?php
declare(strict_types=1);

foreach (['JsonStore', 'RuntimeConfig', 'Subscribers', 'Presence', 'Parser'] as $class) {
    require dirname(__DIR__) . '/app/' . $class . '.php';
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$temp = sys_get_temp_dir() . '/conference-test-' . bin2hex(random_bytes(6));
mkdir($temp, 0700, true);

require_once dirname(__DIR__) . '/app/Monitor.php';
require_once dirname(__DIR__) . '/app/TelnetClient.php';

try {
    $rooms = CfnstatParser::parse(file_get_contents(dirname(__DIR__) . '/cfnstat-sample.txt'));
    check(array_column($rooms, 'code') === ['4076', '4075'], 'Parser: codes');
    check($rooms[1]['participants'][0]['number'] === '9431099', 'Parser: number');

    try {
        CfnstatParser::parse('Login incorrect');
        throw new Exception('Parser accepted error');
    } catch (RuntimeException $expected) {
    }

    $presence = new ConferencePresence($temp . '/presence.json');
    $first = $presence->update($rooms, 1000);
    $second = $presence->update($rooms, 1020);
    check($second[1]['participants'][0]['firstSeenAt'] === 1000, 'First seen changed');
    check($second[1]['participants'][0]['lastSeenAt'] === 1020, 'Last seen wrong');

    $presence->update([], 1030);
    $third = $presence->update($rooms, 1040);
    check($third[1]['participants'][0]['firstSeenAt'] === 1040, 'Rejoin not reset');

    $before = file_get_contents($temp . '/presence.json');
    try {
        $presence->update([['index' => 1, 'code' => '1', 'participants' => null]], 1050);
        throw new Exception('Invalid accepted');
    } catch (RuntimeException $expected) {
    }
    check(
        file_get_contents($temp . '/presence.json') === $before,
        'Invalid snapshot overwrote presence'
    );

    $directory = new Subscribers($temp . '/subscribers.json');
    $directory->save(['number' => '9431099', 'name' => 'Иван', 'vksp' => '0012']);
    $enriched = $directory->enrich(['conferences' => $third]);
    check($enriched['conferences'][1]['participants'][0]['vksp'] === '0012', 'Enrichment');
    check(
        isset($enriched['conferences'][1]['participants'][0]['firstSeenAt']),
        'Time lost in enrichment'
    );

    $base = [
        'storage_dir' => $temp,
        'app' => ['poll_seconds' => 15],
        'monitor' => ['cache_ttl' => 5],
        'telnet' => ['timeout' => 8, 'command_timeout' => 12],
    ];
    $runtime = new RuntimeConfig($base);
    $runtime->save(['poll_seconds' => 20]);
    check($runtime->effective()['app']['poll_seconds'] === 20, 'Runtime config');

    try {
        $runtime->save(['host' => 1]);
        throw new Exception('Host accepted');
    } catch (InvalidArgumentException $expected) {
    }

    $directory->save(['number' => '94310990', 'name' => 'Other', 'vksp' => '']);
    $directory->delete('9431099');
    check(
        array_column($directory->all(), 'number') === ['94310990'],
        'Delete must match exact number'
    );

    $directory->delete('9431099');

    try {
        $directory->delete('');
        throw new Exception('Empty delete accepted');
    } catch (InvalidArgumentException $expected) {
    }

    $runtime->save(['title' => 'Новый заголовок', 'subtitle' => 'Подзаголовок', 'test_mode' => true]);
    check($runtime->effective()['app']['title'] === 'Новый заголовок', 'Title override');
    check($runtime->publicValues()['test_mode'] === true, 'Test mode override');

    try {
        $runtime->save(['test_mode' => 'true']);
        throw new Exception('String boolean accepted');
    } catch (InvalidArgumentException $expected) {
    }

    try {
        $runtime->save(['title' => '']);
        throw new Exception('Empty title accepted');
    } catch (InvalidArgumentException $expected) {
    }

    $demo = $runtime->effective();
    $demo['monitor']['max_output_bytes'] = 2097152;
    $demo['monitor']['cache_ttl'] = 0;
    $demoSnapshot = (new ConferenceMonitor($demo))->snapshot();
    check($demoSnapshot['mode'] === 'test', 'Demo snapshot');
    check(count($demoSnapshot['conferences']) === 2, 'Demo rooms');
    check(!file_exists($temp . '/cfnstat-cache.json'), 'Demo overwrote live cache');
    check(file_exists($temp . '/demo/presence.json'), 'Demo presence isolation');

    echo "Parser, presence, storage, exact delete, settings and offline demo tests passed\n";
} finally {
    if (is_dir($temp . '/demo')) {
        foreach (glob($temp . '/demo/*') as $file) unlink($file);
        rmdir($temp . '/demo');
    }
    foreach (glob($temp . '/*') as $file) unlink($file);
    rmdir($temp);
}