<?php
declare(strict_types=1);
use AIVisiory\Finance\{FixedJobQuoteRegistry,TargetMarginPolicy};
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';

// Offline only. Never writes the active registry or contacts a provider.
$mode=$argv[1]??'';
$merge=$argc===3&&$mode==='--merge-public';
if(!$merge&&($argc!==2||!in_array($mode,['--usage-draft','--template','--public-template','--check','--candidate'],true))){
 fwrite(STDERR,"Usage: php scripts/prepare_service_prices.php --usage-draft | --template | --public-template | --check | --candidate | --merge-public private.csv < public.csv\n");exit(64);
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
// Input is a JSON list of redacted api_cost_reference outputs with three IDs.
// One run may include several API calls. Observed cost is not an approved ceiling.
if($mode==='--usage-draft'){
 try{$records=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
 catch(JsonException){rejectSheet('INVALID_USAGE_LIST');}
 if(!is_array($records)||!array_is_list($records)||!$records)rejectSheet('INVALID_USAGE_LIST');
 $seen=$runs=$byService=$missing=[];
 $totals=['REPORTED_TASK'=>0,'TOKEN_ESTIMATE'=>0];
 $controls=$totals;$controlCount=0;
 foreach($records as $record){
  if(!is_array($record)||array_diff(array_keys($record),['service_id','run_id','receipt_id','kind','micro_usd','reference_date','billable','purpose']))
   rejectSheet('INVALID_USAGE_ROW');
  $id=$record['service_id']??null;
  $date=$record['reference_date']??null;
  $cost=$record['micro_usd']??null;
  foreach(['run_id','receipt_id'] as $key)
   if(!is_string($record[$key]??null)||!preg_match('/^[a-zA-Z0-9_.:-]{1,100}$/D',$record[$key]))rejectSheet('INVALID_USAGE_ID');
  // A failed call with unknown usage must block the proposed price even after a successful retry.
  $unknown=($record['kind']??null)==='UNPRICED';
  if(!in_array($id,$ids,true)||($record['billable']??null)!==false||
     ($unknown?(!array_key_exists('micro_usd',$record)||$cost!==null||($record['purpose']??'service')!=='service'):
      (!in_array($record['kind']??null,['TOKEN_ESTIMATE','REPORTED_TASK'],true)||
       !is_int($cost)||$cost<=0||$cost>900000000000000))||
     !is_string($date)||!preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/D',$date,$m)||
     !checkdate((int)$m[2],(int)$m[3],(int)$m[1])||$date>gmdate('Y-m-d'))rejectSheet('INVALID_USAGE_ROW');
  $receipt=$record['receipt_id'];$run=$record['run_id'];
  if(isset($seen[$receipt]))rejectSheet('DUPLICATE_RECEIPT');
  $seen[$receipt]=true;
  $kind=$record['kind'];
  // Control runs can use a different URL. Audit the expense without inflating the service price.
  if(array_key_exists('purpose',$record)&&!in_array($record['purpose'],['service','control'],true))
   rejectSheet('INVALID_USAGE_PURPOSE');
  if(($record['purpose']??'service')==='control'){
   $controlCount++;
   $controls[$kind]+=$cost;
   if(array_sum($controls)+array_sum($totals)>900000000000000)rejectSheet('COST_OVERFLOW');
   continue;
  }
  if($unknown){
   $missing[$id]=($missing[$id]??0)+1;
   continue;
  }
  $totals[$kind]+=$cost;
  if(array_sum($controls)+array_sum($totals)>900000000000000)rejectSheet('COST_OVERFLOW');
  $byService[$id][$kind]=($byService[$id][$kind]??0)+$cost;
  $sum=($runs[$id][$run]??0)+$cost;
  if($sum>900000000000000)rejectSheet('COST_OVERFLOW');
  $runs[$id][$run]=$sum;
 }
 $draft=[];
 foreach($ids as $id){
  $series=$runs[$id]??[];
  $max=$series&&!isset($missing[$id])?max($series):null;
  $evidence=isset($missing[$id])?'INCOMPLETE':match(true){
   isset($byService[$id]['TOKEN_ESTIMATE'],$byService[$id]['REPORTED_TASK'])=>'MIXED',
   isset($byService[$id]['TOKEN_ESTIMATE'])=>'ESTIMATE_ONLY',
   isset($byService[$id]['REPORTED_TASK'])=>'REPORTED_ONLY',
   default=>'NO_DIRECT_RECEIPT',
  };
  $draft[$id]=['runs'=>count($series),'evidence'=>$evidence,'unpriced_count'=>$missing[$id]??0,
    'reported_task_micro_usd'=>$byService[$id]['REPORTED_TASK']??null,
    'estimated_token_micro_usd'=>$byService[$id]['TOKEN_ESTIMATE']??null,
    'max_observed_micro_usd'=>$max,
    'minimum_price_cents'=>$max===null?null:TargetMarginPolicy::demoAtTarget($max,7000)['minimum_price_cents_for_target']];
 }
 echo json_encode(['billable'=>false,'approval_required'=>true,
  'receipt_count'=>count($seen)-array_sum($missing),'unpriced_count'=>array_sum($missing),'control_receipt_count'=>$controlCount,
  'control_reported_micro_usd'=>$controls['REPORTED_TASK'],'control_estimated_micro_usd'=>$controls['TOKEN_ESTIMATE'],
  'services_with_receipts'=>count($byService),
  'reported_task_micro_usd'=>$totals['REPORTED_TASK'],
  'estimated_token_micro_usd'=>$totals['TOKEN_ESTIMATE'],
  'included_micro_usd'=>array_sum($totals),'services'=>$draft],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
 exit;
}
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
$prices=$report=[];
foreach($ids as $id){
 $row=$rows[$id];
 $cost=$row['max_variable_cost_micro_usd'];
 $price=$retail[$id]??$row['client_price_cents'];
 $errors=[];
 $minimum=null;
 if(!preg_match('/^[1-9][0-9]{0,14}$/D',$cost)||(int)$cost>900000000000000)$errors[]='INVALID_COST';
 else $minimum=TargetMarginPolicy::demoAtTarget((int)$cost,7000)['minimum_price_cents_for_target'];
 if(!FixedJobQuoteRegistry::validCostReference($row['cost_reference']))$errors[]='COST_REFERENCE_REQUIRED';
 if($row['approval']!=='APPROVED')$errors[]='APPROVAL_REQUIRED';
 $item=['verified'=>true,'billing_model'=>'FIXED_PRICE','currency'=>'USD',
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
$result=$mode==='--candidate'?['services'=>$prices]:['approved_rows'=>count($prices),'services'=>$report];
echo json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
exit($ok?0:2);
