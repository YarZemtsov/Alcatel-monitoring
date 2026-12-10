<?php
declare(strict_types=1);

final class Subscribers
{
    private JsonStore $store;

    public function __construct(string $file)
    {
        $this->store = new JsonStore($file);
    }

    public function all(): array
    {
        $rows = $this->store->read();
        usort($rows, static function (array $a, array $b): int {
            return strnatcmp((string)$a['number'], (string)$b['number']);
        });
        return $rows;
    }

    public function delete(string $number): void
    {
        if (!preg_match('/^[0-9+*#]{1,64}$/D', $number)) {
            throw new InvalidArgumentException('Некорректный номер.');
        }

        $this->store->update(static function (array $rows) use ($number): array {
            return array_values(array_filter(
                $rows,
                static function (array $row) use ($number): bool {
                    return (string)$row['number'] !== $number;
                }
            ));
        });
    }

    public function save(array $input): array
    {
        foreach ($input as $key => $v) {
            if (!in_array($key, ['number', 'name', 'vksp', 'originalNumber'], true)) {
                throw new InvalidArgumentException('Недопустимое поле абонента.');
            }
        }

        foreach (['number', 'name', 'vksp'] as $key) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                throw new InvalidArgumentException('Заполните поля абонента.');
            }
            $input[$key] = trim($input[$key]);
            if (
                strlen($input[$key]) > 500
                || preg_match('//u', $input[$key]) !== 1
                || preg_match('/[\x00-\x1f\x7f]/', $input[$key])
            ) {
                throw new InvalidArgumentException('Некорректное значение поля.');
            }
        }

        if (!preg_match('/^[0-9+*#]{1,64}$/D', $input['number'])) {
            throw new InvalidArgumentException('Телефон: до 64 цифр или знаков + * #, без пробелов.');
        }

        $original = $input['originalNumber'] ?? '';
        if (!is_string($original) || strlen($original) > 64) {
            throw new InvalidArgumentException('Некорректный исходный номер.');
        }

        $row = [
            'number' => $input['number'],
            'name' => $input['name'],
            'vksp' => $input['vksp'],
        ];

        $this->store->update(static function (array $rows) use ($row, $original): array {
            $found = false;

            foreach ($rows as $existing) {
                if ((string)$existing['number'] === $original) {
                    $found = true;
                }
                if ((string)$existing['number'] === $row['number'] && $original !== $row['number']) {
                    throw new InvalidArgumentException(
                        'Такой номер уже существует. Откройте его для редактирования.'
                    );
                }
            }

            if ($original !== '' && !$found) {
                throw new InvalidArgumentException('Редактируемый абонент уже отсутствует.');
            }

            $next = [];
            foreach ($rows as $existing) {
                if ((string)$existing['number'] !== $original) {
                    $next[] = $existing;
                }
            }
            $next[] = $row;
            return $next;
        });

        return $row;
    }

    public function enrich(array $snapshot): array
    {
        $map = [];
        foreach ($this->all() as $row) {
            $map['n:' . $row['number']] = $row;
        }

        foreach ($snapshot['conferences'] as &$room) {
            foreach ($room['participants'] as &$person) {
                $row = $map['n:' . $person['number']] ?? null;
                $person['name'] = $row['name'] ?? '';
                $person['vksp'] = $row['vksp'] ?? '';
                $person['known'] = $row !== null;
            }
            unset($person);
        }
        unset($room);

        return $snapshot;
    }
}