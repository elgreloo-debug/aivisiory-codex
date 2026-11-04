<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\Analyses;
$input=['observed_at'=>'2026-10-26T08:00:00Z','target_url'=>'https://example.com/page','rows'=>[
 ['source_url'=>'https://a.test/x','target_url'=>'https://example.com/page','anchor'=>'Brand','nofollow'=>false],
 ['source_url'=>'https://a.test/y','target_url'=>'https://example.com/page','anchor'=>'','nofollow'=>true],
 ['source_url'=>'https://b.test/z','target_url'=>'https://example.com/page','anchor'=>'Example']]];
$r=Analyses::run('backlinks',$input);
$expected=['backlinks'=>3,'referring_domains'=>2,'follow_links'=>1,'nofollow_links'=>1,'unknown_relation_links'=>1,'empty_anchor_links'=>1,'unknown_anchor_links'=>0];
foreach($expected as $k=>$v){if(($r['metrics'][$k]??null)!==$v)throw new RuntimeException('FAILED '.$k);}
$input['rows'][0]['nofollow']='false';
try{Analyses::run('backlinks',$input);throw new RuntimeException('FAILED validation');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_NOFOLLOW')throw $e;}
echo "PASS backlink evidence metrics and strict boolean validation\n";
