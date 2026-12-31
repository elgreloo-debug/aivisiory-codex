<?php
declare(strict_types=1);
use AIVisiory\Finance\FixedJobQuoteRegistry;
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';
function sheet(string|array $mode,string $input='',int $expected=0):string {
 $p=proc_open([PHP_BINARY,'scripts/prepare_service_prices.php',...((array)$mode)],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__));
 fwrite($pipes[0],$input);fclose($pipes[0]);
 $output=stream_get_contents($pipes[1]);fclose($pipes[1]);
 $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
 if(proc_close($p)!==$expected||($expected&&($mode==='--candidate'||is_array($mode))&&$output!==''))throw new RuntimeException('Unexpected sheet result '.$err);
 return $output;
}
$path=__DIR__.'/../config/verified_fixed_prices.json';
$before=hash_file('sha256',$path);
$template=sheet('--template');
$rows=explode("\n",trim($template));
if(count($rows)!==36)throw new RuntimeException('Incomplete template');
sheet('--candidate',$template,2);
$day=gmdate('Y-m-d',time()+86400);
$csv=str_replace(',,,,,',",3001,2,$day,invoice-42,APPROVED",$template);
$report=json_decode(sheet('--check',$csv),true,64,JSON_THROW_ON_ERROR);
if($report['approved_rows']!==35||$report['services']['page_seo']['minimum_price_cents']!==2)throw new RuntimeException('Rounding');
foreach([['3001,2','3001,1'],['3001,2','3001,2.0'],['3001,2','0,2'],[$day,'2000-01-01'],[$day,'2099-02-29'],
 ['invoice-42','DEMO'],['APPROVED',''],['page_seo','not_a_service']] as [$a,$b])sheet('--candidate',str_replace($a,$b,$csv),2);
sheet('--candidate',$csv.explode("\n",$csv)[1]."\n",2);
sheet('--candidate',substr($csv,0,strrpos(trim($csv),"\n")),2);
$tmp=tempnam(sys_get_temp_dir(),'quote-');
try{
 $public=sheet('--public-template');
 if(str_contains($public,'cost_reference')||str_contains($public,'max_variable_cost'))throw new RuntimeException('Private columns');
 $lines=explode("\n",trim($public));
 $titles=array_column(json_decode(file_get_contents(__DIR__.'/../config/services.json'),true),'title_ru','id');
 $header=array_shift($lines);
 $out=fopen('php://memory','w+');
 fwrite($out,$header."\n");
 foreach(array_reverse($lines) as $line){
  [$id,$label]=str_getcsv($line,',','"','');
  if($titles[$id]!==$label)throw new RuntimeException('Service mismatch');
  fputcsv($out,[$id,$label,$id==='page_seo'?'0,03':'0.02'],',','"','');
 }
 rewind($out);$edited=stream_get_contents($out);fclose($out);
 file_put_contents($tmp,$csv);
 $merge=['--merge-public',$tmp];
 $ready=sheet($merge,"\xEF\xBB\xBF".$edited);
 $items=json_decode($ready,true,64,JSON_THROW_ON_ERROR)['services'];
 if(count($items)!==35||$items['page_seo']['client_price_cents']!==3||$items['reports']['client_price_cents']!==2)
  throw new RuntimeException('Invalid retail import');
 foreach(['0.01','-1','0','0.001','=1+1',''] as $bad)sheet($merge,str_replace('0.02',$bad,$edited),2);
 sheet($merge,str_replace('page_seo','reports',$edited),2);
 file_put_contents($tmp,$template);
 sheet($merge,$edited,2);
 file_put_contents($tmp,sheet('--candidate',$csv));
 $ids=array_keys($report['services']);
 if(FixedJobQuoteRegistry::commercialBlocks($ids,$tmp)!==[])throw new RuntimeException('Mismatch with registry');
 try{FixedJobQuoteRegistry::commercial('page_seo',$tmp,3002);throw new RuntimeException('Provider ceiling bypassed');}
 catch(DomainException $e){if($e->getMessage()!=='COST_NOT_VERIFIED')throw $e;}
 file_put_contents($tmp,'{');
 if(count(FixedJobQuoteRegistry::commercialBlocks($ids,$tmp))!==35)throw new RuntimeException('Invalid registry');
}finally{unlink($tmp);}
// A payment receipt must never influence the 35 retail quotes or their margin floor.
putenv('AIVISIORY_PAYMENT_COST_BPS=0');
$boundary=str_replace('3001,2','6000,2',$csv);
$withoutFees=sheet('--candidate',$boundary);
putenv('AIVISIORY_PAYMENT_COST_BPS=400');
if(sheet('--candidate',$boundary)!==$withoutFees)throw new RuntimeException('Payment cost changed retail prices');
foreach(json_decode($withoutFees,true,64,JSON_THROW_ON_ERROR)['services'] as $id=>$item){
 if(array_key_exists('payment_cost_bps',$item))throw new RuntimeException('Payment cost leaked into price');
 FixedJobQuoteRegistry::checkCommercialItem($id,$item+['payment_cost_bps'=>400]);
}
sheet('--candidate',str_replace('6000,2','6001,2',$boundary),2);
putenv('AIVISIORY_PAYMENT_COST_BPS');
if(hash_file('sha256',$path)!==$before)throw new RuntimeException('Active prices modified');
echo "PASS 35-service sheet, approval, rounding, expiry, duplicates, registry and provider cap\n";

