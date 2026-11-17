<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Store,Executor};
$n=0;$profiles=[];
function originCheck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function originOracle(array $r,array $expected):void{
 foreach($expected as $path=>$want){$actual=$r;foreach(explode('.',$path) as $key){originCheck(is_array($actual)&&array_key_exists($key,$actual),'missing '.$path);$actual=$actual[$key];}originCheck(is_int($want)||is_float($want)?(is_int($actual)||is_float($actual))&&abs($actual-$want)<1e-10:$actual===$want,'literal '.$path);}
}
function originRejected(callable $call,string $error):void{try{$call();throw new LogicException('UNEXPECTED_ACCEPT');}catch(InvalidArgumentException|DomainException $e){originCheck($e->getMessage()===$error,'expected '.$error);}}
$manifest=json_decode(file_get_contents(__DIR__.'/../../config/service_input_modes_20261106.json'),true,64,JSON_THROW_ON_ERROR);$row=array_values(array_filter($manifest['services'],static fn($r)=>$r['service_id']==='decline_detection'))[0];
originCheck(array_column($row['modes'],'id')===['observations','content_daily'],'exact two registered branches');
$f=new LargeDatasetFixture();$db=$f->db;
try{
 foreach($row['modes'] as $mode){$cases=json_decode(file_get_contents(__DIR__.'/../../'.$mode['fixture']),true,64,JSON_THROW_ON_ERROR)['cases'];$case=$cases[$mode['case']];
  foreach(['en','ru','ua'] as $lang){$beforeOrigin=null;
   foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin){$data=$case['input'];if($origin==='USER_IMPORTED')$data['_input_origin']=$origin;$counter=$case['counterexample_input'];if($origin==='USER_IMPORTED')$counter['_input_origin']=$origin;
    $key=bin2hex(random_bytes(16));$saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);$rid=$saved['report_id'];$record=Store::get($db,$f->tenant,$f->user,$f->projects[0],$rid);$r=$record['result'];originOracle($r,$case['expected_paths']);
    originCheck($r['source']===$origin,'explicit origin provenance');originCheck($r['version']===Executor::version('decline_detection',$data),'branch method');originCheck($r['billing_status']==='NOT_BILLABLE','no billing');
    if($beforeOrigin!==null)originCheck($r['metrics']===$beforeOrigin['metrics']&&$r['detail']['alerts']===$beforeOrigin['detail']['alerts'],'numeric parity without conflating source');$beforeOrigin=$r;
    $replay=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang);originCheck($replay['replayed']&&$replay['report_id']===$rid,'own-origin replay');
    $other=$data;if($origin==='USER_IMPORTED')unset($other['_input_origin']);else $other['_input_origin']='USER_IMPORTED';originRejected(fn()=>Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$other,$key,$lang),'IDEMPOTENCY_CONFLICT');
    $cs=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$counter,bin2hex(random_bytes(16)),$lang);originOracle(Store::get($db,$f->tenant,$f->user,$f->projects[0],$cs['report_id'])['result'],$case['counterexample_expected_paths']);
    $count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$count->execute([$f->tenant]);$before=(int)$count->fetchColumn();$bad=$data;$bad['_input_origin']='PROVIDER_VERIFIED';originRejected(fn()=>Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$bad,bin2hex(random_bytes(16)),$lang),'INVALID_INPUT_ORIGIN');$count->execute([$f->tenant]);originCheck((int)$count->fetchColumn()===$before&&!$db->inTransaction(),'invalid origin no write');
    originCheck(Store::get($db,$f->tenant,$f->user,$f->projects[0],$rid)===$record,'immutable saved source and result');$profiles[]=['branch'=>$mode['id'],'origin'=>$origin,'locale'=>$lang];
   }
  }
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'branch_origin_combinations'=>4,'profiles'=>$profiles,'scope'=>'Registered literal fixtures,EN/RU/UA,provenance parity,replay,cross-origin conflict,invalid-origin atomic rejection;not all predicates or full acceptance','provider_calls'=>0,'customer_charges'=>0]).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
