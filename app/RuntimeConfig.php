<?php
declare(strict_types=1);

final class RuntimeConfig
{
    private JsonStore $store;
    private array $base;

    private const FIELDS = [
        'poll_seconds' => ['app', 3, 3600],
        'cache_ttl' => ['monitor', 0, 300],
        'timeout' => ['telnet', 1, 60],
        'command_timeout' => ['telnet', 1, 120],
    ];

    public function __construct(array $base)
    {
        $base['app'] = array_merge(
            [
                'title' => 'OmniPCX — мониторинг конференций',
                'subtitle' => 'Telnet · cfnstat · только мониторинг',
                'test_mode' => false,
            ],
            $base['app'] ?? []
        );

        $this->base = $base;
        $this->store = new JsonStore($base['storage_dir'] . '/runtime-settings.json');
    }

    private function validate(array $values): array
    {
        foreach ($values as $key => $value) {
            if ($key === 'title' || $key === 'subtitle') {
                if (
                    !is_string($value)
                    || strlen($value) > 600
                    || preg_match('//u', $value) !== 1
                    || preg_match('/[\x00-\x1f\x7f]/', $value)
                    || ($key === 'title' && trim($value) === '')
                ) {
                    throw new InvalidArgumentException('Некорректный заголовок или подзаголовок.');
                }
                $values[$key] = trim($value);
                continue;
            }

            if ($key === 'test_mode') {
                if (!is_bool($value)) {
                    throw new InvalidArgumentException('Тестовый режим должен быть true или false.');
                }
                continue;
            }

            if (!isset(self::FIELDS[$key]) || !is_int($value)) {
                throw new InvalidArgumentException('Недопустимое поле настроек или тип значения.');
            }

            $rule = self::FIELDS[$key];
            if ($value < $rule[1] || $value > $rule[2]) {
                throw new InvalidArgumentException('Значение вне диапазона: ' . $key);
            }
        }

        return $values;
    }

    public function effective(): array
    {
        $config = $this->base;

        foreach ($this->validate($this->store->read()) as $key => $value) {
            $section = isset(self::FIELDS[$key]) ? self::FIELDS[$key][0] : 'app';
            $config[$section][$key] = $value;
        }

        return $config;
    }

    public function publicValues(): array
    {
        $config = $this->effective();
        $values = [];

        foreach (self::FIELDS as $key => $rule) {
            $values[$key] = (int)$config[$rule[0]][$key];
        }

        foreach (['title', 'subtitle', 'test_mode'] as $key) {
            $values[$key] = $config['app'][$key];
        }

        return $values;
    }

    public function save(array $input): array
    {
        $values = $this->validate($input);

        $this->store->update(function (array $old) use ($values): array {
            return array_merge($this->validate($old), $values);
        });

        return $this->publicValues();
    }
}