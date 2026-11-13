<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$n=0;function diCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach(['en','ru','uk','ua'] as $lang){
 foreach([[9007199254740993,7205759403792794],[PHP_INT_MAX,1],[1,9007199254740992]] as [$a,$b]){
  $input=['history'=>[['date'=>'2026-10-01','value'=>$a],['date'=>'2026-10-02','value'=>$b]]];$before=serialize($input);
  try{E::run('decline_detection',$input,7,$lang);throw new LogicException('unsafe integer accepted');}catch(InvalidArgumentException $e){diCheck($e->getMessage()==='INVALID_NUMERIC_METRIC','explicit precision rejection '.$lang);}
  diCheck(serialize($input)===$before,'rejected input immutable '.$lang);
 }
 // Independent integer oracles: 5*b <= 4*a, computed with arbitrary precision externally.
 foreach([[9007199254740990,7205759403792792,1],[9007199254740991,7205759403792792,1],[9007199254740991,7205759403792793,0],[0,1,0],[1,0,1],[0.3,0.24,1],[1e300,8e299,1]] as [$a,$b,$expected]){
  $r=E::run('decline_detection',['history'=>[['date'=>'2026-10-01','value'=>$a],['date'=>'2026-10-02','value'=>$b]]],7,$lang);diCheck($r['metrics']['alerts']===$expected,'accepted numeric oracle '.$lang);diCheck($r['version']==='decline-evidence-advice-20261113','method version '.$lang);
 }
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Unsafe supplied integers rejected; exact safe-integer/decimal/float boundaries preserved EN/RU/UA']).PHP_EOL;
