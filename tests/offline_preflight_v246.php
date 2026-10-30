<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer;
$n=0;
function check(bool $ok,string $msg):void {global $n;if(!$ok)throw new RuntimeException($msg);$n++;}
function reject(array $input,string $code):void {try {LocalPageAnalyzer::run('fix_verification',$input);throw new RuntimeException('accepted '.$code);}catch(InvalidArgumentException $e){check($e->getMessage()===$code,'unexpected '.$e->getMessage());}}
$base=['url'=>'https://example.org/','html'=>'<html><title>New</title><body><h1>Hi</h1></body></html>'];
foreach([null,[],['unknown'=>'a'],['h1_count'=>-1],['h1_count'=>'1'],['title'=>[]],['description'=>str_repeat('a',4097)],['title'=>null]] as $invalid){reject($base+['baseline'=>$invalid],'INVALID_BASELINE');}
reject(['url'=>'https://user:pass@example.org/','html'=>'<h1>Hello</h1>','baseline'=>['title'=>'Old']],'INVALID_URL');
reject(['url'=>'https://example.org/','html'=>'','baseline'=>['title'=>'Old']],'INVALID_HTML');
if(!class_exists('DOMDocument')){
 try {LocalPageAnalyzer::run('fix_verification',$base+['baseline'=>['title'=>'Old']]);throw new RuntimeException('expected DOM error');}
 catch(RuntimeException $e){check($e->getMessage()==='PHP_DOM_EXTENSION_REQUIRED','incorrect missing DOM error');}
}
echo "PASS offline_preflight_v246 checks=$n\n";