$usage=['service_id'=>'page_seo','run_id'=>'run-1','receipt_id'=>'request-1',
 'kind'=>'TOKEN_ESTIMATE','micro_usd'=>3000,'billable'=>false,'reference_date'=>gmdate('Y-m-d')];
$draft=json_decode(sheet('--usage-draft',json_encode([$usage,
 ['receipt_id'=>'request-2','kind'=>'REPORTED_TASK','micro_usd'=>1]+$usage,
 ['run_id'=>'run-2','receipt_id'=>'request-3','micro_usd'=>2800]+$usage])),true,64,JSON_THROW_ON_ERROR);
$price=$draft['services']['page_seo'];
if($draft['receipt_count']!==3||$draft['services_with_receipts']!==1||
 $draft['reported_task_micro_usd']!==1||$draft['estimated_token_micro_usd']!==5800||
 $draft['included_micro_usd']!==5801||$price['estimated_token_micro_usd']!==5800||
 $draft['services']['reports']['reported_task_micro_usd']!==null)
 throw new RuntimeException('Reported and estimated usage must stay separate');
if(count($draft['services'])!==35||$draft['billable']!==false||$price['max_observed_micro_usd']!==3001||
 $price['runs']!==2||$price['minimum_price_cents']!==2||$draft['services']['reports']['minimum_price_cents']!==null)
 throw new RuntimeException('Unsafe usage draft');
foreach([[],[$usage,$usage],[['kind'=>'PAYMENT_FEE']+$usage],[['micro_usd'=>0]+$usage],
 [['reference_date'=>'2026-02-30']+$usage],[['service_id'=>'unknown']+$usage],[['billable'=>true]+$usage],
 [['micro_usd'=>0.5]+$usage],[['kind'=>'REFERENCE_ONLY']+$usage]] as $bad)
 sheet('--usage-draft',json_encode($bad),2);
if(hash_file('sha256',$path)!==$before)throw new RuntimeException('Active prices modified');
echo "PASS usage aggregation, independent runs, duplicate rejection, no payment fee or invented price\n";

$control=['service_id'=>'backlinks','receipt_id'=>'control-1','purpose'=>'control','kind'=>'REPORTED_TASK']+$usage;
$split=json_decode(sheet('--usage-draft',json_encode([$usage,$control])),true,64,JSON_THROW_ON_ERROR);
if($split['control_receipt_count']!==1||$split['receipt_count']!==2||$split['services_with_receipts']!==1||
 $split['control_reported_micro_usd']!==3000||$split['control_estimated_micro_usd']!==0||
 $split['included_micro_usd']!==3000||$split['services']['backlinks']['minimum_price_cents']!==null)
 throw new RuntimeException('Control receipt affected service pricing');
sheet('--usage-draft',json_encode([$usage,['purpose'=>'control']+$usage]),2);
sheet('--usage-draft',json_encode([['purpose'=>null]+$usage]),2);
sheet('--usage-draft',json_encode([['purpose'=>'unknown']+$usage]),2);
echo "PASS control costs isolated from quote, run maxima and service coverage\n";

$failure=['kind'=>'UNPRICED','micro_usd'=>null,'receipt_id'=>'failure-1']+$usage;
$partial=json_decode(sheet('--usage-draft',json_encode([$failure,$usage])),true,64,JSON_THROW_ON_ERROR);
$item=$partial['services']['page_seo'];
if($partial['receipt_count']!==1||$partial['unpriced_count']!==1||$partial['included_micro_usd']!==3000||
 $item['minimum_price_cents']!==null||$item['max_observed_micro_usd']!==null||$item['reported_task_micro_usd']!==null||
 $item['evidence']!=='INCOMPLETE'||$partial['services']['reports']['evidence']!=='NO_DIRECT_RECEIPT'||
 $price['evidence']!=='MIXED'||$split['services']['page_seo']['evidence']!=='ESTIMATE_ONLY')
 throw new RuntimeException('Missing usage turned into a price');
foreach([[$failure,$failure],[['purpose'=>'control']+$failure],[['micro_usd'=>0]+$failure]] as $invalid)
 sheet('--usage-draft',json_encode($invalid),2);
echo "PASS unknown costs suppress pricing after retries, missing provider amounts remain null\n";
