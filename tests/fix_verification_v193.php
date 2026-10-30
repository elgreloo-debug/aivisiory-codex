<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FixVerification.php';
use AIVisiory\Seo\FixVerification;
$report=static fn(array $checks):array=>['source'=>'LIVE_HTML','checks'=>$checks];
$c=static fn(string $id,string $status):array=>['id'=>$id,'status'=>$status];
$a=['id'=>10,'checked_at'=>'2026-10-20 12:00:00','report'=>$report([$c('title','ISSUE'),$c('description','ISSUE'),$c('canonical','ISSUE')])];
$b=['id'=>11,'checked_at'=>'2026-10-22 12:00:00','report'=>$report([$c('title','PASS'),$c('description','ISSUE'),$c('robots','ISSUE')])];
$v=FixVerification::verify($a,$b);
if($v['summary']!==['verified'=>1,'unresolved'=>2,'new_issues'=>1]||$v['verified'][0]['verified_at']!==$b['checked_at']||$v['unresolved'][1]['status']!=='NOT_RECHECKED')throw new RuntimeException('Verification mismatch');
foreach([[$b,$a],[$a,array_replace($b,['id'=>10])],[$a,array_replace($b,['checked_at'=>'invalid'])]] as $pair){try{FixVerification::verify(...$pair);throw new RuntimeException('Accepted invalid snapshots');}catch(InvalidArgumentException $e){}}
echo "PASS fix verification chronology and missing checks\n";
