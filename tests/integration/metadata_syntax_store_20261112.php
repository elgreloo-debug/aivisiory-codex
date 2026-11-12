<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Store,MetadataCanonical,ReportComparison};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$cases=json_decode(file_get_contents(__DIR__.'/../fixtures/metadata_canonical_syntax_20261112.json'),true,32,JSON_THROW_ON_ERROR);$n=0;
function syntaxStoreCheck(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
foreach(['en','ru','uk','ua'] as $lang){
 $f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];
try{
 $url='https://large.example/a';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
 foreach($cases as $case){
  $html='<html><head><title>Каталог</title><meta name="description" content="Опис"><link rel="canonical" href="'.htmlspecialchars($case['target'],ENT_QUOTES,'UTF-8').'"></head><body>Atlas</body></html>';$data=['html'=>$html];$key=bin2hex(random_bytes(16));
  $saved=Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,$key,$lang,$urlId);$row=Store::get($db,$f->tenant,$f->user,$p,$saved['report_id']);$r=$row['result'];
  syntaxStoreCheck(array_column($r['checks'],'status','code')['CANONICAL_TARGET']===$case['status'],$case['name'].' saved oracle');
  syntaxStoreCheck($r['version']===MetadataCanonical::VERSION&&$r['detail']['metadata_input_sha256']===hash('sha256',$html),'method and source binding');
  $replay=Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,$key,$lang,$urlId);syntaxStoreCheck($replay['replayed']&&$replay['report_id']===$saved['report_id'],'same method replay');
  $again=Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,bin2hex(random_bytes(16)),$lang,$urlId);$after=Store::get($db,$f->tenant,$f->user,$p,$again['report_id'])['result'];
  syntaxStoreCheck(ReportComparison::compare($r,$after)['status']==='COMPARABLE','new analysis comparable');
  syntaxStoreCheck(Store::get($db,$f->tenant,$f->user,$p,$saved['report_id'])['result']===$r,'saved snapshot immutable');
  if($case['name']==='query-pipe'){
   // Explicit historical-shape fixture, not an actual customer report.
   $old=$r;$old['version']='metadata-20261106-canonical';$old['detail']['diagnostics']['version']=$old['version'];$old['detail']['diagnostics']['rule_version']=$old['version'];$oldKey=bin2hex(random_bytes(16));$digest=hash('sha256',json_encode(['metadata',$urlId,$url,$data,$lang,$old['version']],JSON_THROW_ON_ERROR),true);
   $db->prepare('INSERT INTO service_runs(tenant_id,project_id,user_id,url_id,service_id,request_key,input_sha256,analyzer_version,source,state,issues,report_json) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$f->tenant,$p,$f->user,$urlId,'metadata',$oldKey,$digest,$old['version'],$old['source'],$old['status'],count($old['recommendations']),json_encode($old,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);$oldId=(int)$db->lastInsertId();
   syntaxStoreCheck(Store::get($db,$f->tenant,$f->user,$p,$oldId)['result']===$old,'historical snapshot readable without rewrite');
   syntaxStoreCheck(ReportComparison::compare($old,$r)['status']==='INCOMPARABLE','old/new comparison refuses');
   try{Store::save($db,$f->tenant,$f->user,$p,'metadata',$data,$oldKey,$lang,$urlId);throw new LogicException('cross-version key reused');}catch(DomainException $e){syntaxStoreCheck($e->getMessage()==='IDEMPOTENCY_CONFLICT','old key conflict, no silent reanalysis');}
  }
 }
}finally{
 foreach($f->projects as $project)foreach(['service_alerts','service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$f->cleanup();
}
}
echo json_encode(['status'=>'PASS','assertions'=>$n,'own_fixtures_cleaned'=>true,'scope'=>'Disposable MySQL: new syntax, replay, reanalysis, immutable historical-shape fixture']).PHP_EOL;
