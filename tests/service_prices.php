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
putenv('AIVISIORY_PAYMENT_COST_BPS');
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
// Synthetic blended rate, unrelated to any merchant's actual PayPal tariff.
putenv('AIVISIORY_PAYMENT_COST_BPS=400');
$boundary=str_replace('3001,2','5200,2',$csv);
$withFees=json_decode(sheet('--candidate',$boundary),true,64,JSON_THROW_ON_ERROR);
if(count($withFees['services'])!==35)throw new RuntimeException('Partial price sheet');
foreach($withFees['services'] as $id=>$item){
 if($item['payment_cost_bps']!==400||$item['client_price_cents']!==2)throw new RuntimeException('Fee not preserved');
 $item['max_variable_cost_micro_usd']++;
 try{FixedJobQuoteRegistry::checkCommercialItem($id,$item);throw new RuntimeException('Fee bypass');}
 catch(DomainException $e){if($e->getMessage()!=='MARGIN_BELOW_TARGET')throw $e;}
}
$below=str_replace('5200,2','5201,2',$boundary);
sheet('--candidate',$below,2);
$floor=json_decode(sheet('--check',$below,2),true,64,JSON_THROW_ON_ERROR);
if($floor['services']['page_seo']['minimum_price_cents']!==3)throw new RuntimeException('Fee rounding');
foreach(['-1','3000','4%','2.5',''] as $bad){
 putenv('AIVISIORY_PAYMENT_COST_BPS='.$bad);
 sheet('--candidate',$csv,2);
}
putenv('AIVISIORY_PAYMENT_COST_BPS');
if(hash_file('sha256',$path)!==$before)throw new RuntimeException('Active prices modified');
echo "PASS 35-service sheet, approval, rounding, expiry, duplicates, registry and provider cap\n";
