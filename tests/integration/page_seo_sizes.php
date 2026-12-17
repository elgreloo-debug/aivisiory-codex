<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{ReportBudget,Store};
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$url='https://large.example/a';
try{
$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
$uid=(int)$db->lastInsertId();
$input=['url'=>$url,'html'=>'<html><head><title>Test</title></head><body><h1>X</h1></body></html>'];
$input['html'].=str_repeat(' ',1048576-strlen(json_encode($input)));
$key=bin2hex(random_bytes(16));
$save=fn($d)=>Store::save($db,$f->tenant,$f->user,$p,'page_seo',$d,$key,'en',$uid);
$too=$input;$too['html'].=' ';
try{$save($too);throw new LogicException('limit ignored');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INPUT_TOO_LARGE')throw $e;}
if($db->inTransaction()||(int)$db->query("SELECT COUNT(*) FROM service_runs WHERE project_id=$p")->fetchColumn())throw new LogicException('residue');
echo "PASS 1048577 rejected without residue\n";
$r=$save($input);$again=$save($input);
if(!$again['replayed']||$r['report_id']!==$again['report_id'])throw new LogicException('replay');
echo "PASS 1048576 input accepted and replayed\n";
foreach([524287,524288,524289] as $len){
 $v=['service'=>'page_seo','text'=>''];$v['text']=str_repeat('a',$len-strlen(json_encode($v)));
 try{ReportBudget::assertFits('page_seo',$v,json_encode($v));if($len>524288)throw new LogicException('size');}
 catch(InvalidArgumentException $e){if($len!==524289||$e->getMessage()!=='REPORT_TOO_LARGE')throw $e;}
 echo "PASS report budget $len\n";
}
}finally{
foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);$f->cleanup();}
