<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/Services/QueueHealth.php';
require_once __DIR__.'/../../src/Operations/AlertSpool.php';
use AIVisiory\Services\QueueHealth as H;
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$url=null;$ids=[];$alerts=sys_get_temp_dir().'/seo-health-alerts-'.bin2hex(random_bytes(8));mkdir($alerts,0700);
function qhs(bool $b,string $why):void{global $n;if(!$b)throw new RuntimeException($why);$n++;}
try{
 $before=H::inspect($db);$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$f->projects[0],'https://example.com/health',hash('sha256','https://example.com/health',true)]);$url=(int)$db->lastInsertId();
 foreach(['queued','running'] as $state){$db->prepare('INSERT INTO seo_jobs(tenant_id,project_id,url_id,user_id,status,created_at,updated_at) VALUES(?,?,?,?,?,DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1800 SECOND),DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1800 SECOND))')->execute([$f->tenant,$f->projects[0],$url,$f->user,$state]);$ids[]=(int)$db->lastInsertId();}
 $snapshot=$db->query('SELECT id,status,created_at,updated_at FROM seo_jobs WHERE id IN ('.implode(',',$ids).') ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$h=H::inspect($db);
 qhs($h['seo_counts']['queued']===($before['seo_counts']['queued']??0)+1,'queued counted');qhs($h['seo_counts']['running']===($before['seo_counts']['running']??0)+1,'running counted');qhs($h['seo_stale_running']===$before['seo_stale_running']+1,'SEO stale isolated');qhs($h['stale_running']===$before['stale_running']+1,'SEO stale aggregated');qhs($h['oldest_pending_seconds']>=1800,'old SEO pending age included');qhs($h['requires_attention']===true,'attention surfaced');qhs($db->query('SELECT id,status,created_at,updated_at FROM seo_jobs WHERE id IN ('.implode(',',$ids).') ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$snapshot,'health read only');
 $notice=\AIVisiory\Operations\AlertSpool::record($alerts,$h);qhs($notice['emitted']&&$notice['requires_attention'],'SEO issue emitted operational alert');$event=json_decode(file($alerts.'/alerts.jsonl')[0],true);qhs($event['type']==='QUEUE_ATTENTION','attention event type');qhs(!str_contains(file_get_contents($alerts.'/alerts.jsonl'),'https://'),'no job URL in alert');
 $db->beginTransaction();try{H::inspect($db);throw new LogicException('nested allowed');}catch(DomainException $e){qhs($e->getMessage()==='HEALTH_REQUIRES_OWN_SNAPSHOT'&&$db->inTransaction(),'caller transaction preserved');}finally{$db->rollBack();}
 $db->exec('UPDATE seo_jobs SET updated_at=UTC_TIMESTAMP() WHERE id='.(int)$ids[1]);$fresh=H::inspect($db);qhs($fresh['seo_stale_running']===$before['seo_stale_running'],'fresh running not stale');qhs($fresh['oldest_pending_seconds']>=1800&&$fresh['requires_attention'],'old queued still attention');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual MySQL SEO counts,stale/queued attention,read-only snapshot,no job mutation/retry']).PHP_EOL;
}finally{if($db->inTransaction())$db->rollBack();if($ids)$db->exec('DELETE FROM seo_jobs WHERE id IN ('.implode(',',$ids).')');if($url)$db->prepare('DELETE FROM project_urls WHERE id=?')->execute([$url]);$f->cleanup();foreach(glob($alerts.'/*') as $p)unlink($p);rmdir($alerts);}
