<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,Pdf};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=\AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));$t=$u=$p=0;$rows=[];
function assertService515(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO service acceptance '.$tag]);$t=(int)$db->lastInsertId();$db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['demo-acceptance-'.$tag.'@example.invalid']);$u=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$t,$u]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'example.org']);$p=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$u]);
 $url='https://example.org/page';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();$fixture=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true)['inputs'];
 $baseline=Store::save($db,$t,$u,$p,'page_seo',$fixture['page_seo'],bin2hex(random_bytes(16)),'en',$urlId)['report_id'];
 foreach(json_decode(file_get_contents(__DIR__.'/../../config/services.json'),true) as $service){
  $id=$service['id'];$data=$fixture[$id];if(in_array($id,['reports','seo_copilot','fix_verification'],true))$data['report_id']=$baseline;
  $key=bin2hex(random_bytes(16));$saved=Store::save($db,$t,$u,$p,$id,$data,$key,'en',$urlId);$rid=$saved['report_id'];$stored=Store::get($db,$t,$u,$p,$rid);
  assertService515($stored['result']['service']===$id&&$stored['result']['status']==='PARTIAL',$id.' success/persistence');
  assertService515(Store::save($db,$t,$u,$p,$id,$data,$key,'en',$urlId)['replayed'],$id.' replay');
  $recheck=Store::save($db,$t,$u,$p,$id,$data,bin2hex(random_bytes(16)),'en',$urlId)['report_id'];$again=Store::get($db,$t,$u,$p,$recheck);
  assertService515($recheck!==$rid&&($id==='history'?$again['result']['metrics']['records']===min(20,$stored['result']['metrics']['records']+1):$again['result']['metrics']==$stored['result']['metrics']),$id.' stable recheck metrics');
  foreach($stored['result']['recommendations'] as $r)assertService515(isset($r['evidence'],$r['verification_method'],$r['recommendation_id'])&&$r['project_id']===$p,$id.' recommendations');
  $pdfs=[];foreach(['en','ru','uk'] as $lang){$pdf=Pdf::render($stored,$lang);assertService515(str_starts_with($pdf,'%PDF-1.4')&&str_ends_with($pdf,"%%EOF\n")&&str_contains($pdf,'/ToUnicode')&&strlen($pdf)>10000,$id.' PDF '.$lang);$pdfs[$lang]=strlen($pdf);$sampleOut=getenv('AIVISIORY_PDF_SAMPLE_OUT')?:'';if($sampleOut!==''){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$sampleOut)||str_contains($sampleOut,'..'))throw new RuntimeException('INVALID_PDF_SAMPLE_OUT');$sampleDir=dirname(__DIR__,2).'/'.$sampleOut;if(!is_dir($sampleDir))mkdir($sampleDir,0775,true);file_put_contents($sampleDir.'/'.$id.'-'.$lang.'.pdf',$pdf);}}
  $empty=Store::save($db,$t,$u,$p,$id,[],bin2hex(random_bytes(16)),'en',$urlId)['report_id'];$er=Store::get($db,$t,$u,$p,$empty)['result'];assertService515($id==='history'||in_array($er['status'],['NEEDS_DATA','NEEDS_CONNECTION'],true),$id.' empty state');
  try{Store::save($db,$t,$u,$p,$id,['access_token'=>'DEMO_BLOCKED'],bin2hex(random_bytes(16)),'en',$urlId);throw new LogicException('secret accepted');}catch(InvalidArgumentException $e){}
  $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  try{Store::get($db,$t,$u,$p,$rid);throw new LogicException('revoked access accepted');}catch(RuntimeException $e){assertService515($e->getMessage()==='FORBIDDEN',$id.' ACL failure');}
  $db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  $rows[]=['service'=>$id,'fixture_sha256'=>hash('sha256',json_encode($data)),'valid_and_persisted'=>'PASS','idempotency'=>'PASS','repeat_analysis'=>'PASS','empty_state'=>$er['status'],'recommendations_checked'=>count($stored['result']['recommendations']),'invalid_secret_input'=>'REJECTED','revoked_access'=>'DENIED','localized_pdf_bytes'=>$pdfs,'coverage'=>'BOUNDED_LOCAL_FIXTURE; all provider/semantic branches NOT certified'];
  // Keep rate-limit behavior intact; dispose each isolated case, retaining the shared baseline.
  $db->prepare('DELETE FROM service_alerts WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM service_monitor_rules WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM service_runs WHERE id IN (?,?,?)')->execute([$rid,$recheck,$empty]);
 }
 file_put_contents(__DIR__.'/../../verification/v515/services-35.json',json_encode(['scope'=>'35 individual local integration cases; provider functionality remains unaccepted','services'=>$rows],JSON_PRETTY_PRINT));echo 'PASS '.count($rows)." individual bounded service cases\n";
}finally{
 if($p){foreach(['service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$p]);}if($t)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$t]);if($u)$db->prepare('DELETE FROM users WHERE id=?')->execute([$u]);if($t)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$t]);
}
