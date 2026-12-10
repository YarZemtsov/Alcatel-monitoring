<?php
declare(strict_types=1);
// Только серверные настройки. Не публиковать этот файл.

$defaults = [
    'host'     => 'change_me',
    'port'     => '23',
    'username' => 'change_me',
    'password' => 'change_me',
];

function configEnv(string $name, string $default = ''): string {
    $value = getenv($name); return $value === false ? $default : $value;
}
return [
 'telnet' => [
  'host' => configEnv('OMNI_TELNET_HOST', $defaults['host']),
  'port' => (int)configEnv('OMNI_TELNET_PORT', $defaults['port']),
  'username' => configEnv('OMNI_TELNET_USER', $defaults['username']),
  'password' => configEnv('OMNI_TELNET_PASSWORD', $defaults['password']),
  'timeout' => 8, 'command_timeout' => 12,
  'login_prompt' => '/(?:login|username)\s*:\s*\z/i',
  'password_prompt' => '/password\s*:\s*\z/i',
  'shell_prompt' => '/(?:^|\n)[^\n]{0,80}[>#]\s*\z/m',
 ],
 'monitor' => ['cache_ttl'=>5, 'max_output_bytes'=>2097152],
 'app' => [
    'title'=>'OmniPCX — мониторинг конференций', 
    'poll_seconds'=>15,
    'test_mode' => false
    ],
 'storage_dir' => __DIR__.'/var',
];