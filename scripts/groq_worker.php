<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/AI/GroqJobRuntime.php';
use AIVisiory\AI\GroqJobRuntime;use AIVisiory\Infrastructure\Db;
if(PHP_SAPI!=='cli')exit(1);
$args=array_slice($argv,1);$loop=in_array('--loop',$args,true);$recoverOnly=in_array('--recover',$args,true);$fixtures=array_values(array_filter($args,static fn($s)=>str_starts_with($s,'--fixture-response=')));$unknown=array_filter($args,static fn($s)=>!in_array($s,['--loop','--recover','--once'],true)&&!str_starts_with($s,'--fixture-response='));
$modes=array_filter($args,static fn($s)=>in_array($s,['--loop','--recover','--once'],true));
if($unknown||count($fixtures)>1||count($modes)>1||$fixtures&&$loop){fwrite(STDERR,"INVALID_WORKER_OPTIONS\n");exit(2);}
if(!GroqJobRuntime::visible()){echo "{\"state\":\"DISABLED\",\"production_enabled\":false}\n";exit(0);}
try{
 $transport=null;if($fixtures){if(getenv('AIVISIORY_GROQ_TEST_MODE')!=='YES')throw new LogicException('GROQ_TEST_TRANSPORT_FORBIDDEN');$path=substr($fixtures[0],strlen('--fixture-response='));if(!is_file($path)||is_link($path)||filesize($path)>262144)throw new InvalidArgumentException('INVALID_TEST_REPLY');$raw=file_get_contents($path);$transport=static fn()=> $raw;}
 $jobs=GroqJobRuntime::service(Db::connect());
 do{$recovery=$jobs->recover();$result=$recoverOnly?$recovery:$jobs->workNext($transport);echo json_encode(['time'=>gmdate('c'),'result'=>$result],JSON_THROW_ON_ERROR)."\n";if($loop)sleep(5);}while($loop);
}catch(Throwable $e){fwrite(STDERR,json_encode(['time'=>gmdate('c'),'event'=>'GROQ_WORKER_BLOCKED_OR_UNAVAILABLE','provider_outcome'=>'UNCONFIRMED'],JSON_THROW_ON_ERROR)."\n");exit(1);}
