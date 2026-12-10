<?php
declare(strict_types=1);

final class ConferenceMonitor
{
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function snapshot(): array
    {
        $test = !empty($this->config['app']['test_mode']);
        $dir = $this->config['storage_dir'] . ($test ? '/demo' : '');
        JsonStore::directory($dir);

        $lock = fopen($dir . '/monitor.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Не удалось открыть блокировку мониторинга.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать мониторинг.');
            }

            $cache = new JsonStore($dir . '/cfnstat-cache.json');
            $cached = $cache->read();
            $ttl = max(0, (int)$this->config['monitor']['cache_ttl']);

            if (
                ($cached['schema'] ?? 0) === 2
                && isset($cached['fetchedAt'])
                && $ttl > 0
                && time() >= $cached['fetchedAt']
                && time() - $cached['fetchedAt'] < $ttl
            ) {
                return $cached;
            }

            $telnet = $this->config['telnet'];
            $telnet['max_output_bytes'] = $this->config['monitor']['max_output_bytes'];

            if ($test) {
                $raw = file_get_contents(dirname(__DIR__) . '/cfnstat-sample.txt');
                if ($raw === false) {
                    throw new RuntimeException('Нет тестового файла cfnstat.');
                }
            } else {
                $raw = (new TelnetClient($telnet))->cfnstat();
            }

            $rooms = CfnstatParser::parse($raw);
            $now = time();
            $rooms = (new ConferencePresence($dir . '/presence.json'))->update($rooms, $now);

            $data = [
                'ok' => true,
                'schema' => 2,
                'mode' => $test ? 'test' : 'monitoring',
                'fetchedAt' => $now,
                'updatedAt' => gmdate('c', $now),
                'conferences' => $rooms,
            ];

            $cache->write($data);
            return $data;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}