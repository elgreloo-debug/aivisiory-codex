<?php
declare(strict_types=1);
use AIVisiory\Finance\FixedJobQuoteRegistry;
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';
function sheet(string $mode,string $input='',int $expected=0):string {
 $p=proc_open([PHP_BINARY,'scripts/prepare_service_prices.php',$mode],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__));
 fwrite($pipes[0],$input);fclose($pipes[0]);
 $output=stream_get_contents($pipes[1]);fclose($pipes[1]);
 $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
 if(proc_close($p)!==$expected||($expected&&$mode==='--candidate'&&$output!==''))throw new RuntimeException('Unexpected sheet result '.$err);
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
 file_put_contents($tmp,sheet('--candidate',$csv));
 $ids=array_keys($report['services']);
 if(FixedJobQuoteRegistry::commercialBlocks($ids,$tmp)!==[])throw new RuntimeException('Mismatch with registry');
 try{FixedJobQuoteRegistry::commercial('page_seo',$tmp,3002);throw new RuntimeException('Provider ceiling bypassed');}
 catch(DomainException $e){if($e->getMessage()!=='COST_NOT_VERIFIED')throw $e;}
 file_put_contents($tmp,'{');
 if(count(FixedJobQuoteRegistry::commercialBlocks($ids,$tmp))!==35)throw new RuntimeException('Invalid registry');
}finally{unlink($tmp);}
if(hash_file('sha256',$path)!==$before)throw new RuntimeException('Active prices modified');
echo "PASS 35-service sheet, approval, rounding, expiry, duplicates, registry and provider cap\n";
