<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\{PageReportPipeline,PageCheckHistory,PageReportIntegrity};
$dsn=(string)getenv('AIVISIORY_DSN');
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains($dsn,'dbname=aivisiory_integration_test;'))exit(77);
$db=Db::connect();$tag=bin2hex(random_bytes(8));$tenant=$project=$user=$urlId=0;$rows=[];
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO factor persistence '.$tag]);$tenant=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['demo-factor-'.$tag.'@example.invalid']);$user=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenant,$user]);
 $host='demo-'.$tag.'.example.invalid';$url='https://'.$host.'/a';
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,$host]);$project=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$user]);
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
 $html='<!doctype html><html lang="en"><head><title>DEMO isolated page for factor persistence</title><meta name="description" content="DEMO supplied markup; no external facts or user data."><meta name="robots" content="noindex"><link rel="canonical" href="'.$url.'"></head><body><main><h1>DEMO analysis</h1><p>Evidence comes from this controlled fixture, never a live website observation.</p><img src="x.png"><a href="/b">Related document</a></main></body></html>';
 $report=PageReportPipeline::analyze($html,$url);$report['fixture_provenance']='DEMO';
 $expectedIds=array_column(json_decode(file_get_contents(__DIR__.'/../../config/factors.json'),true,512,JSON_THROW_ON_ERROR),'ID');
 $actualIds=array_keys($report['canonical_factor_report']['factors']);
 sort($expectedIds,SORT_STRING);
 sort($actualIds,SORT_STRING);
 if(count($expectedIds)!==349||$actualIds!==$expectedIds)throw new RuntimeException('CANONICAL_FACTOR_INVENTORY_MISMATCH');
 $id=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$report);$stored=PageCheckHistory::reportById($db,$tenant,$project,$urlId,$id)['report'];
 foreach($report['canonical_factor_report']['factors'] as $fid=>$factor){
  if($stored['canonical_factor_report']['factors'][$fid]!=$factor)throw new RuntimeException('FACTOR_ROUNDTRIP_'.$fid);
  $rows[]=['factor_id'=>$fid,'measurement_status'=>$factor['status'],'source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation'],'persistence'=>'PASS','full_factor_acceptance'=>'NOT_RUN'];
 }
 // Full persistence/history/rerun oracle for the same owned URL.
 $rerun=$report;$rerun['fixture_provenance']='DEMO_RERUN';
 $secondId=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$rerun);
 if($secondId<=$id)throw new RuntimeException('RERUN_ID_NOT_MONOTONIC');
 $pair=PageCheckHistory::latestPair($db,$tenant,$project,$urlId);
 if(count($pair)!==2||$pair[0]['id']!==$id||$pair[1]['id']!==$secondId||$pair[0]['report']!=$report||$pair[1]['report']!=$rerun)throw new RuntimeException('RERUN_HISTORY_PAIR_MISMATCH');
 $snapshots=PageCheckHistory::recentSnapshots($db,$tenant,$project,$urlId,20);
 if(count($snapshots)!==2||$snapshots[0]['id']!==$id||$snapshots[1]['id']!==$secondId)throw new RuntimeException('RERUN_SNAPSHOT_ORDER_MISMATCH');
 $recent=PageCheckHistory::recent($db,$tenant,$project,$urlId,10);
 if(count($recent)!==2||(int)$recent[0]['id']!==$secondId||(int)$recent[1]['id']!==$id)throw new RuntimeException('RERUN_RECENT_ORDER_MISMATCH');
 if(PageCheckHistory::reportById($db,$tenant,$project,$urlId,$secondId)['report']!=$rerun)throw new RuntimeException('RERUN_REPORT_ROUNDTRIP_MISMATCH');
 if(PageCheckHistory::reportById($db,$tenant,$project,$urlId,$secondId+1000000)!==null)throw new RuntimeException('UNKNOWN_REPORT_LEAK');
 $wrong=$report;$wrong['url']='https://'.$host.'/wrong';
 try{PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$wrong);throw new LogicException('WRONG_URL_ACCEPTED');}catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 $tooLarge=$report;$tooLarge['demo_padding']=str_repeat('x',PageCheckHistory::MAX_REPORT_BYTES);
 try{PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$tooLarge);throw new LogicException('OVERSIZED_REPORT_ACCEPTED');}catch(RuntimeException $e){if($e->getMessage()!=='REPORT_TOO_LARGE')throw $e;}
 // Real reanalysis, preserving the initial HTML-only snapshot and its missing A01.
 $analyzeHttp=static fn(int $code)=>PageReportPipeline::analyze($html,$url,$code,[
  'source'=>'HTTP_CAPTURE','requested_url'=>$url,'responses'=>[['url'=>$url,'status'=>$code]]
 ]);
 $errorReport=$analyzeHttp(404);
 $bad=$errorReport;
 $bad['canonical_factor_report']['factors']['A01']['evidence']['final_status']=201;
 try{
  PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$bad);
  throw new LogicException('INCONSISTENT_A01_SAVED');
 }catch(InvalidArgumentException $e){
  if($e->getMessage()!=='INCONSISTENT_A01_MEASUREMENT')throw $e;
 }
 if(count(PageCheckHistory::recent($db,$tenant,$project,$urlId))!==2)throw new RuntimeException('INVALID_A01_ROW_CREATED');
 $failedId=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$errorReport);
 $fixedId=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$analyzeHttp(200));
 $history=PageCheckHistory::latestPair($db,$tenant,$project,$urlId);
 foreach([[$failedId,404,'NEEDS_REVIEW'],[$fixedId,200,'OBSERVED']] as $i=>[$expectedId,$code,$state]){
  $snapshot=$history[$i]['report'];
  PageReportIntegrity::validate($snapshot);
  $a01=$snapshot['canonical_factor_report']['factors']['A01'];
  $findings=array_column($snapshot['actionable_summary']['findings'],'id');
  if($history[$i]['id']!==$expectedId||$a01['status']!==$state||$a01['evidence']['final_status']!==$code
     ||in_array('http_status',$findings,true)!==($code===404))throw new RuntimeException('A01_HISTORY_MISMATCH');
  foreach([[$tenant+1,$project,$urlId],[$tenant,$project+1,$urlId],[$tenant,$project,$urlId+1]] as [$t,$p,$u]){
   if(PageCheckHistory::reportById($db,$t,$p,$u,$expectedId)!==null)throw new RuntimeException('A01_SCOPE_LEAK');
  }
 }
 // A failed capture must not borrow HTML observations from a previous report.
 $statusOnly=PageReportPipeline::fromPageCheck(['status'=>404,'html'=>$html,
  'http_capture'=>['observed_at'=>gmdate('Y-m-d\TH:i:s\Z'),'source'=>'HTTP_CAPTURE','requested_url'=>$url,'responses'=>[['url'=>$url,'status'=>404]]]],$url);
 $statusId=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$statusOnly);
 $after=PageCheckHistory::reportById($db,$tenant,$project,$urlId,$statusId)['report'];
 foreach($expectedIds as $fid){
  $state=$after['canonical_factor_report']['factors'][$fid];
  if($fid==='A01'){
   if(($state['evidence']['final_status']??null)!==404)throw new RuntimeException('MISSING_STATUS');
   continue;
  }
  if($state['status']!=='NOT_MEASURED'||$state['source']!==null||$state['evidence']!==[]
     ||$state['recommendation']['type']!=='COLLECT_EVIDENCE'
     ||$state['recommendation']['claim']!=='UNVERIFIED')
   throw new RuntimeException('FALSE_EVIDENCE_AFTER_404_'.$fid);
 }
 if(PageCheckHistory::reportById($db,$tenant,$project,$urlId,$id)['report']!=$report)
  throw new RuntimeException('HISTORY_CHANGED_AFTER_FAILURE');
 // Verify optional markup survives a real save without mutating the original snapshot.
 $markup=str_replace(['</head>','</main>'],[
  '<link rel="preload" as="font" href="/regular.woff2"></head>',
  '<nav><a href="/more">More</a></nav><cite>Unlinked source</cite></main>'
 ],$html);
 $enhanced=PageReportPipeline::analyze($markup,$url);
 $extraId=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$enhanced);
 $read=PageCheckHistory::reportById($db,$tenant,$project,$urlId,$extraId)['report'];
 foreach(['C15','H11','D12'] as $code){
  $row=$read['canonical_factor_report']['factors'][$code];
  if($row['status']!=='NEEDS_REVIEW'||$row['source']!=='HTML_ONLY'||$row!=$enhanced['canonical_factor_report']['factors'][$code]
    ||$row['recommendation']['trigger']['count']!==1)throw new RuntimeException('OPTIONAL_MARKUP_'.$code);
 }
 if(PageCheckHistory::reportById($db,$tenant,$project,$urlId,$id)['report']!=$report)throw new RuntimeException('ORIGINAL_REPORT_CHANGED');
 // Test actual adapter outputs, not the reference calculator's values. Keep these
 // synthetic imports separate from the page's authoritative HTML/HTTP evidence.
 require_once __DIR__.'/../../src/Seo/FactorPresentation.php';
 require_once __DIR__.'/../../src/Finance/CanonicalJson.php';
 $root=dirname(__DIR__,2);
 $proc=proc_open([PHP_BINARY,'scripts/run_factor_pairs.php','--strict'],[1=>['pipe','w'],2=>STDERR],$pipes,$root);
 $json=stream_get_contents($pipes[1]);fclose($pipes[1]);
 if(proc_close($proc)!==0)throw new RuntimeException('APPLICATION_PAIRS_FAILED');
 $cases=json_decode($json,true,128,JSON_THROW_ON_ERROR)['cases'];
 $registry=AIVisiory\Seo\CanonicalFactorCatalog::load($root.'/config/factors.json');
 $inputs=json_decode(file_get_contents($root.'/tests/fixtures/local/factor_inputs.json'),true,64,JSON_THROW_ON_ERROR);
 $pairs=[];$seenInputs=[];$snapshotsBySide=[];
 foreach(['A','B','missing'] as $side){
  $items=[];
  foreach($inputs as $code=>$fixtures){
   if(in_array($code,['G30','M18'],true)||$side==='missing')continue;
   $case=$cases[$code.'.'.$side];$app=$case['application'];
   [$args,$expected]=$fixtures[$side==='A'?0:1];
   if($app['status']!=='PASS'||$case['input']!==$args||($seenInputs[$code]??null)===$args)throw new RuntimeException('INPUT_'.$code);
   $seenInputs[$code]=$args;
   if($case['type']==='EXPORT_PREFLIGHT'){
    // These controls invoke StoreExportPreflight::check directly.
    $value=$case['actual'];$state=$value==='consistent'?'OBSERVED':'NEEDS_REVIEW';
   }else{
    if(!array_key_exists('actual',$app))throw new RuntimeException('OUTPUT_'.$code);
    $value=$app['actual'];$expected=$app['expected']??$expected;
    $state=$value===null?'NOT_MEASURED':($value['state']??'OBSERVED');
    if(($app['source']??'')==='LOCAL_OBSERVATIONS')$state=$app['evidence'];
   }
   if(json_encode($value,JSON_THROW_ON_ERROR)!==json_encode($expected,JSON_THROW_ON_ERROR))throw new RuntimeException('ORACLE_'.$code);
   $items[$code]=['factor_id'=>$code,'source'=>'USER_IMPORTED_DATA','status'=>$state,
     'evidence'=>['value'=>$value,'input_sha256'=>hash('sha256',json_encode($args,JSON_THROW_ON_ERROR))],
     'limitation'=>'Isolated application control'];
  }
  $catalog=AIVisiory\Seo\CanonicalFactorCatalog::report($registry,['factors'=>$items]);
  $demo=$report;
  $demo['fixture_import']=$catalog;
  $runId=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$demo);
  $snapshotsBySide[$side]=$runId;
  $loaded=PageCheckHistory::reportById($db,$tenant,$project,$urlId,$runId)['report']['fixture_import'];
  foreach($seenInputs as $code=>$_){
   $item=$loaded['factors'][$code];$state=$items[$code]['status']??'NOT_MEASURED';
   $evidence=$items[$code]['evidence']??[];
   if($item['factor_id']!==$code||$item['source']!==($items[$code]['source']??null)||$item['status']!==$state
     ||$item['certified']!==false||$item['recommendation']['recommendation_id']!=='factor-recommendation-'.$code
     ||$item['recommendation']['business_impact']['status']!=='NOT_ESTIMATED'
     ||!AIVisiory\Finance\CanonicalJson::storedValueMatches(json_encode($item['evidence'],JSON_THROW_ON_ERROR),$evidence))
      throw new RuntimeException('ROUNDTRIP_'.$code.'_'.$side);
   foreach(['en','ru','uk'] as $lang){
    $display=AIVisiory\Seo\FactorPresentation::check(['code'=>$code]+$item,$lang);
    if($display['evidence']!==$item['evidence']||$display['status']!==$state||$display['code']!==$code)
      throw new RuntimeException('PRESENTATION_'.$code);
   }
   $pairs[$code][$side]=$state;
  }
 }
 if(count($pairs)!==160||count(array_unique($snapshotsBySide))!==3)throw new RuntimeException('INCOMPLETE_IMPORT_HISTORY');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$tenant,$project,$user]);
 try{PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$report);throw new LogicException('REVOKED_MEMBER_ACCEPTED');}catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 $output=['application_history'=>$pairs,'scope'=>'DEMO real PHP analyzer + MySQL roundtrip for 349 entries; NOT full factor E2E acceptance','report_bytes'=>strlen(json_encode($report)),'checks'=>['status_only_349_no_carryover'=>true,'a01_reanalysis_404_to_200'=>true,'a01_scope_isolation'=>true,'a01_corrupt_write_rejected'=>true,'canonical_rows_preserved'=>count($rows)===349,'wrong_url_rejected'=>true,'oversize_rejected'=>true,'revoked_writer_rejected'=>true,'rerun_history_pair'=>true,'snapshot_order'=>true,'unknown_report_rejected'=>true],'factors'=>$rows];
 // Keep verification history immutable. A caller can redirect the full receipt to a fresh path.
 $receipt=in_array('--json',$argv,true)
     ? $output
     : ['rows'=>count($rows),'report_bytes'=>$output['report_bytes'],'status'=>'PASS_BOUNDED_PERSISTENCE_NOT_FULL_ACCEPTANCE'];
 echo json_encode($receipt,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
}finally{
 if($project){$db->prepare('DELETE FROM seo_page_checks WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_memberships WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
