<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/FixVerification.php';
use AIVisiory\Seo\FixVerification;
use AIVisiory\Seo\PageCheckDiff;
$report=static fn(string $url,string $id,string $status):array=>['source'=>'LIVE_HTML','url'=>$url,'checks'=>[['id'=>$id,'status'=>$status]]];
$a=['id'=>1,'checked_at'=>'2026-10-20 12:00:00','report'=>$report('https://example.org/a',str_repeat('a',64),'ISSUE')];
$b=['id'=>2,'checked_at'=>'2026-10-21 12:00:00','report'=>$report('https://example.org/a',str_repeat('a',64),'PASS')];
if(FixVerification::verify($a,$b)['summary']['verified']!==1)throw new RuntimeException('Valid 64-character check ID rejected');
foreach([
 array_replace($b,['report'=>$report('https://example.org/b',str_repeat('a',64),'PASS')]),
 array_replace($b,['checked_at'=>'2026-02-30 12:00:00']),
 array_replace($b,['report'=>['source'=>'LIVE_HTML','checks'=>[['id'=>str_repeat('a',64),'status'=>'PASS']]]]),
] as $bad){$failed=false;try{FixVerification::verify($a,$bad);}catch(InvalidArgumentException $e){$failed=true;}if(!$failed)throw new RuntimeException('Accepted mismatched URL, invalid date, or missing URL');}
try{PageCheckDiff::compare($report('https://example.org/a','9bad','ISSUE'),$report('https://example.org/a','9bad','PASS'));throw new RuntimeException('Accepted invalid check ID');}catch(InvalidArgumentException $e){}
echo "PASS strict URL/date identity and consistent 64-character check IDs\n";
