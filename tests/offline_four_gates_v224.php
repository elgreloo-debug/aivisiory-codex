<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/Finance/WalletWorkflow.php';
require_once __DIR__.'/../src/Platform/ProviderResponseNormalizer.php';
require_once __DIR__.'/../src/Platform/ProviderProtocolContracts.php';
use AIVisiory\Security\Security;
use AIVisiory\Finance\WalletWorkflow;
use AIVisiory\Platform\ProviderResponseNormalizer as Normalizer;
use AIVisiory\Platform\ProviderProtocolContracts as Contracts;
$pass=0;
function ok(bool $condition,string $name):void{global $pass;if(!$condition)throw new RuntimeException('FAIL '.$name);$pass++;echo "PASS $name\n";}
function rejects(callable $fn,string $name):void{try{$fn();}catch(Throwable){ok(true,$name);return;}ok(false,$name);}
// Identity isolation: untrusted session IDs, missing tenants, negative IDs.
rejects(fn()=>Security::requireIdentity(['user_id'=>1]),'tenant missing denied');
rejects(fn()=>Security::requireIdentity(['user_id'=>'1','tenant_id'=>2]),'string identity denied');
rejects(fn()=>Security::requireIdentity(['user_id'=>1,'tenant_id'=>0]),'invalid tenant denied');
ok(Security::requireIdentity(['user_id'=>5,'tenant_id'=>8])===['user_id'=>5,'tenant_id'=>8],'typed tenant identity accepted');
// Fail-closed URL/project authorization with invalid identifiers (no database required).
$db=(new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
ok(!Security::projectAccess($db,1,1,0),'invalid project denied without query');
ok(!Security::urlAccess($db,1,1,-4),'invalid URL denied without query');
// Deterministic fake PDO for authorization SQL scope, without a database driver.
class ScopedStatement extends PDOStatement {
 public array $params=[];
 public function execute(?array $params=null):bool{$this->params=$params??[];return true;}
 public function fetchColumn(int $column=0):mixed{
  $p=$this->params;
  return (($p['t']??null)===8 && ($p['u']??null)===5 && ($p['p']??null)===11)?1:false;
 }
}
class ScopedPDO extends PDO {
 public string $lastSql='';
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{$this->lastSql=$query;return new ScopedStatement();}
}
$scoped=new ScopedPDO();
ok(Security::projectAccess($scoped,8,5,11),'project member authorized for own tenant');
ok(!Security::projectAccess($scoped,9,5,11),'cross tenant project access denied');
ok(!Security::projectAccess($scoped,8,6,11),'other user project access denied');
ok(str_contains($scoped->lastSql,'tenant_id'),'authorization query tenant scoped');
// Finance invariant, state-machine and exact integer-cent accounting.
ok(WalletWorkflow::reserve(1000,600)===['available_cents'=>400,'reserved_cents'=>600],'reserve conserves cents');
ok(WalletWorkflow::settle(600,440)===['charged_cents'=>440,'released_cents'=>160],'settlement conserves cents');
rejects(fn()=>WalletWorkflow::reserve(100,101),'overspend rejected');
rejects(fn()=>WalletWorkflow::settle(100,101),'overcharge rejected');
rejects(fn()=>WalletWorkflow::transition('CLOSED','RESERVED'),'closed cannot restart');
rejects(fn()=>WalletWorkflow::assertCurrency('EUR'),'non USD rejected');
// Mock provider payloads. No external calls and no credentials.
$cases=[
 ['groq',200,'{"choices":[{"message":{"content":"ok"}}],"usage":{"total_tokens":5}}',true],
 ['anthropic',200,'{"content":[{"type":"text","text":"ok"}],"usage":{"input_tokens":2,"output_tokens":3}}',true],
 ['dataforseo',200,'{"status_code":20000,"tasks":[{"status_code":20000,"result":[]}]}',true],
 ['google_gsc',200,'{"rows":[]}',true],
 ['google_ga4',200,'{"rows":[]}',true],
 ['pagespeed',200,'{"lighthouseResult":{}}',true],
 ['paypal',200,'{"access_token":"FAKE_TEST_TOKEN"}',true],
 ['groq',429,'{"error":{"message":"rate limited"}}',false],
 ['dataforseo',200,'{"status_code":20000,"tasks":[{"status_code":40000,"status_message":"task error"}]}',false],
];
foreach($cases as [$provider,$status,$payload,$expected]){
 $response=Normalizer::normalize($provider,$status,$payload);
 ok($response['ok']===$expected,'mock '.$provider.' HTTP '.$status.' expected '.($expected?'success':'failure'));
}
rejects(fn()=>Normalizer::normalize('groq',200,'not-json'),'invalid JSON rejected');
rejects(fn()=>Normalizer::normalize('groq',200,'{}'),'missing provider fields rejected');
ok(!Contracts::retryDecision('groq',429,true,false),'metered Groq generation is not automatically retried');
ok(Contracts::retryDecision('google_gsc',429,true,false),'read-only Google request may retry');
ok(!Contracts::retryDecision('paypal',503,false,true),'payment write not blindly retried');
echo "TOTAL $pass PASS\n";
