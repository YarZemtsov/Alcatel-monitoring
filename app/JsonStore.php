<?php
declare(strict_types=1);

final class JsonStore
{
    private string $file;

    public function __construct(string $file)
    {
        $this->file = $file;
    }

    public static function directory(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать каталог данных.');
        }
    }

    public function read(array $default = []): array
    {
        if (!is_file($this->file)) {
            return $default;
        }

        $raw = file_get_contents($this->file);
        if ($raw === false) {
            throw new RuntimeException('Не удалось прочитать данные.');
        }

        $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($value)) {
            throw new RuntimeException('Некорректный формат файла данных.');
        }

        return $value;
    }

    public function update(callable $callback, array $default = []): array
    {
        self::directory(dirname($this->file));

        $lock = fopen($this->file . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Не удалось открыть блокировку.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать данные.');
            }

            $value = $callback($this->read($default));
            if (!is_array($value)) {
                throw new RuntimeException('Некорректный результат записи.');
            }

            $this->write($value);
            return $value;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // Вызывать под блокировкой update() или общей блокировкой монитора.
    public function write(array $value): void
    {
        $dir = dirname($this->file);
        self::directory($dir);

        $raw = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $temp = tempnam($dir, '.json-');
        if ($temp === false) {
            throw new RuntimeException('Не удалось создать временный файл.');
        }

        try {
            if (file_put_contents($temp, $raw) !== strlen($raw)) {
                throw new RuntimeException('Не удалось сохранить данные.');
            }
            @chmod($temp, 0600);
            if (!rename($temp, $this->file)) {
                throw new RuntimeException('Не удалось заменить файл данных.');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}