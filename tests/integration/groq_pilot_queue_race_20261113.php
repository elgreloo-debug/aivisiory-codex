<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/AI/GroqJobService.php';
use AIVisiory\AI\{GroqJobService as Jobs,GroqWorkbenchAdapter as A};use AIVisiory\Finance\WalletReservationRepository as W;use AIVisiory\ServiceWorkbench\Store;
$n=0;function jc(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}function jcFail(callable $fn,string $code):void{try{$fn();throw new LogicException('invalid job operation accepted');}catch(Throwable $e){jc($e->getMessage()===$code,'error '.$code.' actual '.$e->getMessage());}}
function jobReply(?string $id=null):string{return json_encode(['id'=>$id??'chatcmpl-'.bin2hex(random_bytes(16)),'object'=>'chat.completion','model'=>A::MODEL,'choices'=>[['index'=>0,'finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>json_encode(['findings'=>[['finding'=>'Review supplied field','evidence_refs'=>['fact_0'],'confidence'=>'LOW','recommendation'=>'Review the supplied observation','verification_method'=>'Compare the field with its source']]])]]],'usage'=>['prompt_tokens'=>100,'completion_tokens'=>50,'total_tokens'=>150]],JSON_THROW_ON_ERROR);}
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$dir=sys_get_temp_dir().'/groq-job-test-'.bin2hex(random_bytes(8));mkdir($dir,0700);$oldPilot=getenv('AIVISIORY_PILOT_LIMITS');$oldEnv=getenv('AIVISIORY_ENV');$oldKey=getenv('GROQ_API_KEY');$oldFile=getenv('GROQ_API_KEY_FILE');$calls=0;
try{
 putenv('AIVISIORY_ENV=test');putenv('GROQ_API_KEY_FILE');putenv('GROQ_API_KEY=gsk_'.str_repeat('x',32));$services=[];foreach(A::SERVICES as $s)$services[$s]=['verified'=>true,'billing_model'=>'FIXED_PRICE','currency'=>'USD','client_price_cents'=>20];$client=$dir.'/client.json';$provider=$dir.'/provider.json';file_put_contents($client,json_encode(['services'=>$services]));file_put_contents($provider,json_encode(['provider'=>'groq','model'=>A::MODEL,'currency'=>'USD','status'=>'VERIFIED','verified_at'=>gmdate('Y-m-d\TH:i:s\Z'),'source_url'=>'https://groq.com/pricing','input_per_million_micro_usd'=>150000,'output_per_million_micro_usd'=>600000,'max_input_tokens'=>100000,'max_output_tokens'=>512]));chmod($client,0600);chmod($provider,0600);$jobs=new Jobs($db,$client,$provider,str_repeat('s',64),true);
 $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',10000)")->execute([$f->user]);$facts=[['source'=>'USER_INPUT','observed_at'=>'2026-11-11T00:00:00Z','field'=>'page_description','value'=>-0.0]];
 $make=function(string $s='content')use($jobs,$f,$p,$facts){return $jobs->quote($f->tenant,$f->user,$p,$s,$facts,bin2hex(random_bytes(16)));};
 $send=function($template,$key)use(&$calls){$calls++;\AIVisiory\AI\GroqIntegrationContract::inspectRequest($template);jc($template['body']['max_tokens']===512&&str_starts_with($key,'gsk_'),'bounded transport and runtime key');return jobReply();};
 putenv('AIVISIORY_PILOT_LIMITS=YES');$db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',10000)")->execute([$f->other]);
 $worker=$dir.'/worker.php';$root=realpath(__DIR__.'/../..');
 $code=<<<'WORKER'
<?php
require $argv[1].'/src/Db.php';require $argv[1].'/src/AI/GroqJobService.php';
$j=json_decode(file_get_contents($argv[2]),true,64,JSON_THROW_ON_ERROR);$jobs=new AIVisiory\AI\GroqJobService(AIVisiory\Infrastructure\Db::connect(),$j['client'],$j['provider'],str_repeat('s',64),true);
echo "READY\n";flush();fgets(STDIN);
try{
 if($j['mode']==='confirm')$r=$jobs->confirm($j['tenant'],$j['user'],$j['project'],$j['id'],$j['token']);
 else $r=$jobs->execute($j['id'],function()use($j){file_put_contents($j['counter'],"CALL\n",FILE_APPEND|LOCK_EX);$deadline=microtime(true)+10;while(!file_exists($j['release'])){if(microtime(true)>$deadline)throw new RuntimeException('TEST_BARRIER_TIMEOUT');usleep(10000);}return $j['reply'];});
 echo json_encode($r);
}catch(Throwable $e){echo json_encode(['error'=>$e->getMessage()]);}
WORKER;
 file_put_contents($worker,$code);chmod($worker,0600);
 $parallel=function(array $entries,string $mode)use($dir,$root,$worker,$client,$provider,$f,$p){
  $children=[];$counter=$dir.'/calls';$release=$dir.'/release';if(is_file($counter))unlink($counter);if(is_file($release))unlink($release);
  try{
   foreach($entries as $i=>$entry){$path=$dir.'/child-'.$i.'.json';$data=$entry+['tenant'=>$f->tenant,'project'=>$p,'mode'=>$mode,'client'=>$client,'provider'=>$provider,'counter'=>$counter,'release'=>$release,'reply'=>jobReply()];file_put_contents($path,json_encode($data));chmod($path,0600);$process=proc_open(['php','-d','zend.exception_ignore_args=1',$worker,$root,$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process))throw new RuntimeException('WORKER_START');stream_set_timeout($pipes[1],15);$children[]=[$process,$pipes];jc(trim(fgets($pipes[1]))==='READY','independent worker ready');}
   foreach($children as [$process,$pipes]){fwrite($pipes[0],"GO\n");fflush($pipes[0]);}
   if($mode==='execute'){
    $seen=false;for($i=0;$i<250;$i++){clearstatcache();$calls=is_file($counter)?substr_count(file_get_contents($counter),"CALL\n"):0;$finished=0;foreach($children as [$process])if(!proc_get_status($process)['running'])$finished++;if($calls===1&&$finished>=1){$seen=true;break;}usleep(20000);}
    jc($seen,'one worker remains at provider barrier while competing worker finishes');jc(substr_count(file_get_contents($counter),"CALL\n")===1,'exactly one injected provider call while contested');file_put_contents($release,'GO');
   }
   $results=[];foreach($children as [$process,$pipes]){$text=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);jc($err==='','no worker errors');$results[]=json_decode($text,true,64,JSON_THROW_ON_ERROR);}return $results;
  }finally{file_put_contents($release,'GO');foreach($children as [$process,$pipes]){foreach($pipes as $pipe)fclose($pipe);if(proc_get_status($process)['running'])proc_terminate($process);proc_close($process);}}
 };
 $entries=[];for($i=0;$i<4;$i++){$user=$i%2===0?$f->user:$f->other;$q=$jobs->quote($f->tenant,$user,$p,'content',$facts,bin2hex(random_bytes(16)));$entries[]=['user'=>$user,'id'=>$q['job_id'],'token'=>$q['confirmation_token']];}
 $responses=$parallel($entries,'confirm');$winners=[];foreach($responses as $i=>$r)if(($r['state']??null)==='QUEUED')$winners[]=$entries[$i];
 jc(count($winners)===2,'four cross-user admissions yield two queued');jc(count(array_filter($responses,fn($r)=>($r['error']??null)==='GROQ_PROJECT_QUEUE_LIMIT'))===2,'remaining two denied at project capacity');
 $q=$db->prepare('SELECT SUM(reserved_cents),SUM(available_cents) FROM wallet_accounts WHERE user_id IN(?,?)');$q->execute([$f->user,$f->other]);$wallet=$q->fetch(PDO::FETCH_NUM);jc((int)$wallet[0]===40&&(int)$wallet[1]===19960,'only two reservations across both wallets');
 $responses=$parallel($winners,'execute');jc(count(array_filter($responses,fn($r)=>($r['state']??null)==='SUCCEEDED'&&($r['dispatched']??false)))===1,'one winner executes');jc(count(array_filter($responses,fn($r)=>($r['state']??null)==='QUEUED'&&($r['blocked_by_project_limit']??false)&&!$r['dispatched']))===1,'one competing job remains safely queued');
 foreach($winners as $entry)if($jobs->status($f->tenant,$entry['user'],$p,$entry['id'])['state']==='QUEUED')jc($jobs->execute($entry['id'],$send)['state']==='SUCCEEDED','blocked job progresses after winner completes');
 $q->execute([$f->user,$f->other]);$wallet=$q->fetch(PDO::FETCH_NUM);jc((int)$wallet[0]===0&&(int)$wallet[1]===19960,'exact two synthetic settlements, no extra reserve');
 echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Four independent PHP confirm workers across two users/wallets; two execute workers with held fake-provider barrier; same project queue2/active1; no external calls']).PHP_EOL;

}finally{
 if($db->inTransaction())$db->rollBack();$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);$db->prepare('DELETE FROM groq_execution_jobs WHERE tenant_id=?')->execute([$f->tenant]);$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);foreach([$f->user,$f->other] as $user){$s=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=?');$s->execute([$user]);$wid=$s->fetchColumn();if($wid){foreach(['wallet_ledger','billable_operations'] as $t)$db->prepare('DELETE FROM '.$t.' WHERE wallet_id=?')->execute([$wid]);$db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wid]);}}$f->cleanup();$oldPilot===false?putenv('AIVISIORY_PILOT_LIMITS'):putenv('AIVISIORY_PILOT_LIMITS='.$oldPilot);foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);$oldEnv===false?putenv('AIVISIORY_ENV'):putenv('AIVISIORY_ENV='.$oldEnv);$oldKey===false?putenv('GROQ_API_KEY'):putenv('GROQ_API_KEY='.$oldKey);$oldFile===false?putenv('GROQ_API_KEY_FILE'):putenv('GROQ_API_KEY_FILE='.$oldFile);
}
