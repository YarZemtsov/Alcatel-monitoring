<?php
declare(strict_types=1);
foreach (['JsonStore','RuntimeConfig','Subscribers','Presence','Parser'] as $class) {
    require dirname(__DIR__) . '/app/' . $class . '.php';
}
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$temp = sys_get_temp_dir() . '/conference-test-' . bin2hex(random_bytes(6));
mkdir($temp,0700,true);
try {
    $rooms = CfnstatParser::parse(file_get_contents(dirname(__DIR__).'/cfnstat-sample.txt'));
    check(array_column($rooms,'code') === ['4076','4075'],'Parser: codes');
    check($rooms[1]['participants'][0]['number'] === '9431099','Parser: number');
    try { CfnstatParser::parse('Login incorrect'); throw new Exception('Parser accepted error'); }
    catch (RuntimeException $expected) {}
    $presence = new ConferencePresence($temp.'/presence.json');
    $first = $presence->update($rooms,1000);
    $second = $presence->update($rooms,1020);
    check($second[1]['participants'][0]['firstSeenAt']===1000,'First seen changed');
    check($second[1]['participants'][0]['lastSeenAt']===1020,'Last seen wrong');
    $presence->update([],1030);
    $third = $presence->update($rooms,1040);
    check($third[1]['participants'][0]['firstSeenAt']===1040,'Rejoin not reset');
    $before=file_get_contents($temp.'/presence.json');
    try {$presence->update([['index'=>1,'code'=>'1','participants'=>null]],1050);throw new Exception('Invalid accepted');}
    catch(RuntimeException $expected) {}
    check(file_get_contents($temp.'/presence.json')===$before,'Invalid snapshot overwrote presence');
    $directory = new Subscribers($temp.'/subscribers.json');
    $directory->save(['number'=>'9431099','name'=>'Иван','vksp'=>'0012']);
    $enriched=$directory->enrich(['conferences'=>$third]);
    check($enriched['conferences'][1]['participants'][0]['vksp']==='0012','Enrichment');
    check(isset($enriched['conferences'][1]['participants'][0]['firstSeenAt']),'Time lost in enrichment');
    $base=['storage_dir'=>$temp,'app'=>['poll_seconds'=>15],'monitor'=>['cache_ttl'=>5],'telnet'=>['timeout'=>8,'command_timeout'=>12]];
    $runtime=new RuntimeConfig($base);
    $runtime->save(['poll_seconds'=>20]);
    check($runtime->effective()['app']['poll_seconds']===20,'Runtime config');
    try {$runtime->save(['host'=>1]);throw new Exception('Host accepted');}
    catch(InvalidArgumentException $expected) {}
    echo "Parser, presence, rejoin, storage, subscribers and settings tests passed\n";
} finally {
    foreach(glob($temp.'/*') as $file) unlink($file);
    rmdir($temp);
}
