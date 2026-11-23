<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/CsvDataset.php';
use AIVisiory\ServiceWorkbench\CsvDataset;
$n=0;$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
foreach(['gsc','gsc_queries','cannibalization','ga4'] as $service)foreach([',',';',"\t"] as $delimiter)foreach(["\n","\r\n"] as $eol){
 $ga=$service==='ga4';$headers=$ga?['date','url','channel','sessions','conversions','revenue','currency']:['date','query','url','clicks','impressions','position'];
 $row=$ga?['20260101','https://example.com/','organic','10','1','1.25','USD']:['20260101','brand','https://example.com/','1','10','2'];$label=$ga?2:1;
 $head=implode($delimiter,$headers).$eol;
 $bad=$row;$bad[array_key_last($bad)]='"'.$bad[array_key_last($bad)];$invalid=[$head.implode($delimiter,$bad)];
 foreach(['br"and','"brand"x','brand"','"brand""'] as $value){$bad=$row;$bad[$label]=$value;$invalid[]=$head.implode($delimiter,$bad);}
 foreach($invalid as $csv){try{CsvDataset::parse($service,$csv);throw new LogicException('Malformed quoted CSV accepted');}catch(InvalidArgumentException $e){$check($e->getMessage()==='INVALID_CSV_QUOTE','specific quote rejection');}}
 $value='bränd'.$delimiter.'"parts"'.$eol.'next';$valid=$row;$valid[$label]='"'.str_replace('"','""',$value).'"';
 $r=CsvDataset::parse($service,"\xEF\xBB\xBF".$head.implode($delimiter,$valid).$eol);
 $check($r['rows'][0][$ga?'channel':'query']===$value,'quoted delimiter,escaped quote and newline preserved');
 $check($r['_input_origin']==='USER_IMPORTED'&&$r['start']==='2026-01-01','date and provenance unchanged');
 $check($ga?$r['rows'][0]['revenue_cents']===125:$r['rows'][0]['clicks']===1&&$r['rows'][0]['position']===2.0,'literal numeric and currency values unchanged');
 $valid=$row;$valid[$label]=' "brand" ';$r=CsvDataset::parse($service,$head.implode($delimiter,$valid));$check($r['rows'][0][$ga?'channel':'query']==='brand','existing ASCII padding around quoted field supported');
}
$empty=CsvDataset::parse('gsc',"date,query,url,clicks,impressions,position\n20260101,brand,https://example.com/,0,0,\"\"");$check($empty['rows'][0]['position']===null,'valid empty quoted zero-impression position at EOF');
echo json_encode(['status'=>'PASS','checks'=>$n,'services'=>['gsc','gsc_queries','cannibalization','ga4'],'scope'=>'comma/semicolon/tab,LF/CRLF,BOM;unclosed/in-field/trailing/junk quote rejection;valid escaped delimiters/newlines/quotes/empty EOF;numeric/currency semantics unchanged;not real customer CSV acceptance']).PHP_EOL;
