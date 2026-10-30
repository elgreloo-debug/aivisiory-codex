<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ProjectEffectiveness.php';
use AIVisiory\Seo\ProjectEffectiveness;
function snap(int $id,string $url,array $checks):array{return ['id'=>$id,'checked_at'=>sprintf('2026-10-%02d 12:00:00',$id),'report'=>['source'=>'LIVE_HTML','url'=>$url,'checks'=>array_map(static fn($id,$status)=>['id'=>$id,'status'=>$status,'evidence'=>'e'],array_keys($checks),array_values($checks))]];}
$u='https://example.com/a';$v='https://example.com/b';
$r=ProjectEffectiveness::summarize([$u=>[snap(1,$u,['title'=>'ISSUE','meta'=>'ISSUE']),snap(2,$u,['title'=>'PASS','meta'=>'ISSUE']),snap(3,$u,['title'=>'ISSUE','meta'=>'PASS'])],$v=>[snap(1,$v,['h1'=>'ISSUE']),snap(2,$v,[])]]);
$s=$r['summary'];foreach(['analyzed_urls'=>2,'current_open_issues'=>1,'verified_resolved'=>1,'recurring_issues'=>1,'not_comparable'=>1] as $k=>$expected){if($s[$k]!==$expected)throw new RuntimeException("$k: expected $expected got {$s[$k]}");}
if(ProjectEffectiveness::summarize([])['summary']['analyzed_urls']!==0)throw new RuntimeException('empty');
echo "PASS project_effectiveness_v217\n";
