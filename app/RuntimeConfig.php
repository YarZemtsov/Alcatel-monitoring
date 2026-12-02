<?php
declare(strict_types=1);
final class RuntimeConfig {
 private JsonStore $store;
 private array $base;
 private const FIELDS = [
  'poll_seconds'=>['app',3,3600],
  'cache_ttl'=>['monitor',0,300],
  'timeout'=>['telnet',1,60],
  'command_timeout'=>['telnet',1,120],
 ];
 public function __construct(array $base) {
  $this->base=$base;
  $this->store=new JsonStore($base['storage_dir'].'/runtime-settings.json');
 }
 private function validate(array $values): array {
  foreach ($values as $key=>$value) {
   if (!isset(self::FIELDS[$key]) || !is_int($value)) throw new InvalidArgumentException('Недопустимое поле настроек или тип значения.');
   $rule=self::FIELDS[$key];
   if ($value<$rule[1] || $value>$rule[2]) throw new InvalidArgumentException('Значение вне диапазона: '.$key);
  }
  return $values;
 }
 public function effective(): array {
  $config=$this->base;
  foreach ($this->validate($this->store->read()) as $key=>$value) {
   $config[self::FIELDS[$key][0]][$key]=$value;
  }
  return $config;
 }
 public function publicValues(): array {
  $config=$this->effective(); $values=[];
  foreach (self::FIELDS as $key=>$rule) $values[$key]=(int)$config[$rule[0]][$key];
  return $values;
 }
 public function save(array $input): array {
  $values=$this->validate($input);
  $this->store->update(function(array $old) use ($values): array {
   return array_merge($this->validate($old),$values);
  });
  return $this->publicValues();
 }
}
