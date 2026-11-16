<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/BatchImport.php';
require_once __DIR__.'/../../src/ServiceWorkbench/LargeDataset.php';
use AIVisiory\ServiceWorkbench\{BatchImport as B,LargeDataset as D};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$db=AIVisiory\Infrastructure\Db::connect();if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
$path=getenv('AIVISIORY_BROWSER_FIXTURE_PATH')?:'';
if(!preg_match('~^/tmp/aivisiory-browser-upload-[a-z0-9-]+\.json$~D',$path)||is_link($path))throw new RuntimeException('INVALID_FIXTURE_PATH');
$s=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$t=$s['tenant'];$u=$s['user'];$p=$s['projects'][0];
if(($argv[1]??'')==='seed'){
 $m=['start'=>'2026-10-01','end'=>'2026-10-31'];$rows=[['date'=>'2026-10-20','query'=>'recovery','url'=>'https://large.example/a','clicks'=>1,'impressions'=>2,'position'=>3]];
 $b=B::create($db,$t,$u,$p,'gsc',$m,bin2hex(random_bytes(16)));B::append($db,$t,$u,$p,$b['id'],0,['rows'=>$rows]);
 $d=D::create($db,$t,$u,$p,'gsc',$m,str_repeat('0',64),bin2hex(random_bytes(16)));D::append($db,$t,$u,$p,$d['id'],0,$rows);
 echo json_encode(['batch'=>$b['id'],'large'=>$d['id']]);exit;
}
if(($argv[1]??'')==='cleanup'){
 $q=$db->prepare('SELECT id FROM service_import_sessions WHERE tenant_id=? AND user_id=?');$q->execute([$t,$u]);
 foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){foreach(['service_import_row_keys','service_import_chunks'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE session_id=?')->execute([$id]);}
 $db->prepare('DELETE FROM service_import_sessions WHERE tenant_id=? AND user_id=?')->execute([$t,$u]);echo '{"cleaned":true}';exit;
}
throw new RuntimeException('FIXTURE_ACTION');
