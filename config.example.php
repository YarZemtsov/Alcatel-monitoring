<?php
declare(strict_types=1);
// Copy to config.php. Do not commit real credentials.
return [
 'storage_dir'=>__DIR__.'/var',
 'app'=>[
  'title'=>'OmniPCX — мониторинг конференций',
  'subtitle'=>'Telnet · cfnstat · только мониторинг',
  'poll_seconds'=>15,
  'test_mode'=>getenv('OMNI_TEST_MODE')==='1',
 ],
 'monitor'=>['cache_ttl'=>5,'max_output_bytes'=>2097152],
 'telnet'=>[
  'host'=>getenv('OMNI_TELNET_HOST')?:'change_me',
  'port'=>(int)(getenv('OMNI_TELNET_PORT')?:23),
  'username'=>getenv('OMNI_TELNET_USER')?:'change_me',
  'password'=>getenv('OMNI_TELNET_PASSWORD')?:'change_me',
  'timeout'=>8,'command_timeout'=>12,
  'login_prompt'=>'/(?:login|username)\s*:\s*$/i',
  'password_prompt'=>'/password\s*:\s*$/i',
  'shell_prompt'=>'/(?:^|\n)[^\n]{0,80}[>#]\s*\z/m',
 ],
];
