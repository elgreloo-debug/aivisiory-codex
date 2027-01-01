<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/NativeImport.php';
require_once __DIR__.'/HistoryFilters.php';
require_once __DIR__.'/Executor.php';require_once __DIR__.'/ReportBudget.php';require_once __DIR__.'/../LocalAnalysis/LocalReportStore.php';require_once __DIR__.'/../LocalAnalysis/WorkspaceText.php';
use AIVisiory\LocalAnalysis\LocalReportStore;
use AIVisiory\Security\Security;
use AIVisiory\Google\ConfirmedPageDays;
use AIVisiory\Google\LinkInventory;
use AIVisiory\Google\GaTable;
use AIVisiory\Google\GscTable;
final class Store {
 public static function save(\PDO $db,int $tenant,int $user,int $project,string $service,array $data,string $key,string $lang='en',?int $urlId=null):array {return self::saveInternal($db,$tenant,$user,$project,$service,$data,$key,$lang,$urlId,false,[]);}
 public static function saveWithinTransaction(\PDO $db,int $tenant,int $user,int $project,string $service,array $data,string $key,string $lang='en',array $execution=[],?int $urlId=null,?ConfirmedPageDays $pageDays=null,?LinkInventory $linkInventory=null,GaTable|GscTable|null $importTable=null):array{return self::saveInternal($db,$tenant,$user,$project,$service,$data,$key,$lang,$urlId,true,$execution,pageDays:$pageDays,linkInventory:$linkInventory,importTable:$importTable);}
 public static function savePageSpeedResult(\PDO $db,int $tenant,int $user,int $project,int $page,array $result,string $lang):array {
  return self::saveInternal($db,$tenant,$user,$project,'pagespeed',$result['workbench'],bin2hex(random_bytes(16)),$lang,$page,true,[],$result);
 }
 private static function saveInternal(\PDO $db,int $tenant,int $user,int $project,string $service,array $data,string $key,string $lang,?int $urlId,bool $join,array $execution,?array $psi=null,?ConfirmedPageDays $pageDays=null,?LinkInventory $linkInventory=null,GaTable|GscTable|null $importTable=null):array {
  $data=ServiceInputProtocol::normalize($service,$data);Catalog::get($service);Input::clean($data);if(isset($data['html'])&&$urlId===null)throw new \InvalidArgumentException('SAVED_URL_REQUIRED');if(!preg_match('/^[a-f0-9]{32}$/D',$key)||($data!==[]&&array_is_list($data))||strlen(\AIVisiory\Serialization\Json::encode($data,JSON_THROW_ON_ERROR))>1048576)throw new \InvalidArgumentException('INVALID_SERVICE_INPUT');$lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($lang);if($join&&!$db->inTransaction()||!$join&&$db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');if(!$join)$db->beginTransaction();
  try{Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);$context=[];
   // A domain property can include other subdomains. A project comparison cannot.
   if($service==='cannibalization'&&($data['_source_context']['provider']??null)==='google_gsc'){
    $host=LocalReportStore::project($db,$tenant,$user,$project)['hostname'];
    foreach($data['rows'] as $row){
     if(!str_starts_with($row['url'],'https://'.$host.'/'))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
    }
   }
   if($urlId!==null){if($urlId<1)throw new \InvalidArgumentException('INVALID_URL');$q=$db->prepare('SELECT pu.url FROM project_urls pu JOIN projects p ON p.id=pu.project_id AND p.tenant_id=pu.tenant_id WHERE pu.id=? AND pu.tenant_id=? AND pu.project_id=? FOR UPDATE');$q->execute([$urlId,$tenant,$project]);$url=$q->fetchColumn();if(!is_string($url))throw new \RuntimeException('FORBIDDEN');$context['url']=$url;}
   if(isset($context["url"]))HtmlServiceInput::bindUrl($service,$data,$context["url"]);
   if(in_array($service,['reports','seo_copilot'],true)&&$data!==[]){
    $reference=self::get($db,$tenant,$user,$project,Input::integer($data['report_id']??null,1));
    if($urlId!==null&&((int)$reference['url_id']!==$urlId||$reference['page_url']!==$context['url']
      ||($reference['result']['url']??$context['url'])!==$context['url'])){
     throw new \InvalidArgumentException('SELECTED_PAGE_MISMATCH');
    }
    $context['report']=$reference;
    // Selecting a page cannot turn a dataset into a page-level measurement.
    $context['stored_page_scope']=$urlId!==null && ($reference['result']['url']??null)===$context['url'];
   }
   $baseVersion=Executor::version($service,$data);$methodVersion=$execution?'groq-worker-'.substr(hash('sha256',$baseVersion.'|'.($execution['task_contract_version']??'legacy-generic')),0,24):$baseVersion;$digest=hash('sha256',\AIVisiory\Serialization\Json::encode([$service,$urlId,$context['url']??null,$data,$lang,$methodVersion],JSON_THROW_ON_ERROR),true);
   // Keep generic imported histories separate from confirmed GSC page checks, including replays.
   if($pageDays!==null)$digest=hash('sha256','gsc-page-days-v1/'.$digest,true);
   if($linkInventory!==null){
    if(!$join||$service!=='backlinks'||$urlId!==null||$pageDays!==null||$execution!==[]||$psi!==null
       ||$data!==$linkInventory->summary)throw new \InvalidArgumentException('INVALID_LINKING_PAGES');
    $digest=hash('sha256',LinkInventory::VERSION.'/'.$linkInventory->digest.'/'.$digest,true);
   }
   if($importTable!==null){
    if(!$join||$service!==$importTable::SERVICE||$urlId!==null||$pageDays!==null||$linkInventory!==null||$execution!==[]||$psi!==null
       ||$data!==$importTable->summary)throw new \InvalidArgumentException('INVALID_GOOGLE_EXPORT');
    $q=$db->prepare('SELECT hostname FROM projects WHERE tenant_id=? AND id=? FOR UPDATE');
    $q->execute([$tenant,$project]);
    if($q->fetchColumn()!==$importTable->host)throw new \RuntimeException('FORBIDDEN');
    $context[$importTable::KEY]=$importTable;
    $digest=hash('sha256',$importTable::VERSION.'/'.$importTable->digest.'/'.$digest,true);
   }
   // Membership and project rows already serialize this scope. In a fresh transaction
   // this is the first consistent read. Locking a missing unique key would also lock
   // the gap shared by unrelated tenants. A caller-owned transaction may have an
   // older snapshot, so keep the current read there.
   $lookup='SELECT id,input_sha256 FROM service_runs WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=?';
   $q=$db->prepare($lookup.($join?' FOR UPDATE':''));
   $q->execute([$tenant,$project,$user,$key]);
   $old=$q->fetch(\PDO::FETCH_ASSOC);
   if($old){
    if(!hash_equals($old['input_sha256'],$digest))throw new \DomainException('IDEMPOTENCY_CONFLICT');
    if(!$join)$db->commit();
    return ['report_id'=>(int)$old['id'],'replayed'=>true];
   }
   $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=? AND project_id=? AND user_id=? AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE)');$q->execute([$tenant,$project,$user]);if((int)$q->fetchColumn()>=60)throw new \RuntimeException('LOCAL_ANALYSIS_RATE_LIMIT');
   if($service==='fix_verification'&&$data!==[]){
    $context['report']=self::get($db,$tenant,$user,$project,Input::integer($data['report_id']??null,1));
    if(($context['report']['result']['url']??null)!==($context['url']??null))throw new \InvalidArgumentException('BASELINE_URL_MISMATCH');
   }
   if($service==='history'){
    // Apply page scope before ORDER BY/LIMIT, even when 20 newer checks exist on another URL.
    $context['records']=self::page($db,$tenant,$user,$project,urlId:$urlId)['items'];
    $context['stored_page_scope']=$urlId!==null;
   }
   $result=Executor::run($service,$data,$project,$lang,$context);
   if($importTable!==null)$result['detail'][$importTable::KEY]=$importTable->table;
   if($linkInventory!==null)$result['detail']['source_inventory']=$linkInventory->lists;
   if($pageDays!==null)$result=$pageDays->bind($result,$context['url']??null,$data,$lang);
   // Use the authorized report actually compared, never the previous entry in history.
   if($service==='fix_verification'&&isset($result['detail']['comparison'],$context['report']['id'])){
    $result['detail']['baseline_report_id']=(int)$context['report']['id'];
   }
   if($psi!==null){
    if(hash('sha256',$context['url'])!==$psi['target_sha256'])throw new \RuntimeException('PSI_CHANGED');
    $result['url']=$context['url'];
    $result['scope']='SELECTED_SUPPLIED_PAGE';
    $lcp=$psi['lcp'][$psi['device'].'_lab_ms'];
    $summary='Google PageSpeed Insights · Lighthouse · '.$psi['device'].' · '.$psi['score_percent'].'/100'.($lcp===null?'':' · LCP '.$lcp.' ms');
    $lab=$psi['lab_metrics']??[];
    require_once __DIR__.'/../Google/OfflinePageSpeed.php';
    $summary.=\AIVisiory\Google\OfflinePageSpeed::metricSuffix($lab);
    $summary.=' · '.match($lang){
     'ru'=>'Это один лабораторный замер. Для C01–C05 нужны полевые данные реальных пользователей (p75).',
     'uk','ua'=>'Це один лабораторний вимір. Для C01–C05 потрібні польові дані реальних користувачів (p75).',
     default=>'This is a single lab test. C01–C05 require field data from real users (p75).'
    };
    $result['detail']['pagespeed_lab']=['summary'=>$summary,'lab_metrics'=>$lab,'device'=>$psi['device'],'score_percent'=>$psi['score_percent'],'lcp'=>$psi['lcp']];
   }
   if($execution){$execution['base_analysis_version']=$baseVersion;$result['version']=$methodVersion;foreach($result['recommendations'] as &$rec)$rec['analysis_version']=$methodVersion;unset($rec);$result['detail']['provider_execution']=$execution;if(is_int($execution['client_charge_cents']??null)){$test=($execution['test_only']??true)===true;$result['billing_status']=$test?'TEST_SETTLED':'CHARGED';$result['billing']=['state'=>$result['billing_status'],'charged_cents'=>$execution['client_charge_cents'],'currency'=>'USD','customer_money'=>!$test];}require_once __DIR__.'/GroqExecutionPresentation.php';$result=GroqExecutionPresentation::limits($result,$lang);$result['detail']['method']=($execution['transport']??null)==='INJECTED_TEST'?'Synthetic injected response for disposable acceptance; not a live provider result.':'Server-captured Groq response; supplied input truth not independently verified; human review required.';}$json=\AIVisiory\Serialization\Json::encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);ReportBudget::assertFits($service,$result,$json,$execution!==[],$linkInventory,$importTable);$q=$db->prepare('INSERT INTO service_runs(tenant_id,project_id,user_id,url_id,service_id,request_key,input_sha256,analyzer_version,source,state,issues,report_json) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$tenant,$project,$user,$urlId,$service,$key,$digest,$methodVersion,$result['source'],$result['status'],count($result['recommendations']),$json]);$id=(int)$db->lastInsertId();
   if($service==='monitoring')foreach($result['detail']['alerts']??[] as $alert){$hash=hash('sha256',\AIVisiory\Serialization\Json::encode([$result['url'],$alert],JSON_THROW_ON_ERROR),true);$q=$db->prepare('INSERT INTO service_alerts(tenant_id,project_id,run_id,event_sha256,evidence_json) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id');$q->execute([$tenant,$project,$id,$hash,\AIVisiory\Serialization\Json::encode($alert,JSON_THROW_ON_ERROR)]);}
   if(isset($result['detail']['schedule'])){$s=$result['detail']['schedule'];$q=$db->prepare('INSERT INTO service_monitor_rules(tenant_id,project_id,user_id,rule_key,source_service,rules_json,interval_seconds,is_active,next_due_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE source_service=VALUES(source_service),rules_json=VALUES(rules_json),interval_seconds=VALUES(interval_seconds),is_active=VALUES(is_active),next_due_at=UTC_TIMESTAMP(),last_source_run_id=NULL');$q->execute([$tenant,$project,$user,$s['rule_key'],$s['source_service'],\AIVisiory\Serialization\Json::encode($s['rules'],JSON_THROW_ON_ERROR),$s['interval_seconds'],$s['enabled']?1:0]);}
   if(!$join)$db->commit();return ['report_id'=>$id,'replayed'=>false];
  }catch(\Throwable $e){if(!$join&&$db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function get(\PDO $db,int $tenant,int $user,int $project,int $id,bool $gridSummary=false):array {
  LocalReportStore::project($db,$tenant,$user,$project);
  if($id<1)throw new \InvalidArgumentException('INVALID_REPORT');
  // Only project imports with explicit row consent can be projected here. Downloads always use the full record.
  $fields=$gridSummary?"CASE
    WHEN service_id='gsc' AND JSON_TYPE(report_json->'$.detail.gsc_table.sets.pages')='ARRAY'
      THEN JSON_REMOVE(report_json,'$.detail.gsc_table.sets','$.detail.rows')
    WHEN service_id='ga4' AND JSON_TYPE(report_json->'$.detail.ga_table.rows')='ARRAY'
      THEN JSON_REMOVE(report_json,'$.detail.ga_table.rows')
    WHEN service_id='backlinks' AND JSON_TYPE(report_json->'$.detail.source_inventory.pages')='ARRAY'
      THEN JSON_REMOVE(report_json,'$.detail.source_inventory.pages','$.detail.source_inventory.hosts')
    ELSE report_json END AS report_json,
    CASE WHEN service_id='gsc' THEN JSON_LENGTH(report_json,'$.detail.gsc_table.sets.pages')
      WHEN service_id='ga4' THEN JSON_LENGTH(report_json,'$.detail.ga_table.rows')
      WHEN service_id='backlinks' THEN JSON_LENGTH(report_json,'$.detail.source_inventory.pages') END AS grid_count,
    IF(service_id='backlinks',JSON_LENGTH(report_json,'$.detail.source_inventory.hosts'),NULL) AS grid_hosts":"report_json";
  $q=$db->prepare("SELECT id,service_id,source,state,created_at,url_id,$fields FROM service_runs WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? LIMIT 1");
  $q->execute([$id,$tenant,$project,$user]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');$row['result']=json_decode($row['report_json'],true,64,JSON_THROW_ON_ERROR);unset($row['report_json']);if((int)($row['url_id']??0)>0){$u=$db->prepare('SELECT url FROM project_urls WHERE id=? AND tenant_id=? AND project_id=? LIMIT 1');$u->execute([(int)$row['url_id'],$tenant,$project]);$row['page_url']=$u->fetchColumn()?:null;}else $row['page_url']=null;if(($row['result']['source']??null)!==$row['source']||($row['result']['service']??null)!==$row['service_id'])throw new \RuntimeException('INVALID_SERVICE_REPORT');
  if(isset($row['grid_count'])){
   $key=match($row['service_id']){'gsc'=>'gsc_table','ga4'=>'ga_table',default=>'source_inventory'};
   $row['detail_grid']=['key'=>$key,'count'=>(int)$row['grid_count']];
   if(isset($row['grid_hosts']))$row['detail_grid']['hosts_count']=(int)$row['grid_hosts'];
   require_once __DIR__.'/ReportDetailGrid.php';
   if(!ReportDetailGrid::eligible($row))throw new \RuntimeException('INVALID_SERVICE_REPORT');
   unset($row['result']['detail'][$key]);
  }
  unset($row['grid_count'],$row['grid_hosts']);
  return $row;
 }
 public static function page(\PDO $db,int $tenant,int $user,int $project,int $page=1,string $service='all',
  string $state='all',string $sort='newest',string $q='',?int $urlId=null,string $lang='en',?int $snapshot=null):array {
  LocalReportStore::project($db,$tenant,$user,$project);
  $labels=Text::history($lang);
  if($page<1||$page>100000||($state!=='all'&&!isset($labels['states'][$state]))
   ||($snapshot!==null&&$snapshot<1))
   throw new \InvalidArgumentException('INVALID_FILTER');
  $catalog=Catalog::all();
  if($service!=='all'&&!isset($catalog[$service]))throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  $filter=HistoryFilters::compile($lang,$q,$sort);
  $where=' WHERE tenant_id=? AND project_id=? AND user_id=?';
  $params=[$tenant,$project,$user];
  if($urlId!==null){
   if($urlId<1)throw new \InvalidArgumentException('INVALID_URL');
   $where.=' AND url_id=?';
   $params[]=$urlId;
  }
  if($service!=='all'){$where.=' AND service_id=?';$params[]=$service;}
  if($state!=='all'){$where.=' AND state=?';$params[]=$state;}
  if($snapshot!==null){$where.=' AND id<=?';$params[]=$snapshot;}
  $where.=$filter['where'];
  array_push($params,...$filter['params']);
  // Freeze the upper ID across page changes, including sorts other than ID.
  $s=$db->prepare('SELECT COUNT(*) AS total, MAX(id) AS last_id FROM service_runs r'.$where);
  $s->execute($params);
  $bounds=$s->fetch(\PDO::FETCH_ASSOC);
  $total=(int)$bounds['total'];$last=(int)$bounds['last_id'];
  $pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
  if($snapshot===null){$where.=' AND id<=?';$params[]=$last;}
  $order=$filter['order'];
  array_push($params,...$filter['orderParams']);
  $s=$db->prepare('SELECT id,service_id,source,state,created_at,issues FROM service_runs r'.$where.' ORDER BY '.$order.' LIMIT 20 OFFSET '.(($page-1)*20));
  $s->execute($params);
  return ['items'=>$s->fetchAll(\PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>20,'snapshot'=>$last];
 }
}
