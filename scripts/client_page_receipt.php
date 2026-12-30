<?php
declare(strict_types=1);
/** Isolated acceptance on an operator-supplied page. Never fetch, echo or retain the raw document. */
use AIVisiory\Seo\{PageReportPipeline,PageCheckHistory};
use AIVisiory\ServiceWorkbench\{Store,Pdf};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||!in_array($argc,[3,4],true)){
 fwrite(STDERR,"Usage: php scripts/client_page_receipt.php URL local.html [capture.json] [test environment only]\n");exit(77);
}
ini_set('zend.exception_ignore_args','1');
ob_start();require __DIR__.'/assert_disposable_mysql_v228.php';ob_end_clean();
require_once __DIR__.'/../tests/support/LargeDatasetFixture.php';
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/PageCheckHistory.php';
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
function receiptAssert(bool $ok,string $reason):void{if(!$ok)throw new LogicException($reason);}
require_once __DIR__.'/../src/Seo/SafePageFetcher.php';
function receiptRun(string $url,string $path,?string $manifest):array{
 receiptAssert(str_starts_with($path,'/')&&is_file($path)&&!is_link($path)&&is_readable($path),'LOCAL_FILE_REQUIRED');
 $html=file_get_contents($path,false,null,0,1048577);
 receiptAssert(is_string($html)&&strlen($html)<=1048576,'SIZE');
 $capture=null;
 if($manifest!==null){
  receiptAssert(str_starts_with($manifest,'/')&&is_file($manifest)&&!is_link($manifest)&&is_readable($manifest),'LOCAL_MANIFEST_REQUIRED');
  $raw=file_get_contents($manifest,false,null,0,16385);
  receiptAssert(is_string($raw)&&strlen($raw)<=16384,'MANIFEST_SIZE');
  $data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
  receiptAssert(($data['url']??null)===$url&&($data['html_sha256']??null)===hash('sha256',$html)
   &&($data['status']??null)===200&&is_array($data['headers']??null)
   &&!array_diff(array_keys($data['headers']),['content-type','x-robots-tag']),'CAPTURE_MISMATCH');
  $hop=['url'=>$url,'status'=>200];
  $response=$hop+['body'=>$html,'headers'=>$data['headers']]+array_intersect_key($data,['ttfb_ms'=>1,'response_ms'=>1]);
  $capture=\AIVisiory\Seo\SafePageFetcher::fromCapture(['state'=>'COMPLETE','response'=>$response,'hops'=>[$hop]],$url)['http_capture'];
 }
 $report=PageReportPipeline::analyze($html,$url,200,$capture);
 $factors=$report['canonical_factor_report']['factors'];
 $expected=array_column(json_decode(file_get_contents(__DIR__.'/../config/factors.json'),true,512,JSON_THROW_ON_ERROR),'ID');
 receiptAssert(count($expected)===349&&count($factors)===349&&!array_diff($expected,array_keys($factors)),'INVENTORY');
 $fixture=new LargeDatasetFixture();$db=$fixture->db;$p=$fixture->projects[0];$t=$fixture->tenant;$u=$fixture->user;
 try{
  $db->prepare('UPDATE projects SET hostname=? WHERE id=? AND tenant_id=?')->execute([parse_url($url,PHP_URL_HOST),$p,$t]);
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);
  $page=(int)$db->lastInsertId();
  $id=PageCheckHistory::save($db,$t,$p,$page,$u,$report);
  $back=PageCheckHistory::reportById($db,$t,$p,$page,$id)['report'];
  receiptAssert($back['canonical_factor_report']['factors']==$factors,'ROUNDTRIP');
  $review=$modes=$byStatus=[];
  foreach($factors as $key=>$value){
   $byStatus[$value['status']][]=$key;
   if($value['status']==='NEEDS_REVIEW')$review[]=$key;
  }
  foreach(explode(' ','page_seo technical_seo metadata content geo_readiness mobile schema images internal_links broken_links indexability robots_sitemap') as $mode){
   $key=bin2hex(random_bytes(16));
   $save=fn()=>Store::save($db,$t,$u,$p,$mode,['html'=>$html],$key,'uk',$page);
   $first=$save();$second=$save();
   receiptAssert(!$first['replayed']&&$second['replayed']&&$first['report_id']===$second['report_id'],'REPLAY');
   $saved=Store::get($db,$t,$u,$p,$first['report_id']);$r=$saved['result'];
   receiptAssert($r['url']===$url&&$r['billing_status']==='NOT_BILLABLE'&&$r['service']===$mode,'SCOPE');
   $pdf=Pdf::render($saved,'uk');
   receiptAssert(str_starts_with($pdf,'%PDF-')&&str_ends_with(trim($pdf),'%%EOF'),'PDF');
   $modes[$mode]=['state'=>$r['status'],'checks'=>array_count_values(array_column($r['checks'],'status')),
    'issues'=>array_column(array_filter($r['checks'],fn($x)=>$x['status']==='ISSUE'),'code')];
  }
  return ['scope'=>$capture===null?'LOCAL_SUPPLIED_HTML':'LOCAL_SUPPLIED_HTTP_AND_HTML','commercial_acceptance'=>false,'provider_called'=>false,'html_sha256'=>hash('sha256',$html),
   'url_sha256'=>hash('sha256',$url),'bytes'=>strlen($html),'mysql_factors'=>count($factors),'counts'=>array_map('count',$byStatus),
   'review'=>$review,'factors'=>$byStatus,'modes'=>$modes];
 }finally{
  foreach(['service_alerts','service_runs','seo_page_checks','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$t,$p]);
  $fixture->cleanup();
 }
}
try{
 echo json_encode(receiptRun($argv[1],$argv[2],$argv[3]??null),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable $e){
 $reason=preg_match('/^[A-Z0-9_]{2,64}$/D',$e->getMessage())?$e->getMessage():'RECEIPT_FAILED';
 fwrite(STDERR,$reason.' '.basename($e->getFile()).':'.$e->getLine()."\n");exit(1);
}
