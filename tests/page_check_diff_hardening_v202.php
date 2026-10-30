<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageCheckDiff.php';
use AIVisiory\Seo\PageCheckDiff;
$a=['source'=>'LIVE_HTML','url'=>'https://example.org/a','checks'=>[['id'=>'title','status'=>'ISSUE','evidence'=>'Missing title']]];
$b=['source'=>'LIVE_HTML','url'=>'https://example.org/a','checks'=>[['id'=>'title','status'=>'PASS','evidence'=>'Present']]];
$r=PageCheckDiff::compare($a,$b);
if(($r['summary']['fixed']??null)!==1)throw new RuntimeException('Valid diff failed');
$bad=[
 [$a,array_replace($b,['url'=>'https://example.org/b'])],
 [$a,array_replace($b,['url'=>null])],
 [$a,array_replace($b,['checks'=>[['id'=>'title','status'=>'PASS','evidence'=>['unexpected'=>'array']]]])],
 [$a,array_replace($b,['checks'=>[['id'=>'title','status'=>'PASS','recommendation'=>['unexpected'=>'array']]]])],
];
foreach($bad as [$old,$new]){
 $rejected=false;
 try{PageCheckDiff::compare($old,$new);}catch(InvalidArgumentException $e){$rejected=true;}
 if(!$rejected)throw new RuntimeException('Unsafe comparison accepted');
}
$legacy=$a;unset($legacy['url']);$legacyNew=$b;unset($legacyNew['url']);
if(PageCheckDiff::compare($legacy,$legacyNew)['summary']['fixed']!==1)throw new RuntimeException('Legacy snapshots rejected');
echo "PASS diff URL isolation and evidence types\n";
