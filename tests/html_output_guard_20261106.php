<?php
declare(strict_types=1);
require_once __DIR__.'/support/LargeDatasetFixture.php';
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Store,Executor};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$n=0;
function outputGuardCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,'https://large.example/a',hash('sha256','https://large.example/a',true)]);$urlId=(int)$db->lastInsertId();$html='<html><head><title>Atlas</title></head><body>Atlas</body></html>';
 $saved=Store::save($db,$f->tenant,$f->user,$p,'metadata',['html'=>$html],bin2hex(random_bytes(16)),'en',$urlId);$original=Store::get($db,$f->tenant,$f->user,$p,$saved['report_id']);
 $fixture=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,512,JSON_THROW_ON_ERROR)['inputs']['ai_page_analysis'];$base=$fixture['suggestions'][0];$base['suggested_content']=str_repeat('x',7900);$fixture['suggestions']=array_fill(0,100,$base);
 outputGuardCheck(strlen(json_encode($fixture,JSON_THROW_ON_ERROR))<=1048576,'valid input below input budget');$result=Executor::run('ai_page_analysis',$fixture,$p);
 outputGuardCheck(strlen(json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))>524288,'independent oversized generated result');
 try{Store::save($db,$f->tenant,$f->user,$p,'ai_page_analysis',$fixture,bin2hex(random_bytes(16)));throw new LogicException('oversized report accepted');}catch(InvalidArgumentException $e){outputGuardCheck($e->getMessage()==='REPORT_TOO_LARGE','output budget rejected');}
 outputGuardCheck(!$db->inTransaction(),'failure rolled back transaction');$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$q->execute([$p]);outputGuardCheck((int)$q->fetchColumn()===1,'no partial oversized result');outputGuardCheck(Store::get($db,$f->tenant,$f->user,$p,$saved['report_id'])===$original,'old report intact');
 $again=Store::save($db,$f->tenant,$f->user,$p,'content',['html'=>$html],bin2hex(random_bytes(16)),'en',$urlId);outputGuardCheck($again['report_id']!==$saved['report_id'],'valid analysis after failure');
}finally{foreach($f->projects as $project)foreach(['service_alerts','service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$f->cleanup();}
echo "PASS $n shared Store output-budget/rollback checks; oversized supplied AI draft called no model\n";
