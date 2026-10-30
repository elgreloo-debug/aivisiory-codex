<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
use AIVisiory\ServiceWorkbench\Csv;
$csv=Csv::render(['service'=>'seo_audit','result'=>['score'=>82,'danger'=>'=HYPERLINK("https://evil.example")','items'=>['ok','-1+2']]]);
$rows=[];$s=fopen('php://temp','w+');fwrite($s,$csv);rewind($s);while(($row=fgetcsv($s,0,',','"',''))!==false)$rows[]=$row;fclose($s);
assert(count($rows)===6);
assert($rows[0]===['field','value']);
assert(in_array(['result.danger','\'=HYPERLINK("https://evil.example")'],$rows,true));
assert(in_array(['result.items.1',"'-1+2"],$rows,true));
try{Csv::render(['x'=>array_fill(0,11000,'a')]);throw new Exception('limit missed');}catch(InvalidArgumentException $e){assert($e->getMessage()==='REPORT_TOO_COMPLEX');}
echo "PASS service CSV export v339\n";
