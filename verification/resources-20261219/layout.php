<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
use AIVisiory\Seo\PageElements;
require_once 'src/ServiceWorkbench/Store.php';
require_once 'src/ServiceWorkbench/Pdf.php';
require_once 'tests/support/PdfOrder.php';
require_once 'tests/support/Resources33.php';
$total=0;
foreach(['ru','ua','en'] as $lang)foreach(resources33() as $name=>$data){
 $r=Executor::run('page_seo',$data,7,$lang,['url'=>$data['url']]);
 $file=tempnam(sys_get_temp_dir(),'resources');
 try{
  file_put_contents($file,Pdf::render(['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$r],$lang));
  $words=array_intersect_key(PageElements::texts($lang),array_flip(['D07','D08','D09','C11','C12','C16','C19','C20']));
  pdfCheck(count($words)===8,'eight factors');
  $count=inspectCatalog($file,$lang,$words);
  $total+=$count;
  echo "PASS $lang $name $count pages\n";
 }finally{unlink($file);}
}
echo "PASS $total pages, layout bounds, numbering, text order, localized recommendations\n";
