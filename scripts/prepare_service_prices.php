<?php
declare(strict_types=1);
use AIVisiory\Finance\{FixedJobQuoteRegistry,TargetMarginPolicy};
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';

// Offline only. Never writes the active registry or contacts a provider.
$mode=$argv[1]??'';
if($argc!==2||!in_array($mode,['--template','--check','--candidate'],true)){
 fwrite(STDERR,"Usage: php scripts/prepare_service_prices.php --template | --check | --candidate\n");exit(64);
}
$catalog=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,64,JSON_THROW_ON_ERROR);
$ids=array_column($catalog,'id');
if(count($ids)!==35||count(array_unique($ids))!==35)throw new DomainException('INVALID_SERVICE_CATALOG');
$header=['service_id','max_variable_cost_micro_usd','client_price_cents','valid_until_utc','cost_reference','approval'];
if($mode==='--template'){
 fputcsv(STDOUT,$header,',','"','');
 foreach($ids as $id)fputcsv(STDOUT,[$id,'','','','',''],',','"','');
 exit;
}
function rejectSheet(string $error):never{
 fwrite(STDERR,$error."\n");exit(2);
}
$raw=stream_get_contents(STDIN,65537);
if(!is_string($raw)||strlen($raw)>65536||str_contains($raw,"\0"))rejectSheet('INVALID_INPUT');
$lines=explode("\n",rtrim(str_replace("\r\n","\n",$raw),"\n"));
if(str_getcsv(array_shift($lines),',','"','')!==$header)rejectSheet('INVALID_HEADER');
$rows=[];
foreach($lines as $line){
 $fields=str_getcsv($line,',','"','');
 if(count($fields)!==count($header)||!in_array($fields[0],$ids,true)||isset($rows[$fields[0]]))rejectSheet('INVALID_OR_DUPLICATE_ROW');
 $rows[$fields[0]]=array_combine($header,$fields);
}
if(count($rows)!==count($ids))rejectSheet('INCOMPLETE_CATALOG');
$prices=$report=[];
foreach($ids as $id){
 $row=$rows[$id];
 $cost=$row['max_variable_cost_micro_usd'];
 $price=$row['client_price_cents'];
 $errors=[];
 $minimum=null;
 if(!preg_match('/^[1-9][0-9]{0,14}$/D',$cost)||(int)$cost>900000000000000)$errors[]='INVALID_COST';
 else $minimum=TargetMarginPolicy::demoAtTarget((int)$cost,7000)['minimum_price_cents_for_target'];
 if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$/D',$row['cost_reference'])||
    preg_match('/^(demo|example|test|mock|fixture|unknown|tbd)/i',$row['cost_reference']))$errors[]='COST_REFERENCE_REQUIRED';
 if($row['approval']!=='APPROVED')$errors[]='APPROVAL_REQUIRED';
 $item=['verified'=>true,'billing_model'=>'FIXED_PRICE','currency'=>'USD',
  'client_price_cents'=>preg_match('/^[1-9][0-9]{0,8}$/D',$price)?(int)$price:null,
  'max_variable_cost_micro_usd'=>$minimum===null?null:(int)$cost,'valid_until_utc'=>$row['valid_until_utc'],
  'cost_reference'=>$row['cost_reference']];
 try{FixedJobQuoteRegistry::checkCommercialItem($id,$item);}
 catch(DomainException $e){$errors[]=$e->getMessage();}
 if(!$errors)$prices[$id]=$item;
 $report[$id]=['minimum_price_cents'=>$minimum,'errors'=>$errors];
}
$ok=count($prices)===count($ids);
if($mode==='--candidate'&&!$ok)rejectSheet('BLOCKED_USE_CHECK');
$result=$mode==='--candidate'?['services'=>$prices]:['approved_rows'=>count($prices),'services'=>$report];
echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
exit($ok?0:2);
