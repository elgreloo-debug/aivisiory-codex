<?php
declare(strict_types=1);
use AIVisiory\Finance\{FixedJobQuoteRegistry,TargetMarginPolicy};
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';

// Offline only. Never writes the active registry or contacts a provider.
$mode=$argv[1]??'';
$merge=$argc===3&&$mode==='--merge-public';
if(!$merge&&($argc!==2||!in_array($mode,['--template','--public-template','--check','--candidate'],true))){
 fwrite(STDERR,"Usage: php scripts/prepare_service_prices.php --template | --public-template | --check | --candidate | --merge-public private.csv < public.csv\n");exit(64);
}
$catalog=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,64,JSON_THROW_ON_ERROR);
$ids=array_column($catalog,'id');
if(count($ids)!==35||count(array_unique($ids))!==35)throw new DomainException('INVALID_SERVICE_CATALOG');
$header=['service_id','max_variable_cost_micro_usd','client_price_cents','valid_until_utc','cost_reference','approval'];
$publicHeader=['Код услуги','Услуга','Цена в USD'];
if($mode==='--public-template'){
 fputcsv(STDOUT,$publicHeader,',','"','');
 foreach($catalog as $service){
  $value='';
  try{
   $quote=FixedJobQuoteRegistry::commercial($service['id'],__DIR__.'/../config/verified_fixed_prices.json');
   $value=number_format($quote['client_price_cents']/100,2,'.','');
  }catch(DomainException $e){/* Missing or expired prices must never become zero. */}
  fputcsv(STDOUT,[$service['id'],$service['title_ru'],$value],',','"','');
 }
 exit;
}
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
// The public spreadsheet controls only retail prices. All cost evidence stays private.
$retail=[];
if($merge){
 $labels=array_column($catalog,'title_ru','id');
 $public=explode("\n",rtrim(str_replace("\r\n","\n",preg_replace('/^\xEF\xBB\xBF/','',$raw)),"\n"));
 if(str_getcsv(array_shift($public),',','"','')!==$publicHeader)rejectSheet('INVALID_PUBLIC_HEADER');
 foreach($public as $line){
  $cells=str_getcsv($line,',','"','');
  if(count($cells)!==3||($labels[$cells[0]]??null)!==$cells[1]||isset($retail[$cells[0]]))rejectSheet('INVALID_PUBLIC_ROW');
  if(!preg_match('/^(0|[1-9][0-9]{0,6})(?:[.,]([0-9]{1,2}))?$/D',$cells[2],$m))rejectSheet('INVALID_USD_PRICE');
  $cents=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
  if($cents<1||$cents>100000000)rejectSheet('INVALID_USD_PRICE');
  $retail[$cells[0]]=(string)$cents;
 }
 if(count($retail)!==count($ids))rejectSheet('INCOMPLETE_PUBLIC_CATALOG');
 if(!stream_is_local($argv[2])||str_contains($argv[2],'://')||!is_file($argv[2]))rejectSheet('PRIVATE_FILE_REQUIRED');
 $raw=file_get_contents($argv[2],false,null,0,65537);
 if(!is_string($raw)||strlen($raw)>65536||str_contains($raw,"\0"))rejectSheet('INVALID_PRIVATE_INPUT');
 $mode='--candidate';
}
$lines=explode("\n",rtrim(str_replace("\r\n","\n",$raw),"\n"));
if(str_getcsv(array_shift($lines),',','"','')!==$header)rejectSheet('INVALID_HEADER');
$rows=[];
foreach($lines as $line){
 $fields=str_getcsv($line,',','"','');
 if(count($fields)!==count($header)||!in_array($fields[0],$ids,true)||isset($rows[$fields[0]]))rejectSheet('INVALID_OR_DUPLICATE_ROW');
 $rows[$fields[0]]=array_combine($header,$fields);
}
if(count($rows)!==count($ids))rejectSheet('INCOMPLETE_CATALOG');
// Private pricing input only. 100 bps = 1% of gross receipts, including fixed fees.
// Measure across all funding methods. Exclude these fees from variable service costs.
$rate=getenv('AIVISIORY_PAYMENT_COST_BPS');
if($rate!==false&&(!preg_match('/^(0|[1-9][0-9]{0,3})$/D',$rate)||(int)$rate>=3000))rejectSheet('INVALID_PROCESSING_RATE');
$processing=(int)$rate;
$prices=$report=[];
foreach($ids as $id){
 $row=$rows[$id];
 $cost=$row['max_variable_cost_micro_usd'];
 $price=$retail[$id]??$row['client_price_cents'];
 $errors=[];
 $minimum=null;
 if(!preg_match('/^[1-9][0-9]{0,14}$/D',$cost)||(int)$cost>900000000000000)$errors[]='INVALID_COST';
 else $minimum=TargetMarginPolicy::serviceFloor((int)$cost,$processing);
 if(!FixedJobQuoteRegistry::validCostReference($row['cost_reference']))$errors[]='COST_REFERENCE_REQUIRED';
 if($row['approval']!=='APPROVED')$errors[]='APPROVAL_REQUIRED';
 $item=['verified'=>true,'payment_cost_bps'=>$processing,'billing_model'=>'FIXED_PRICE','currency'=>'USD',
  'client_price_cents'=>preg_match('/^[1-9][0-9]{0,8}$/D',$price)?(int)$price:null,
  'max_variable_cost_micro_usd'=>$minimum===null?null:(int)$cost,'valid_until_utc'=>$row['valid_until_utc'],
  'cost_reference'=>$row['cost_reference']];
 try{FixedJobQuoteRegistry::checkCommercialItem($id,$item);}
 catch(DomainException $e){if(!in_array($e->getMessage(),$errors,true))$errors[]=$e->getMessage();}
 if(!$errors)$prices[$id]=$item;
 $report[$id]=['minimum_price_cents'=>$minimum,'errors'=>$errors];
}
$ok=count($prices)===count($ids);
if($mode==='--candidate'&&!$ok)rejectSheet('BLOCKED_USE_CHECK');
$result=$mode==='--candidate'?['services'=>$prices]:['payment_cost_bps'=>$rate===false?null:$processing,'approved_rows'=>count($prices),'services'=>$report];
echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
exit($ok?0:2);
