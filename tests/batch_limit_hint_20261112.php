<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/BatchImportText.php';
use AIVisiory\ServiceWorkbench\BatchImportText as T;
$n=0;
foreach(['en'=>['10,000','50,000'],'ru'=>['10 000','50 000'],'uk'=>['10 000','50 000'],'ua'=>['10 000','50 000']] as $lang=>$numbers){
 foreach([10000,50000] as $i=>$rows){$s=T::limitHint($rows,$lang);if(!str_contains($s,$numbers[$i])||!str_contains($s,'64 MiB')||!str_contains($s,'32 MiB')||!str_contains($s,'16 MiB')||str_contains($s,'%s'))throw new RuntimeException('invalid limit hint');$n++;}
}
if(T::limitHint(10000,'ua')!==T::limitHint(10000,'uk')||T::limitHint(10000,'invalid')!==T::limitHint(10000,'en'))throw new RuntimeException('locale fallback');$n++;
foreach([0,50001] as $rows)try{T::limitHint($rows,'en');throw new LogicException('invalid display limit accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_IMPORT_ROW_LIMIT')throw $e;$n++;}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Localized active row limit and distinct source/normalized byte hints']).PHP_EOL;
