<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Services/QueueHealth.php';
require_once __DIR__.'/../../src/Services/MySqlOfflineJobRepository.php';
require_once __DIR__.'/../../src/Operations/AlertSpool.php';
use AIVisiory\Services\{QueueHealth as H,MySqlOfflineJobRepository as R,OfflineJobLifecycle as L};
use AIVisiory\Operations\AlertSpool as A;
$f=new LargeDatasetFixture();$db=$f->db;$u=$f->user;$p=$f->projects[0];$n=0;$wallet=0;$alerts=sys_get_temp_dir().'/aiv-monitor-'.bin2hex(random_bytes(8));mkdir($alerts,0700);
function mon(bool $v,string $name):void{global $n;if(!$v)throw new RuntimeException($name);$n++;}
function notice(array $h,string $type):void{global $alerts;$h['secret']='SYNTHETIC_PRIVATE_SENTINEL';$h['url']='https://private.invalid/source';$r=A::record($alerts,$h);mon($r['emitted'],'transition emitted');mon(!A::record($alerts,$h)['emitted'],'unchanged signal deduplicated');$events=file($alerts.'/alerts.jsonl');$e=json_decode(end($events),true);mon($e['type']===$type,'correct transition');mon((fileperms($alerts.'/alerts.jsonl')&0777)===0600,'private alert');$text=file_get_contents($alerts.'/alerts.jsonl');mon(!str_contains($text,'SYNTHETIC_PRIVATE_SENTINEL')&&!str_contains($text,'private.invalid'),'allowlisted safe payload');}
try{
 $base=H::inspect($db);if($base['requires_attention'])throw new RuntimeException('QUIET_DISPOSABLE_BASELINE_REQUIRED');notice($base,'QUEUE_RECOVERED');
 $id='monitor-'.bin2hex(random_bytes(8));$job=R::create($db,$u,$p,L::create($id,'metadata'));$job=R::advance($db,$u,$p,$id,0,'VALIDATED');
 $db->prepare('UPDATE offline_analysis_jobs SET created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1800 SECOND) WHERE job_id=? AND user_id=?')->execute([$id,$u]);$h=H::inspect($db);mon($h['oldest_pending_seconds']>=1800&&$h['requires_attention'],'old pending detected');notice($h,'QUEUE_ATTENTION');
 $job=R::advance($db,$u,$p,$id,1,'RUNNING');$db->prepare('UPDATE offline_analysis_jobs SET updated_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1800 SECOND) WHERE job_id=? AND user_id=?')->execute([$id,$u]);$h=H::inspect($db);mon($h['stale_running']===$base['stale_running']+1,'stale running detected');notice($h,'QUEUE_ATTENTION');
 mon(R::read($db,$u,$p,$id)===$job,'monitor does not mutate job');
 $job=R::advance($db,$u,$p,$id,2,'FAILED','TEST_STOP_CONFIRMED');$db->prepare("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD')")->execute([$u]);$wallet=(int)$db->lastInsertId();$db->prepare("INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,state) VALUES(?,'metadata',?,'{}',125,'RUNNING')")->execute([$wallet,bin2hex(random_bytes(16))]);$op=(int)$db->lastInsertId();$db->prepare('INSERT INTO offline_job_billing_links(user_id,project_id,job_id,operation_id) VALUES(?,?,?,?)')->execute([$u,$p,$id,$op]);
 $h=H::inspect($db);mon($h['terminal_unreconciled']===$base['terminal_unreconciled']+1,'terminal unresolved detected');notice($h,'QUEUE_ATTENTION');
 $db->prepare("UPDATE billable_operations SET state='REVIEW_REQUIRED' WHERE id=?")->execute([$op]);$h=H::inspect($db);mon($h['review_required']===$base['review_required']+1,'review detected');notice($h,'QUEUE_ATTENTION');
 $db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$u]);$db->prepare('DELETE FROM billable_operations WHERE id=?')->execute([$op]);$h=H::inspect($db);mon(!$h['requires_attention'],'explicit fixture resolution clears signals');notice($h,'QUEUE_RECOVERED');
 $groq=bin2hex(random_bytes(16));
 $db->prepare("INSERT INTO groq_execution_jobs(id,tenant_id,project_id,user_id,request_key,service_id,language,snapshot_json,snapshot_sha256,expires_at,state,confirmed_at,started_at) VALUES(?,?,?,?,?,'DEMO_MONITOR','en','{}',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY),'QUEUED',DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1800 SECOND),DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1800 SECOND))")->execute([$groq,$f->tenant,$p,$u,bin2hex(random_bytes(16)),hash('sha256','{}')]);
 $h=H::inspect($db);mon($h['oldest_pending_seconds']>=1800,'Groq backlog detected without provider');notice($h,'QUEUE_ATTENTION');
 $db->prepare("UPDATE groq_execution_jobs SET state='RUNNING' WHERE id=?")->execute([$groq]);$h=H::inspect($db);mon($h['stale_running']===$base['stale_running']+1,'Groq stale running detected');notice($h,'QUEUE_ATTENTION');
 $db->prepare("UPDATE groq_execution_jobs SET state='REVIEW_REQUIRED' WHERE id=?")->execute([$groq]);$h=H::inspect($db);mon($h['review_required']===$base['review_required']+1&&$h['terminal_unreconciled']===$base['terminal_unreconciled']+1,'Groq uncertainty detected');notice($h,'QUEUE_ATTENTION');
 $db->prepare('DELETE FROM groq_execution_jobs WHERE id=?')->execute([$groq]);notice(H::inspect($db),'QUEUE_RECOVERED');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Real MySQL offline stale/backlog/terminal-unresolved/review signals through private sanitized deduplicated local alert/recovery;no network delivery or financial mutation']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();$db->prepare('DELETE FROM groq_execution_jobs WHERE user_id=?')->execute([$u]);$db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$u]);if($wallet){$db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$wallet]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);}$db->prepare('DELETE FROM offline_analysis_jobs WHERE user_id=?')->execute([$u]);$f->cleanup();foreach(glob($alerts.'/*')?:[] as $file)unlink($file);rmdir($alerts);
}
