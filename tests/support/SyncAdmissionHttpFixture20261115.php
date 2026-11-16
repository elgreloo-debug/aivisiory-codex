<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/LocalAnalysis/SynchronousAnalysisGate.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);$db=AIVisiory\Infrastructure\Db::connect();if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
$path=getenv('AIVISIORY_BROWSER_FIXTURE_PATH');if(!is_string($path)||!preg_match('~^/tmp/aivisiory-browser-upload-[a-z0-9-]+\.json$~D',$path)||is_link($path))throw new RuntimeException('FIXTURE_PATH');$s=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$project=$s['projects'][0];$action=$argv[1]??'';
if($action==='row-hold'){$db->beginTransaction();$q=$db->prepare('SELECT project_id FROM project_memberships WHERE tenant_id=? AND project_id=? AND user_id=? FOR UPDATE');$q->execute([$s['tenant'],$project,$s['user']]);if(!$q->fetchColumn())throw new RuntimeException('FIXTURE_MEMBERSHIP');echo "ROW_HELD\n";flush();fgets(STDIN);$db->commit();exit;}
if($action==='held'){$schema=$db->query('SELECT DATABASE()')->fetchColumn();$name='aivisiory:sync:'.substr(hash('sha256',$schema.':'.$s['tenant'].':'.$project),0,40);$q=$db->prepare('SELECT IS_USED_LOCK(?)');$q->execute([$name]);echo json_encode(['held'=>$q->fetchColumn()!==null]);exit;}
if($action==='count'){$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$s['tenant']]);echo json_encode(['reports'=>(int)$q->fetchColumn()]);exit;}
if($action==='release-own-report-job'){
 $id=filter_var($argv[2]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new RuntimeException('FIXTURE_REPORT_ID');$q=$db->prepare('SELECT id FROM service_runs WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?');$q->execute([$id,$s['tenant'],$project,$s['user']]);if(!$q->fetchColumn())throw new RuntimeException('FIXTURE_REPORT_NOT_OWNED');$job='report-'.$id;
 $q=$db->prepare('SELECT status FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=?');$q->execute([$s['user'],$project,$job]);if($q->fetchColumn()!=='VALIDATED')throw new RuntimeException('FIXTURE_JOB_NOT_SAFE_TO_REMOVE');$q=$db->prepare('SELECT COUNT(*) FROM offline_job_billing_links WHERE user_id=? AND project_id=? AND job_id=?');$q->execute([$s['user'],$project,$job]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('FIXTURE_JOB_HAS_FINANCIAL_LINK');
 foreach(['offline_analysis_job_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=? AND job_id=?')->execute([$s['user'],$project,$job]);echo '{"released":true}';exit;
}
if($action==='release-own-report'){
 $id=filter_var($argv[2]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)throw new RuntimeException('FIXTURE_REPORT_ID');
 $target=isset($argv[3])?filter_var($argv[3],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):$project;if(!in_array($target,$s['projects'],true))throw new RuntimeException('FIXTURE_PROJECT_NOT_OWNED');
 $q=$db->prepare('DELETE FROM service_runs WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?');$q->execute([$id,$s['tenant'],$target,$s['user']]);if($q->rowCount()!==1)throw new RuntimeException('FIXTURE_REPORT_NOT_OWNED');echo '{"released":true}';exit;
}
if($action==='urls'){$ids=[];for($i=0;$i<2;$i++){$url='https://large.example/sync-'.$i;$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$s['tenant'],$project,$url,hash('sha256',$url,true)]);$ids[]=(int)$db->lastInsertId();}echo json_encode(['url_ids'=>$ids]);exit;}
if(in_array($action,['worker-hold','worker-stop'],true)){
 require_once __DIR__.'/../../src/Services/MySqlOfflineJobRepository.php';
 $job='http-sync-budget-'.$project;$repo=AIVisiory\Services\MySqlOfflineJobRepository::class;
 if($action==='worker-hold'){$repo::create($db,$s['user'],$project,AIVisiory\Services\OfflineJobLifecycle::create($job,'metadata'));$repo::advance($db,$s['user'],$project,$job,0,'VALIDATED');$repo::advance($db,$s['user'],$project,$job,1,'RUNNING');}
 else{$repo::advance($db,$s['user'],$project,$job,2,'FAILED','TEST_CONFIRMED_NO_PROCESS');$db->prepare('DELETE FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=?')->execute([$s['user'],$project,$job]);}
 echo json_encode(['state'=>$action]);exit;
}
if($action==='cleanup'){$db->prepare('DELETE FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=?')->execute([$s['user'],$project,'http-sync-budget-'.$project]);}
if($action==='cleanup'){foreach(['service_runs','page_set_reports','local_page_reports','project_urls','user_notifications'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE tenant_id=?')->execute([$s['tenant']]);echo '{"cleaned":true}';exit;}
throw new RuntimeException('FIXTURE_ACTION');
