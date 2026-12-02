<?php
declare(strict_types=1);

final class TelnetClient
{
    private $socket = null;
    private string $pending = '';
    private array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function cfnstat(): string
    {
        foreach (['host', 'username', 'password'] as $key) {
            $value = (string) ($this->config[$key] ?? '');
            if ($value === '' || $value === 'change_me' || preg_match('/[\r\n\x00]/', $value)) {
                throw new RuntimeException('Настройте Telnet: ' . $key);
            }
        }
        foreach (['login_prompt', 'password_prompt', 'shell_prompt'] as $key) {
            if (@preg_match($this->config[$key], '') === false) {
                throw new RuntimeException('Некорректное выражение: ' . $key);
            }
        }
        $timeout = max(1, (int) $this->config['timeout']);
        $port = (int) $this->config['port'];
        if ($port < 1 || $port > 65535) throw new RuntimeException('Неверный порт Telnet.');
        $this->socket = @stream_socket_client(
            'tcp://' . $this->config['host'] . ':' . $port,
            $errno, $error, $timeout
        );
        if ($this->socket === false) throw new RuntimeException('Не удалось подключиться к Telnet.');
        stream_set_blocking($this->socket, false);
        try {
            $this->readUntil($this->config['login_prompt'], $timeout);
            $this->write(str_replace("\xFF", "\xFF\xFF", $this->config['username']) . "\r\n");
            $this->readUntil($this->config['password_prompt'], $timeout);
            $this->write(str_replace("\xFF", "\xFF\xFF", $this->config['password']) . "\r\n");
            $this->readUntil($this->config['shell_prompt'], $timeout);
            $this->write("cfnstat\r\n");
            return $this->readUntil(
                $this->config['shell_prompt'],
                max(1, (int) $this->config['command_timeout'])
            );
        } finally {
            if (is_resource($this->socket)) fclose($this->socket);
            $this->socket = null;
        }
    }

    private function ready(bool $writing, float $deadline): void
    {
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) throw new RuntimeException('Тайм-аут Telnet.');
        $read = $writing ? [] : [$this->socket];
        $write = $writing ? [$this->socket] : [];
        $except = [];
        $seconds = (int) $remaining;
        $micros = (int) (($remaining - $seconds) * 1000000);
        if (stream_select($read, $write, $except, $seconds, $micros) !== 1) {
            throw new RuntimeException('Тайм-аут или ошибка Telnet.');
        }
    }

    private function write(string $data): void
    {
        $deadline = microtime(true) + max(1, (int) $this->config['timeout']);
        $offset = 0;
        while ($offset < strlen($data)) {
            $this->ready(true, $deadline);
            $written = fwrite($this->socket, substr($data, $offset));
            if ($written === false || $written === 0) throw new RuntimeException('Ошибка записи Telnet.');
            $offset += $written;
        }
    }

    private function readUntil(string $pattern, int $timeout): string
    {
        $deadline = microtime(true) + $timeout;
        $buffer = '';
        $wireBytes = 0;
        while (true) {
            $this->ready(false, $deadline);
            $chunk = fread($this->socket, 4096);
            if ($chunk === false || ($chunk === '' && feof($this->socket))) {
                throw new RuntimeException('Telnet-соединение закрыто до завершения ответа.');
            }
            $wireBytes += strlen($chunk);
            if ($wireBytes > (int)($this->config['max_output_bytes'] ?? 2097152)) throw new RuntimeException('Ответ Telnet слишком большой.');
            $buffer .= $this->stripTelnet($chunk);
            // ANSI-последовательность может быть разделена между TCP-пакетами.
            $text = preg_replace('/\x1B\[[0-?]*[ -\/]*[@-~]/', '', $buffer) ?? $buffer;
            $text = preg_replace('/\x1B\][^\x07\x1B]*(?:\x07|\x1B\\\\)/', '', $text) ?? $text;
            $text = str_replace(["\r", "\0"], '', $text);
            if (preg_match($pattern, $text) === 1) return $text;
        }
    }

    private function stripTelnet(string $data): string
    {
        $this->pending .= $data;
        $out = '';
        $n = strlen($this->pending);
        $i = 0;
        while ($i < $n) {
            if (ord($this->pending[$i]) !== 255) {
                $out .= $this->pending[$i++];
                continue;
            }
            if ($i + 1 >= $n) break;
            $command = ord($this->pending[$i + 1]);
            if ($command === 255) { $out .= "\xFF"; $i += 2; continue; }
            if ($command === 250) {
                $end = strpos($this->pending, "\xFF\xF0", $i + 2);
                if ($end === false) break;
                $i = $end + 2;
                continue;
            }
            if (in_array($command, [251, 252, 253, 254], true)) {
                if ($i + 2 >= $n) break;
                $option = $this->pending[$i + 2];
                // Не отвечаем на WONT/DONT, чтобы не создавать цикл переговоров.
                if ($command === 251) $this->write("\xFF\xFE" . $option);
                if ($command === 253) $this->write("\xFF\xFC" . $option);
                $i += 3;
                continue;
            }
            $i += 2;
        }
        $this->pending = substr($this->pending, $i);
        return $out;
    }
}
