<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\Store;
use AIVisiory\Seo\StoreExportPreflight;
require_once __DIR__.'/../../scripts/assert_disposable_mysql_v228.php';
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../support/Eight33.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/Seo/StoreExportPreflight.php';
function verifyShop(bool $ok,string $case):void {if(!$ok)throw new RuntimeException($case);}
function adjustShop(array &$record,Closure $update):void {
 $body=json_decode($record['json'],true,12,JSON_THROW_ON_ERROR);
 $update($body,$record['manifest']);
 $record['json']=json_encode($body,JSON_THROW_ON_ERROR);
 $record['manifest']['sha256']=hash('sha256',$record['json']);
 $record['manifest']['row_count']=count($body['rows']);
}
verifyShop(StoreExportPreflight::amount(0.000001)==='0.000001'&&StoreExportPreflight::amount(0.0000001)===null,'precision');
verifyShop(StoreExportPreflight::amount(10000000000000.1)==='10000000000000.1','large price');
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];
try{
 $url='https://large.example/product?variant=Red';
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);
 $page=(int)$db->lastInsertId();
 $save=static fn($data)=>Store::save($db,$t,$u,$p,'schema',$data,bin2hex(random_bytes(16)),'ru',$page)['report_id'];
 $read=static fn($id)=>array_column(Store::get($db,$t,$u,$p,$id)['result']['checks'],null,'code');
 $data=eight33($p)['reference_after'];
 $data['schema_review']=array_intersect_key($data['schema_review'],array_flip(['store','feed_sku','feed_currency','feed_price','stock_sku','stock_status','funnel','exports']));
 $html=static fn($sku)=>'<html><body><script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@type'=>'Product','sku'=>'T1','name'=>'Tea','offers'=>['@type'=>'Offer','sku'=>$sku,'price'=>0,'priceCurrency'=>'USD','availability'=>'https://schema.org/InStock']]).'</script></body></html>';
 $data['html']=$html('T1');
 foreach(['M11','M18','M22'] as $key)adjustShop($data['schema_review']['exports'][$key],static function(&$b,&$m)use($url,$key){
  $m['page_url']=$b['page_url']=$url;
  if($key==='M11')$b['rows'][0]['price']='0.0';
  if($key==='M22')$b['rows']=array_reverse($b['rows']);
 });
 $token=bin2hex(random_bytes(16));
 $submit=static fn($id,$key)=>Store::save($db,$t,$u,$p,'schema',$data,$key,'ru',$id);
 $first=$submit($page,$token);
 $repeat=$submit($page,$token);
 verifyShop(!$first['replayed']&&$repeat['replayed']&&$first['report_id']===$repeat['report_id'],'duplicate submission');
 $other=strtolower($url);
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$other,hash('sha256',$other,true)]);
 $otherId=(int)$db->lastInsertId();
 try{$submit($otherId,$token);throw new RuntimeException('Replay reused across pages');}
 catch(DomainException $e){verifyShop($e->getMessage()==='IDEMPOTENCY_CONFLICT','replay conflict');}
 try{$submit($otherId,bin2hex(random_bytes(16)));throw new RuntimeException('Export accepted for another page');}
 catch(InvalidArgumentException $e){verifyShop($e->getMessage()==='INVALID_SERVICE_INPUT','page scope');}
 $result=$read($first['report_id']);
 foreach(['M11','M18','M22'] as $key){
  $row=$result[$key];
  verifyShop($row['status']==='OBSERVED'&&$row['evidence']['page_bound']===1&&$row['evidence']['provider_verified']===false,$key);
  verifyShop(!str_contains(json_encode($row),'order1'),'order privacy');
 }
 verifyShop($result['M22']['evidence']['funnel_purchases']===1,'purchases');
 $bad=$data;$bad['html']=$html('T2');$result=$read($save($bad));
 foreach(['M11','M18'] as $key)verifyShop($result[$key]['status']==='NEEDS_REVIEW'&&$result[$key]['evidence']['offer_sku_conflicts']===1,'offer mismatch');
 $rerun=$submit($page,bin2hex(random_bytes(16)));
 verifyShop(!$rerun['replayed']&&$rerun['report_id']!==$first['report_id'],'independent reanalysis');
 $again=$read($rerun['report_id']);
 foreach(['M11','M18','M22'] as $key){
  verifyShop($again[$key]['evidence']===$read($first['report_id'])[$key]['evidence'],'unstable evidence '.$key);
 }
 $cases=[
  ['M11',static function(&$b,&$m){$b['page_url']=$m['page_url']=strtolower($m['page_url']);}],
  ['M18',static function(&$b){unset($b['page_url']);}],
  ['M11',static function(&$b){$b['rows'][0]['variant']='blue';}],
  ['M18',static function(&$b){$b['rows'][0]['warehouse']='east';}],
  ['M11',static function(&$b){$b['rows'][0]['price']='0.000001';}],
  ['M22',static function(&$b){$b['rows'][0]['cohort']='other';}],
  ['M22',static function(&$b,&$m){$b['rows'][0]['at']=$m['to'];}],
  ['M22',static function(&$b){$b['rows'][3]['at']='2026-01-01T00:00:05Z';}],
  ['M22',static function(&$b){foreach($b['rows'] as $row){$row['visit']='v2';$row['event'].='b';$b['rows'][]=$row;}}],
 ];
 foreach($cases as $i=>[$key,$change]){
  $bad=$data;adjustShop($bad['schema_review']['exports'][$key],$change);
  try{$save($bad);throw new RuntimeException('Accepted invalid export '.$i);}
  catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_SERVICE_INPUT')throw $e;}
 }
 verifyShop((int)$db->query("SELECT COUNT(*) FROM service_runs WHERE project_id=$p")->fetchColumn()===3,'invalid writes');
 echo "PASS store evidence M11 M18 M22, 3 persisted reports, replay, cross-page conflict, 10 rejected exports\n";
}finally{
 foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}
