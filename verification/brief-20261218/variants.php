<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
require_once 'src/ServiceWorkbench/Store.php';
require_once 'src/ServiceWorkbench/Pdf.php';
require_once 'tests/support/ServiceCases32.php';
require_once 'tests/support/PdfOrder.php';
require_once 'tests/support/Seven33.php';
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1])||count(scandir($argv[1]))!==2)exit(77);
$cases=cases32();
foreach(seven33() as $key=>$input)$cases[(str_starts_with($key,'images')?'images':'internal_links').'/'.$key]=$input;
foreach($cases as $key=>$data){
 [$service,$mode]=explode('/',$key);
 if($mode==='base')continue;
 foreach(['en','ru','ua'] as $lang){
  $r=Executor::run($service,$data,7,$lang,['url'=>'https://example.org/page','records'=>[]]);
  $file=$argv[1]."/$service-$mode-$lang.pdf";
  file_put_contents($file,Pdf::render(['id'=>52,'created_at'=>'2026-12-18 12:00:00','result'=>$r],$lang));
  echo basename($file).' '.inspectCatalog($file,$lang,['#52']).' '.hash_file('sha256',$file)."\n";
 }
}
