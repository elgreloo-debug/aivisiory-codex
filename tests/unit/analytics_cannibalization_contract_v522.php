<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Analytics.php';
use AIVisiory\ServiceWorkbench\Analytics;
$base=['start'=>'2026-10-01','end'=>'2026-10-31'];
$row=static fn(string $date,string $query,string $url,int $clicks,int $impressions,float $position):array=>['date'=>$date,'query'=>$query,'url'=>$url,'device'=>'mobile','country'=>'ukr','clicks'=>$clicks,'impressions'=>$impressions,'position'=>$position];
$data=$base+['rows'=>[
 $row('2026-10-10','same query','https://example.org/a',2,10,2),
 $row('2026-10-10','same query','https://example.org/b',1,20,4),
 $row('2026-10-11','same query','https://example.org/a',3,30,6),
 $row('2026-10-11','other query','https://example.org/c',0,5,3),
]];
$r=Analytics::cannibalization($data);$n=0;
$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
$check($r['metrics']['overlap_contexts']===1,'same-context overlap');
$check($r['metrics']['queries_with_multiple_pages']===1,'cross-date query page count');
$check($r['metrics']['queries_with_same_context_overlap']===1,'query overlap count');
$check(count($r['query_page_summaries'])===1,'one multi-page query summary');
$summary=$r['query_page_summaries'][0];$check($summary['total_page_impressions']===60,'total page impressions');
$pages=array_column($summary['pages'],null,'url');
$check(abs($pages['https://example.org/a']['weighted_average_position']-5)<1e-12,'page weighted position');
$check($pages['https://example.org/a']['observed_days']===2,'distinct observed days');
$check(abs($pages['https://example.org/b']['impression_share_percent']-33.33)<1e-12,'impression share');
$empty=Analytics::cannibalization($base+['rows'=>[]]);
$check($empty['status']==='NEEDS_DATA'&&$empty['metrics']['overlap_contexts']===null&&$empty['query_page_summaries']===[],'empty input is unknown');
$single=Analytics::cannibalization($base+['rows'=>[$data['rows'][0]]]);
$check($single['metrics']['overlap_contexts']===0&&$single['query_page_summaries']===[],'one observed URL has zero overlaps');
echo 'PASS '.$n." cannibalization contract assertions\n";
