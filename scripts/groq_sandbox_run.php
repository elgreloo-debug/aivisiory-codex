<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/AI/GroqSandboxExecution.php';
if(PHP_SAPI!=='cli')exit(1);
try{
 if($argc!==2||!is_file($argv[1])||is_link($argv[1])||filesize($argv[1])>1048576)throw new InvalidArgumentException('INVALID_SANDBOX_FILE');
 $job=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
 if(!is_array($job)||($job['synthetic_fixture']??null)!==true)throw new InvalidArgumentException('SYNTHETIC_FIXTURE_REQUIRED');
 foreach(['tenant','user','project','test_quote_cents'] as $k)if(!is_int($job[$k]??null))throw new InvalidArgumentException('INVALID_SANDBOX_SCOPE');
 foreach(['service','request_key','response_json','lang'] as $k)if(!is_string($job[$k]??null))throw new InvalidArgumentException('INVALID_SANDBOX_VALUE');
 if(!is_array($job['facts']??null)||!is_array($job['pricing']??null))throw new InvalidArgumentException('INVALID_SANDBOX_VALUE');
 $reply=$job['response_json'];$result=AIVisiory\AI\GroqSandboxExecution::run(AIVisiory\Infrastructure\Db::connect(),$job['tenant'],$job['user'],$job['project'],$job['service'],$job['facts'],$job['request_key'],$job['pricing'],$job['test_quote_cents'],static fn()=> $reply,$job['lang']);
 echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";exit($result['state']==='CHARGED'?0:2);
}catch(Throwable $e){fwrite(STDERR,"GROQ_SANDBOX_REJECTED\n");exit(1);}
