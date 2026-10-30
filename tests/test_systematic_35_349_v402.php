<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\ServiceWorkbench\Executor;
use AIVisiory\Seo\CanonicalFactorCatalog;
$root=dirname(__DIR__);
$services=json_decode(file_get_contents($root.'/config/services.json'),true,512,JSON_THROW_ON_ERROR);
if(count($services)!==35)throw new RuntimeException('SERVICE_COUNT');
$results=[];
foreach($services as $s){
 $id=$s['id'];
 try{
  $r=Executor::run($id,[],1,'ru');
  if(($r['service']??null)!==$id||($r['project_id']??null)!==1||($r['billing_status']??null)!=='NOT_BILLABLE')throw new RuntimeException('INVALID_SERVICE_CONTRACT');
  if(!in_array($r['status']??null,['NEEDS_DATA','NEEDS_CONNECTION','PARTIAL'],true))throw new RuntimeException('FALSE_SUCCESS:'.$id);
  $results[$id]=['result'=>'PASS','status'=>$r['status']];
 }catch(LogicException $e){if($id==='history'&&$e->getMessage()==='PROJECT_HISTORY_REQUIRED')$results[$id]=['result'=>'PASS','status'=>'REQUIRES_PROJECT_HISTORY'];else $results[$id]=['result'=>'FAIL','reason'=>get_class($e).':'.$e->getMessage()];}catch(Throwable $e){$results[$id]=['result'=>'FAIL','reason'=>get_class($e).':'.$e->getMessage()];}
}
$catalog=CanonicalFactorCatalog::load($root.'/config/factors.json');
$report=CanonicalFactorCatalog::report($catalog,['factors'=>[]]);
if(count($report['factors'])!==349||$report['counts']['NOT_MEASURED']!==349||$report['certified']!==0)throw new RuntimeException('FALSE_FACTOR_COVERAGE');
foreach($report['factors'] as $f){if($f['status']!=='NOT_MEASURED'||($f['recommendation']['claim']??null)!=='UNVERIFIED')throw new RuntimeException('FALSE_FACTOR_CLAIM');}
$fail=array_filter($results,fn($r)=>$r['result']==='FAIL');
echo json_encode(['services_checked'=>count($results),'services_pass'=>count($results)-count($fail),'services_failed'=>$fail,'factors_checked'=>349,'unmeasured_without_evidence'=>349,'certified_without_evidence'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
if($fail)exit(1);
