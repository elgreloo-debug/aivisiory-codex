<?php
declare(strict_types=1);
require __DIR__.'/../src/Locale/Translator.php';require __DIR__.'/../src/Registry/Registry.php';
use AIVisiory\Locale\Translator;use AIVisiory\Registry\Registry;
function ensure(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";}
$routes=Registry::read('routes');$services=Registry::read('services');
ensure(count($services)===35,'35 approved feature families present');
ensure(count(array_unique(array_column($services,'id')))===count($services),'unique service IDs');
ensure(count(array_unique(array_column($routes,'id')))===count($routes),'unique route IDs');
ensure(count(array_unique(array_column($routes,'path')))===count($routes),'unique route patterns');
ensure(Registry::byId('routes','admin')['permission']==='staff_authorized','admin requires staff permission');
ensure(Registry::byId('routes','impact')['permission']==='customer_project_page','impact requires page authorization');
ensure(Registry::byId('services','post_fix_impact')['status']==='planned','no false implementation claims');
ensure(Translator::fromPath('/ua/features')==='uk','locale path parsing');
ensure(Translator::fromPath('/zz/')==='en','unknown locale fallback');
$keys=null;foreach(Translator::LANGUAGES as $lang){$d=require __DIR__.'/../src/Locale/'.$lang.'.php';ensure(count($d)>0,'dictionary '.$lang);if($keys!==null)ensure(array_keys($d)===$keys,'keys parity '.$lang);$keys=array_keys($d);ensure(Translator::text($lang,'nav.features')!=='','translation '.$lang);}
ensure(Translator::escape('<script>')==='&lt;script&gt;','output encoding');
foreach($services as $s){ensure(!empty($s['inputs'])&&!empty($s['output_contract'])&&!empty($s['sources']),'contract '.$s['id']);}
echo 'ALL v28 CONTRACT TESTS PASSED'.PHP_EOL;
