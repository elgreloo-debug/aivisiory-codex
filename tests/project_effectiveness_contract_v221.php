<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ProjectEffectiveness.php';
use AIVisiory\Seo\ProjectEffectiveness;
function snapshot(int $n,string $url,array $checks):array {return ['id'=>$n,'checked_at'=>'2026-10-'.sprintf('%02d',$n).' 12:00:00','report'=>['source'=>'LIVE_HTML','url'=>$url,'checks'=>array_map(static fn($id,$status)=>['id'=>$id,'status'=>$status,'evidence'=>'e'],array_keys($checks),array_values($checks))]];}
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$u='https://example.test/page';
$r=ProjectEffectiveness::summarize([$u=>[snapshot(1,$u,['title'=>'ISSUE']),snapshot(2,$u,['title'=>'PASS'])]]);
check($r['summary']['verified_resolved']===1,'fix verified');
check($r['summary']['current_open_issues']===0,'no open issues');
$r=ProjectEffectiveness::summarize([$u=>[snapshot(1,$u,['title'=>'ISSUE']),snapshot(2,$u,['title'=>'PASS']),snapshot(3,$u,['title'=>'ISSUE'])]]);
check($r['summary']['recurring_issues']===1,'recurrence');
$r=ProjectEffectiveness::summarize([$u=>[snapshot(1,$u,['title'=>'ISSUE']),snapshot(2,$u,[])]]);
check($r['summary']['not_comparable']===1,'missing is not fixed');
check($r['summary']['verified_resolved']===0,'missing cannot count as fixed');
foreach([[$u=>[snapshot(1,'https://wrong.test',['title'=>'ISSUE'])]],[$u=>[['report'=>['source'=>'DEMO','url'=>$u,'checks'=>[]]]]]] as $bad){$thrown=false;try{ProjectEffectiveness::summarize($bad);}catch(InvalidArgumentException $e){$thrown=true;}check($thrown,'invalid history rejected');}
$tooMany=array_fill(0,101,snapshot(1,$u,[]));$thrown=false;try{ProjectEffectiveness::summarize([$u=>$tooMany]);}catch(InvalidArgumentException $e){$thrown=true;}check($thrown,'oversized history rejected');
echo "PASS project_effectiveness_contract_v221\n";
