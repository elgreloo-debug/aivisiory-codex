<?php
declare(strict_types=1);
// Run from repository root with the previous report revision available.
if(PHP_SAPI!=='cli')exit(77);
use AIVisiory\ServiceWorkbench\PdfEvidenceLabels;
require_once 'src/ServiceWorkbench/PdfEvidenceLabels.php';
$base='6ba70c72afb839cca47cde7b92eb187f77fdea09';
function before(string $path):string{
 global $base;
 return (string)shell_exec('git show '.escapeshellarg($base.':'.$path));
}
$file='config/service_io_contracts_v511.json';
$old=json_decode(before($file),true,512,JSON_THROW_ON_ERROR);
$new=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
$changes=0;
function sameContract(array &$new,array $old):void{
 global $changes;
 foreach($old as $key=>$v){
  if($key==='page_capture'&&isset($new[$key]['properties']['secondary_keywords'])){
   unset($new[$key]['properties']['secondary_keywords']);
   unset($new[$key]["properties"]["review_days"]);
   foreach($v['description'] as $lang=>$text){
    if(!str_starts_with($new[$key]['description'][$lang],$text))throw new RuntimeException('Existing help lost');
   }
   $new[$key]['description']=$v['description'];
   $changes++;
  }elseif(is_array($v))sameContract($new[$key],$v);
 }
}
sameContract($new,$old);
if($changes!==1||$new!==$old)throw new RuntimeException('Unexpected input contract differences');
echo "PASS only optional page_capture.secondary_keywords and review_days with help added\n";
$file='src/ServiceWorkbench/PdfEvidenceLabels.php';
$labels=before($file);
if($labels==='')throw new RuntimeException('Missing previous labels');
$tmp=tempnam(sys_get_temp_dir(),'oldlabels');
try{
 file_put_contents($tmp,str_replace('class PdfEvidenceLabels','class PreviousEvidenceLabels',$labels));
 require $tmp;
 foreach(['en','ru','ua'] as $lang){
  $was=AIVisiory\ServiceWorkbench\PreviousEvidenceLabels::labels($lang);
  $now=PdfEvidenceLabels::labels($lang);
  if(array_intersect_key($now,$was)!==$was||count($now)-count($was)!==31)throw new RuntimeException($lang);
  echo "PASS $lang ".count($was)." previous labels retained, 31 new labels\n";
 }
}finally{unlink($tmp);}
