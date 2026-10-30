<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/RecommendationTimeline.php';
use AIVisiory\Seo\RecommendationTimeline;
function snapshot(int $id,string $date,array $checks):array{return ['id'=>$id,'checked_at'=>$date,'report'=>['source'=>'LIVE_HTML','url'=>'https://example.com/page','checks'=>$checks]];}
function check(string $id,string $status):array{return ['id'=>$id,'status'=>$status,'evidence'=>'evidence'];}
$s=[snapshot(1,'2026-01-01 00:00:00',[check('title','ISSUE'),check('description','ISSUE')]),snapshot(2,'2026-01-02 00:00:00',[check('title','PASS')]),snapshot(3,'2026-01-03 00:00:00',[check('title','ISSUE'),check('description','ISSUE')])];
$r=RecommendationTimeline::build($s);
if(count($r['transitions'])!==4||!$r['latest']['title']['reappeared']||$r['latest']['description']['outcome']!=='NEW_CHECK')throw new RuntimeException('Incorrect transitions');
if($r['by_finding']['description'][0]['outcome']!=='NOT_RECHECKED')throw new RuntimeException('Missing check treated as fixed');
try{RecommendationTimeline::build([$s[1],$s[0]]);throw new RuntimeException('Expected invalid order');}catch(InvalidArgumentException $e){}
try{RecommendationTimeline::build([$s[0],snapshot(2,'2026-01-02 00:00:00',[check('title','INVALID')])]);throw new RuntimeException('Expected invalid check');}catch(InvalidArgumentException $e){}
echo "PASS recommendation_timeline_v216\n";
