<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageBundle.php';
use AIVisiory\Services\LocalPageBundle;
$assertions=0;
$check=static function(bool $ok,string $message)use(&$assertions):void{if(!$ok)throw new RuntimeException($message);$assertions++;};
$input=['url'=>'https://example.org/','html'=>'<!doctype html><html><head><meta name="viewport" content="width=device-width"></head><body><h1>Example</h1><a href="#">broken</a><img src="x.png"></body></html>'];
if(!class_exists('DOMDocument')||!class_exists('DOMXPath')){
 try{LocalPageBundle::run($input);throw new RuntimeException('Missing DOM should fail closed');}
 catch(RuntimeException $e){$check($e->getMessage()==='PHP_DOM_EXTENSION_REQUIRED','Missing DOM explicit error');}
 echo "PASS {$assertions} (DOM-dependent assertions SKIP)\n";exit;
}
$result=LocalPageBundle::run($input);
$check($result['service']==='page_bundle','bundle id');
$check($result['billing_status']==='NOT_BILLABLE','not billable');
$check($result['summary']['findings']===count($result['findings']),'findings count');
$check(count($result['recommendations'])===count($result['findings']),'one action per finding');
$check($result['summary']['p0']>=1,'high priority title');
$check($result['recommendations'][0]['priority']==='P0','prioritized');
$check($result['source']==='USER_SUPPLIED_HTML','source label');
$check($result['metrics']['empty_links']===1,'empty links');
$check($result['metrics']['images_missing_alt']===1,'image alt');
$check($result['status']==='LOCAL_ANALYSIS_NOT_LIVE','not live');
echo "PASS {$assertions}\n";
