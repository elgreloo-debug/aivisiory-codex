<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/AI/GroqJobService.php';require_once __DIR__.'/../../src/Services/OfflineJobQueue.php';require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';require_once __DIR__.'/../../src/Seo/SeoJobQueue.php';
require_once __DIR__.'/../../src/LocalAnalysis/SynchronousAnalysisGate.php';
use AIVisiory\LocalAnalysis\SynchronousAnalysisGate as H;
use AIVisiory\AI\{GroqJobService as G,GroqWorkbenchAdapter as A};use AIVisiory\Services\{OfflineJobQueue as O,MySqlOfflineJobRepository as R,OfflineJobLifecycle as L};use AIVisiory\Seo\SeoJobQueue as S;
function service(PDO $db,array $j):G{return new G($db,$j['client'],$j['provider'],str_repeat('s',64),true);}
function invoke(PDO $db,array $j):array {
 return match($j['kind']){
 'sync-claim'=>['lock'=>H::acquire($db,$j['tenant'],$j['user'],$j['project'])],
 'offline-enqueue'=>O::enqueue($db,$j['user'],$j['project'],$j['job'],['synthetic'=>true]),
 'offline-claim'=>O::claim($db,$j['user'],$j['project'],$j['job']),
 'seo-enqueue'=>['id'=>S::enqueue($db,$j['tenant'],$j['project'],$j['url'],$j['user'])],
 'seo-claim'=>['job'=>S::claim($db,$j['token'])],
 'groq-confirm'=>service($db,$j)->confirm($j['tenant'],$j['user'],$j['project'],$j['job'],$j['consent']),
 'groq-claim'=>service($db,$j)->execute($j['job'],static function(){throw new RuntimeException('INJECTED_UNCERTAIN_NO_NETWORK');}),
 default=>throw new LogicException('MODE')};
}
if(($argv[1]??'')==='--child'){
 $j=json_decode(file_get_contents($argv[2]),true,64,JSON_THROW_ON_ERROR);$db=AIVisiory\Infrastructure\Db::connect();echo "READY\n";flush();fgets(STDIN);
 try{$result=invoke($db,$j);echo json_encode(['result'=>$result]).PHP_EOL;flush();if($j['kind']==='sync-claim'){fgets(STDIN);H::release($db,$result['lock']);}}catch(Throwable $e){echo json_encode(['error'=>$e->getMessage(),'transaction'=>$db->inTransaction()]).PHP_EOL;flush();}exit;
}
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$n=0;$dir=sys_get_temp_dir().'/shared-budget-'.bin2hex(random_bytes(8));mkdir($dir,0700);$old=[];foreach(['AIVISIORY_ENV','AIVISIORY_PILOT_LIMITS','GROQ_API_KEY','GROQ_API_KEY_FILE'] as $key)$old[$key]=getenv($key);
function sb(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function denied(callable $fn,string $code):void{try{$fn();throw new LogicException('ACCEPTED');}catch(Throwable $e){sb($e->getMessage()===$code,'expected '.$code.' actual '.$e->getMessage());}}
try{
 putenv('AIVISIORY_ENV=test');putenv('AIVISIORY_PILOT_LIMITS=YES');putenv('GROQ_API_KEY_FILE');putenv('GROQ_API_KEY=gsk_'.str_repeat('x',32));
 $client=$dir.'/client.json';$provider=$dir.'/provider.json';$prices=[];foreach(A::SERVICES as $name)$prices[$name]=['verified'=>true,'billing_model'=>'FIXED_PRICE','currency'=>'USD','client_price_cents'=>20];file_put_contents($client,json_encode(['services'=>$prices]));file_put_contents($provider,json_encode(['provider'=>'groq','model'=>A::MODEL,'currency'=>'USD','status'=>'VERIFIED','verified_at'=>gmdate('Y-m-d\TH:i:s\Z'),'source_url'=>'https://groq.com/pricing','input_per_million_micro_usd'=>150000,'output_per_million_micro_usd'=>600000,'max_input_tokens'=>100000,'max_output_tokens'=>512]));chmod($client,0600);chmod($provider,0600);
 $common=['client'=>$client,'provider'=>$provider,'tenant'=>$f->tenant,'project'=>$f->projects[0],'user'=>$f->user];$g=service($db,$common);
 foreach([$f->user,$f->other] as $user)$db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',10000)")->execute([$user]);
 $wallets=function()use($db,$f){$q=$db->prepare('SELECT user_id,available_cents,reserved_cents FROM wallet_accounts WHERE user_id IN(?,?) ORDER BY user_id');$q->execute([$f->user,$f->other]);return $q->fetchAll(PDO::FETCH_ASSOC);};
 $reset=function()use($db,$f){foreach($f->projects as $p)foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_job_large_inputs','offline_analysis_jobs','seo_jobs','service_runs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM groq_execution_jobs WHERE tenant_id=?')->execute([$f->tenant]);foreach([$f->user,$f->other] as $u){$q=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=?');$q->execute([$u]);$wid=$q->fetchColumn();foreach(['wallet_ledger','billable_operations'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE wallet_id=?')->execute([$wid]);$db->prepare('UPDATE wallet_accounts SET available_cents=10000,reserved_cents=0 WHERE id=?')->execute([$wid]);}};
 $make=function(string $kind,int $user=0,int $project=0)use($db,$f,$common,$g){$j=$common;$j['user']=$user?:$f->user;$j['project']=$project?:$f->projects[0];$j['kind']=$kind;
  if($kind==='offline-enqueue'){$j['job']='mix-'.bin2hex(random_bytes(8));R::create($db,$j['user'],$j['project'],L::create($j['job'],'metadata'));}
  if($kind==='seo-enqueue'){$url='https://mixed.example/'.bin2hex(random_bytes(8));$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$j['tenant'],$j['project'],$url,hash('sha256',$url,true)]);$j['url']=(int)$db->lastInsertId();}
  if($kind==='groq-confirm'){$q=$g->quote($j['tenant'],$j['user'],$j['project'],'content',[['source'=>'USER_INPUT','observed_at'=>'2026-11-11T00:00:00Z','field'=>'page_description','value'=>-0.0]],bin2hex(random_bytes(16)));$j['job']=$q['job_id'];$j['consent']=$q['confirmation_token'];}
  return $j;};
 $counts=function(bool $active,int $project=0)use($db,$f){$p=$project?:$f->projects[0];$values=[];foreach([['offline_analysis_jobs','status',$active?['RUNNING']:['VALIDATED']],['seo_jobs','status',$active?['running']:['queued']],['groq_execution_jobs','state',$active?['RUNNING','REVIEW_REQUIRED']:['QUEUED']]] as [$table,$field,$states]){$q=$db->prepare('SELECT COUNT(*) FROM '.$table.' WHERE project_id=? AND '.$field.' IN('.implode(',',array_fill(0,count($states),'?')).')');$q->execute([$p,...$states]);$values[]=(int)$q->fetchColumn();}return array_sum($values);};
 $parallel=function(array $jobs)use($dir){$children=[];$results=[];try{foreach($jobs as $i=>$j){$path=$dir.'/input-'.$i.'.json';file_put_contents($path,json_encode($j));chmod($path,0600);$p=proc_open([PHP_BINARY,'-d','zend.exception_ignore_args=1',__FILE__,'--child',$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('SPAWN');stream_set_timeout($pipes[1],20);$children[]=[$p,$pipes];sb(trim((string)fgets($pipes[1]))==='READY','independent worker ready');}foreach($children as [$p,$pipes]){fwrite($pipes[0],"GO\n");fflush($pipes[0]);}foreach($children as [$p,$pipes]){$text=fgets($pipes[1]);$results[]=json_decode($text,true,64,JSON_THROW_ON_ERROR);}foreach($children as $i=>[$p,$pipes])if($jobs[$i]['kind']==='sync-claim'&&isset($results[$i]['result'])){fwrite($pipes[0],"RELEASE\n");fflush($pipes[0]);}foreach($children as [$p,$pipes])sb(stream_get_contents($pipes[2])==='','child no errors');return $results;}finally{foreach($children as [$p,$pipes]){foreach($pipes as $pipe)fclose($pipe);if(proc_get_status($p)['running'])proc_terminate($p);proc_close($p);}}};
 // Mixed admission across users/queues: exactly two win; rejected Groq quotes reserve nothing.
 $jobs=[];foreach(['offline-enqueue','seo-enqueue','groq-confirm','offline-enqueue','seo-enqueue','groq-confirm'] as $i=>$kind)$jobs[]=$make($kind,$i%2?$f->other:$f->user);$results=$parallel($jobs);$wins=0;$groqWins=0;
 foreach($results as $i=>$r){if(isset($r['result'])){$wins++;$groqWins+=(int)($jobs[$i]['kind']==='groq-confirm');if($jobs[$i]['kind']==='offline-enqueue')sb(R::read($db,$jobs[$i]['user'],$jobs[$i]['project'],$jobs[$i]['job'])['status']==='VALIDATED','offline admission persisted');else invoke($db,$jobs[$i]);}else sb(in_array($r['error'],['PROJECT_QUEUE_LIMIT','GROQ_PROJECT_QUEUE_LIMIT'],true)&&!$r['transaction'],'mixed refusal rolls back');}
 sb($wins===2&&$counts(false)===2,'only two total admissions despite six concurrent requests');sb(array_sum(array_column($wallets(),'reserved_cents'))===20*$groqWins,'only confirmed Groq winners reserve fixture money');sb(!$db->inTransaction(),'admission leaves no open transaction');$reset();
 // Each pair of queue types races for one common active slot.
 foreach([['offline-enqueue','seo-enqueue'],['offline-enqueue','groq-confirm'],['seo-enqueue','groq-confirm']] as $pair){$claims=[];
  foreach($pair as $i=>$kind){$j=$make($kind,$i?$f->other:$f->user);invoke($db,$j);$j['kind']=str_replace(['enqueue','confirm'],['claim','claim'],$j['kind']);$j['token']=bin2hex(random_bytes(32));$claims[]=$j;}
  $responses=$parallel($claims);sb($counts(true)===1&&$counts(false)===1,'mixed claim race has one active and one queued');
  foreach($claims as $i=>$j){$response=$responses[$i];if($j['kind']==='groq-claim'&&($response['result']['state']??null)==='QUEUED'){sb(!$response['result']['dispatched'],'blocked Groq never transports');$op=$g->status($f->tenant,$j['user'],$j['project'],$j['job'])['operation_id'];$q=$db->prepare('SELECT state FROM billable_operations WHERE id=?');$q->execute([$op]);sb($q->fetchColumn()==='RESERVED','blocked Groq operation not started');}if($j['kind']==='offline-claim'&&R::read($db,$j['user'],$j['project'],$j['job'])['status']==='VALIDATED')denied(fn()=>R::advance($db,$j['user'],$j['project'],$j['job'],1,'RUNNING'),'PROJECT_ACTIVE_LIMIT');}
  $released=false;
  foreach($claims as $j){
   if($j['kind']==='offline-claim'&&R::read($db,$j['user'],$j['project'],$j['job'])['status']==='RUNNING'){R::advance($db,$j['user'],$j['project'],$j['job'],2,'FAILED','TEST_CONFIRMED_STOP');$released=true;}
   if($j['kind']==='seo-claim'){$q=$db->prepare("SELECT id FROM seo_jobs WHERE worker_token=? AND status='running'");$q->execute([$j['token']]);$id=$q->fetchColumn();if($id){S::finish($db,(int)$id,$j['token'],null,'TEST_NO_FETCH');$released=true;}}
  }
  if($released){foreach($claims as $j){if($j['kind']==='groq-claim'&&$g->status($f->tenant,$j['user'],$j['project'],$j['job'])['state']==='QUEUED')invoke($db,$j);if($j['kind']==='offline-claim'&&R::read($db,$j['user'],$j['project'],$j['job'])['status']==='VALIDATED')invoke($db,$j);if($j['kind']==='seo-claim')invoke($db,$j);}sb($counts(true)===1&&$counts(false)===0,'confirmed terminal frees slot across queue types');}
  $reset();
 }
 // Uncertain Groq work holds the shared slot; another project still progresses.
 $j=$make('groq-confirm');invoke($db,$j);$j['kind']='groq-claim';sb(invoke($db,$j)['state']==='REVIEW_REQUIRED','injected uncertain outcome holds active budget');$off=$make('offline-enqueue');invoke($db,$off);denied(fn()=>O::claim($db,$off['user'],$off['project'],$off['job']),'PROJECT_ACTIVE_LIMIT');
 $queued=$make('groq-confirm');invoke($db,$queued);$balance=$wallets();$blocked=$make('groq-confirm');denied(fn()=>invoke($db,$blocked),'GROQ_PROJECT_QUEUE_LIMIT');sb($wallets()===$balance,'mixed budget refusal changes no wallet');sb($g->status($f->tenant,$blocked['user'],$blocked['project'],$blocked['job'])['operation_id']===null,'no operation created for rejected confirm');
 $other=$make('seo-enqueue',0,$f->projects[1]);invoke($db,$other);$token=bin2hex(random_bytes(32));$claimed=S::claim($db,$token);sb((int)$claimed['project_id']===$f->projects[1],'SEO skips shared-busy project');S::finish($db,(int)$claimed['id'],$token,null,'TEST_NO_FETCH');
 $other=$make('groq-confirm',0,$f->projects[1]);invoke($db,$other);$next=$g->workNext(static function(){throw new RuntimeException('INJECTED_UNCERTAIN_NO_NETWORK');});sb($next['job_id']===$other['job']&&$next['state']==='REVIEW_REQUIRED','Groq skips blocked old project and progresses another');sb($counts(true)===1&&$counts(true,$f->projects[1])===1,'projects have independent active budgets');$reset();
 // Real concurrent sync-vs-worker admissions. Sync child holds its slot until both outcomes are observed.
 foreach(['offline-enqueue','seo-enqueue','groq-confirm'] as $kind)foreach([false,true] as $reverse){
  $j=$make($kind);invoke($db,$j);$j['kind']=str_replace(['enqueue','confirm'],['claim','claim'],$kind);$j['token']=bin2hex(random_bytes(32));
  $sync=$common+['kind'=>'sync-claim'];$jobs=$reverse?[$j,$sync]:[$sync,$j];$responses=$parallel($jobs);$syncResult=$responses[$reverse?1:0];$active=$counts(true);
  if(isset($syncResult['result'])){sb($active===0&&$counts(false)===1,'sync winner excludes worker '.$kind);}
  else{sb($syncResult['error']==='SYNCHRONOUS_ANALYSIS_BUSY'&&$active===1,'worker winner excludes sync '.$kind);}
  sb(!$db->inTransaction(),'race leaves no transaction');$reset();
 }
 $sync=H::acquire($db,$f->tenant,$f->user,$f->projects[0]);
 try{$off=$make('offline-enqueue');invoke($db,$off);denied(fn()=>O::claim($db,$off['user'],$off['project'],$off['job']),'PROJECT_ACTIVE_LIMIT');sb(R::read($db,$off['user'],$off['project'],$off['job'])['status']==='VALIDATED','sync refusal keeps offline queued');}
 finally{H::release($db,$sync);}
 O::claim($db,$off['user'],$off['project'],$off['job']);sb($counts(true)===1,'release permits offline claim');$reset();
 // A held HTTP slot allows enqueueing but blocks claims and SQL candidate selection across all queues.
 $sync=H::acquire($db,$f->tenant,$f->user,$f->projects[0]);
 try{
  foreach(['seo-enqueue','groq-confirm'] as $kind){$j=$make($kind);invoke($db,$j);$queue=$kind==='seo-enqueue'?'seo':'groq';sb($db->query(AIVisiory\Services\ProjectQueueLimits::candidateSql($queue))->fetchColumn()===false,'candidate excludes held sync '.$queue);}
  $balance=$wallets();$r=$g->workNext(static function(){throw new LogicException('MUST_NOT_TRANSPORT');});sb(($r['state']??null)!=='REVIEW_REQUIRED'&&$wallets()===$balance,'sync hold never starts financial operation');
  sb(S::claim($db,bin2hex(random_bytes(32)))===null,'SEO idle while sync held');
  $other=$make('seo-enqueue',0,$f->projects[1]);invoke($db,$other);$token=bin2hex(random_bytes(32));$claimed=S::claim($db,$token);sb((int)$claimed['project_id']===$f->projects[1],'SEO skips synchronous busy project');S::finish($db,(int)$claimed['id'],$token,null,'TEST_NO_FETCH');
  $other=$make('groq-confirm',0,$f->projects[1]);invoke($db,$other);$next=$g->workNext(static function(){throw new RuntimeException('INJECTED_UNCERTAIN_NO_NETWORK');});sb($next['job_id']===$other['job']&&$next['state']==='REVIEW_REQUIRED','Groq skips synchronous busy project');

 }finally{H::release($db,$sync);}$reset();
 foreach(['offline-enqueue','seo-enqueue','groq-confirm'] as $kind){$j=$make($kind);invoke($db,$j);$j['kind']=str_replace(['enqueue','confirm'],['claim','claim'],$kind);$j['token']=bin2hex(random_bytes(32));invoke($db,$j);denied(fn()=>H::acquire($db,$f->tenant,$f->user,$f->projects[0]),'SYNCHRONOUS_ANALYSIS_BUSY');$reset();}
 // Flag off retains independent legacy policy.
 putenv('AIVISIORY_PILOT_LIMITS=NO');foreach(['offline-enqueue','seo-enqueue','groq-confirm'] as $kind){$j=$make($kind);invoke($db,$j);$j['kind']=str_replace(['enqueue','confirm'],['claim','claim'],$kind);$j['token']=bin2hex(random_bytes(32));invoke($db,$j);}sb($counts(true)===3,'flag off preserves legacy independent queues');$reset();
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual disposable MySQL mixed admission/claim races across three queues/two users;sync-worker races and held-slot exclusion,shared review hold,financial refusal,replay,other-project progress,legacy off;injected transport only']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();if(isset($reset))$reset();foreach($f->projects as $p)$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$p]);foreach([$f->user,$f->other] as $u)$db->prepare('DELETE FROM wallet_accounts WHERE user_id=?')->execute([$u]);$f->cleanup();foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);foreach($old as $key=>$value)$value===false?putenv($key):putenv($key.'='.$value);
}
