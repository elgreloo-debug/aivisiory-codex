<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/NativeImport.php';
require_once __DIR__.'/Store.php';
require_once __DIR__.'/../Services/OfflineJobQueue.php';
use AIVisiory\Services\OfflineJobLifecycle as Lifecycle;
use AIVisiory\Services\OfflineJobQueue as Queue;
use AIVisiory\Security\Security;
/** Report-bound local jobs. Preparing a job never reserves or charges funds. */
final class JobBridge {
 public static function prepare(\PDO $db,int $tenant,int $user,int $project,int $reportId,array $data,string $lang='en'):array {
  if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');
  $lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($lang);Input::clean($data);
  $gate=\AIVisiory\Services\ProjectQueueLimits::begin($db,'offline',$project);
  try {
   Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
   $q=$db->prepare('SELECT service_id,url_id,input_sha256,analyzer_version,state FROM service_runs WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? FOR UPDATE');
   $q->execute([$reportId,$tenant,$project,$user]);$source=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$source)throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
   if($source['state']!=='PARTIAL')throw new \DomainException('REPORT_HAS_NO_ANALYSIS');
   $service=$source['service_id'];$data=ServiceInputProtocol::normalize($service,$data);$method=Executor::version($service,$data);
   if($source['analyzer_version']!==$method)throw new \DomainException('REPORT_METHOD_CHANGED');
   $urlId=$source['url_id']===null?null:(int)$source['url_id'];$context=[];
   if($urlId!==null){$q=$db->prepare('SELECT url FROM project_urls WHERE id=? AND tenant_id=? AND project_id=? FOR UPDATE');$q->execute([$urlId,$tenant,$project]);$context['url']=$q->fetchColumn();if(!is_string($context['url']))throw new \RuntimeException('FORBIDDEN');}
   $digest=hash('sha256',\AIVisiory\Serialization\Json::encode([$service,$urlId,$context['url']??null,$data,$lang,$method],JSON_THROW_ON_ERROR),true);
   if(!hash_equals($source['input_sha256'],$digest))throw new \DomainException('REPORT_INPUT_MISMATCH');
   $jobId='report-'.$reportId;
   $q=$db->prepare('SELECT snapshot_json FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$q->execute([$user,$project,$jobId]);$old=$q->fetchColumn();
   if(is_string($old)){$db->commit();return Lifecycle::decodeSnapshot($old);}
   if(in_array($service,['reports','seo_copilot','fix_verification'],true)&&$data!==[]){
    $reference=Store::get($db,$tenant,$user,$project,Input::integer($data['report_id']??null,1));
    if($service==='fix_verification'){
     if(($reference['result']['url']??null)!==($context['url']??null))throw new \InvalidArgumentException('BASELINE_URL_MISMATCH');
    }else{
     if($urlId!==null&&((int)$reference['url_id']!==$urlId||$reference['page_url']!==$context['url']
         ||($reference['result']['url']??$context['url'])!==$context['url']))throw new \InvalidArgumentException('SELECTED_PAGE_MISMATCH');
     $context['stored_page_scope']=$urlId!==null&&($reference['result']['url']??null)===$context['url'];
    }
    $context['report']=$reference;
   }
   if($service==='history'){
    $context['records']=Store::page($db,$tenant,$user,$project,urlId:$urlId)['items'];
    $context['stored_page_scope']=$urlId!==null;
   }
   // Freeze the authorized context, including baseline/history, at preparation time.
   $input=Queue::encodeInput(['workbench_version'=>$method,'report_id'=>$reportId,'data'=>$data,'lang'=>$lang,'context'=>$context]);
   \AIVisiory\Services\ProjectQueueLimits::capacity($db,'offline',$project,false);$record=Lifecycle::advance(Lifecycle::create($jobId,$service),'VALIDATED');
   $q=$db->prepare('INSERT INTO offline_analysis_jobs(user_id,project_id,job_id,service_id,status,revision,snapshot_json) VALUES(?,?,?,?,?,?,?)');
   $q->execute([$user,$project,$jobId,$service,'VALIDATED',1,Lifecycle::encodeSnapshot($record)]);
   Queue::persistInput($db,$user,$project,$jobId,$input);
   $db->commit();return $record;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{\AIVisiory\Services\ProjectQueueLimits::release($db,$gate);}
 }
 /** Called only by the trusted worker on durable report-prefixed jobs. */
 public static function execute(array $record,array $input,int $project):array {
  Lifecycle::validate($record);if($record['status']!=='RUNNING')throw new \DomainException('JOB_NOT_RUNNING');
  if(!is_array($input['data']??null)||!is_array($input['context']??null)||($input['workbench_version']??null)!==Executor::version($record['service'],$input['data'])||$record['job_id']!=='report-'.($input['report_id']??''))throw new \DomainException('INVALID_REPORT_JOB');
  $result=Executor::run($record['service'],$input['data'],$project,$input['lang'],$input['context']);
  if($result['status']!=='PARTIAL')throw new \DomainException('ANALYSIS_NOT_PERFORMED');
  return $result;
 }
}
