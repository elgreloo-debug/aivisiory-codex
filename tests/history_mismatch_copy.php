<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonStore.php';
require_once __DIR__.'/../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,DatasetComparison,DatasetComparisonStore,SavedMetricComparison,View,Pdf};

$f=json_decode(file_get_contents(__DIR__.'/fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR)['ga4'];
$a=Executor::run('ga4',$f['baseline'],7)+['id'=>11];
$locales=[
 'ru'=>['в одной валюте','с одной версией методики'],
 'uk'=>['в одній валюті','з однаковою версією методики'],
 'en'=>['in the same currency','use the same method version']
];
foreach(['currency','version','page'] as $mode){
 $data=$f['current'];
 if($mode==='currency')$data['currency']='EUR';
 $b=Executor::run('ga4',$data,7)+['id'=>12];
 if($mode==='version')$b['version']='v2';
 if($mode==='page'){
  $page=['project_id'=>7,'service'=>'page_seo','url'=>'https://large.example/path','source'=>'USER_IMPORTED','scope'=>'PAGE'];
  $c=SavedMetricComparison::compare($page+['id'=>11,'version'=>'v1'],$page+['id'=>12,'version'=>'v2']);
 }else $c=DatasetComparison::compare($a,$b,['channel']);
 if($c['status']!=='INCOMPARABLE'||$c['groups'])throw new RuntimeException('Unsafe comparison '.$mode);
 $snapshot=serialize($c);
 foreach($locales as $lang=>$phrases){
  $saved=$mode==='page'?SavedMetricComparison::record($c,7,$lang):DatasetComparisonStore::record($c,7,$lang);
  $display=$saved['result']['detail']['metric_comparison'];
  if($display['changes']||in_array('version',$display['limitations'],true))throw new RuntimeException('Unexpected changes or raw field');
  $formats=['display'=>implode(' ',[$display['reason'],...$display['limitations']]),
   'html'=>html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES,'UTF-8'),
   'pdf'=>PdfUnicodeText::extract(Pdf::render($saved,$lang))];
  foreach($formats as $name=>$text){
   $text=preg_replace('/\s+/u',' ',$text);
   foreach([$phrases[$mode==='currency'?0:1],$mode==='currency'?'USD → EUR':'v2'] as $needle)
    if(!str_contains($text,$needle))throw new RuntimeException("Missing $mode explanation in $name $lang");
  }
  if(serialize($c)!==$snapshot)throw new RuntimeException('Saved evidence changed');
 }
 echo "PASS $mode RU/UK/EN display, HTML, PDF\n";
}
