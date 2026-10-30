<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/RecommendationEngine.php';
use AIVisiory\Recommendations\RecommendationEngine as R;
$n=0;
function ok(bool $v):void{global $n;if(!$v)throw new RuntimeException('Failed '.($n+1));$n++;}
function bad(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException|DomainException $e){return true;}}
$e=[['type'=>'FACT','source'=>'page_html','observed_at'=>'2026-10-20T10:00:00+03:00','value'=>'Missing H1']];
$a=['id'=>'r1','project_id'=>1,'page_id'=>2,'check_id'=>'h1_missing','severity'=>'high','title'=>'Missing H1','problem'=>'No H1','why'=>'Page topic unclear','action'=>'Add descriptive H1','verification'=>'Re-fetch page and inspect H1','evidence'=>$e];
$r=R::create($a);ok($r['status']==='OPEN');ok($r['priority_score']===32);ok($r['expected_effect']['value']===null);ok($r['observed_impact']===null);
ok(bad(fn()=>R::create(array_diff_key($a,['evidence'=>1]))));
ok(bad(fn()=>R::create(array_merge($a,['severity'=>'super']))));
ok(bad(fn()=>R::create(array_merge($a,['evidence'=>[]]))));
ok(bad(fn()=>R::create(array_merge($a,['project_id'=>0]))));
ok(bad(fn()=>R::create(array_merge($a,['effort'=>'unknown']))));
ok(bad(fn()=>R::create(array_merge($a,['status'=>'PAID']))));
ok(bad(fn()=>R::create(array_merge($a,['evidence'=>[['type'=>'FACT','source'=>'gsc','observed_at'=>'bad','value'=>1]]]))));
$other=R::create(array_merge($a,['id'=>'r2','severity'=>'critical','effort'=>'high']));ok(R::prioritize([$r,$other])[0]['id']==='r2');
$fixed=R::recheck($r,true,'2026-10-21T10:00:00+03:00',$e);ok($fixed['status']==='VERIFIED_FIXED');ok($fixed['verification_evidence']===$e);
$still=R::recheck($r,false,'2026-10-21T10:00:00+03:00',$e);ok($still['status']==='STILL_PRESENT');
ok(bad(fn()=>R::recheck($r,true,'2026-10-21T10:00:00+03:00',[])));
ok(bad(fn()=>R::recheck(array_merge($r,['status'=>'NOT_APPLICABLE']),true,'2026-10-21T10:00:00+03:00',$e)));
echo "recommendations_v39: $n/$n PASS\n";
