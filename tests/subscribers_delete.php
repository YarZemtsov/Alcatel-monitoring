<?php
declare(strict_types=1);
require_once __DIR__.'/../app/JsonStore.php';
require_once __DIR__.'/../app/Subscribers.php';
$dir=sys_get_temp_dir().'/subscribers-delete-'.bin2hex(random_bytes(8));
JsonStore::directory($dir);
$check=static function(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);};
try {
 $db=new Subscribers($dir.'/subscribers.json');
 foreach(['001','1','+1','12'] as $number) $db->save(['number'=>$number,'name'=>'Test','vksp'=>'']);
 $check($db->delete(['number'=>'1'])==='1','Delete result');
 $remaining=array_column($db->all(),'number');
 $check(count($remaining)===3 && in_array('001',$remaining,true) && in_array('+1',$remaining,true) && in_array('12',$remaining,true),'Exact match only');
 foreach([['number'=>'1'],['number'=>1],['number'=>''],['number'=>' 001'],['number'=>'001','extra'=>true]] as $input) {
  $failed=false;try{$db->delete($input);}catch(InvalidArgumentException $e){$failed=true;}
  $check($failed,'Invalid or missing number must fail');
 }
 $snapshot=$db->enrich(['conferences'=>[['participants'=>[['number'=>'1'],['number'=>'001']]]]]);
 $check($snapshot['conferences'][0]['participants'][0]['known']===false,'Deleted lookup');
 $check($snapshot['conferences'][0]['participants'][1]['known']===true,'Other lookup retained');
 $check(count($db->all())===3,'Invalid deletion changed data');
 echo "subscribers_delete: OK\n";
} finally {
 foreach(glob($dir.'/*')?:[] as $file) unlink($file);
 rmdir($dir);
}
