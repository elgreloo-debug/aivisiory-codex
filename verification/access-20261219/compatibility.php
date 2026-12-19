<?php
declare(strict_types=1);
// Run from repository root with the previous report revision available.
if(PHP_SAPI!=='cli')exit(77);
use AIVisiory\ServiceWorkbench\PdfEvidenceLabels;
require_once 'src/ServiceWorkbench/PdfEvidenceLabels.php';
$base='1d5d72b359927b9a4070f78cbd1fec6dec82982a';
function before(string $path):string{
 global $base;
 return (string)shell_exec('git show '.escapeshellarg($base.':'.$path));
}
$file='config/service_io_contracts_v511.json';
$old=json_decode(before($file),true,512,JSON_THROW_ON_ERROR);
$new=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
if($new!==$old)throw new RuntimeException("Input contract changed");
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
  if(array_intersect_key($now,$was)!==$was||count($now)-count($was)!==7)throw new RuntimeException($lang);
  echo "PASS $lang ".count($was)." previous labels retained, 7 new labels\n";
 }
}finally{unlink($tmp);}
