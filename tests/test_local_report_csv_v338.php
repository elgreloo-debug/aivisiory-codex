<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(dirname(__DIR__).'/config/services.json');
$record=['report_id'=>'safe-123','title'=>'SEO, Quarterly','sections'=>[['heading'=>'Keywords','body'=>"First line\nSecond line"],['heading'=>'=HYPERLINK("https://evil.example")','body'=>"  +SUM(1,2)"],['heading'=>'Quoted "heading"','body'=>'@cmd']]];
$result=$gateway->exportReportCsv('safe-123',$record);
if(($result['result']['section_count']??null)!==3||($result['billable']??true)!==false)throw new RuntimeException('CSV_METADATA_FAILED');
$handle=fopen('php://temp','w+');fwrite($handle,$result['result']['csv']);rewind($handle);
$rows=[];while(($row=fgetcsv($handle,0,',','"',''))!==false)$rows[]=$row;fclose($handle);
if(count($rows)!==4||$rows[1][4]!=="First line\nSecond line"||$rows[2][3][0]!=="'"||$rows[2][4][0]!=="'"||$rows[3][4][0]!=="'")throw new RuntimeException('CSV_ESCAPE_FAILED');
foreach([['wrong',$record],['safe-123',['report_id'=>'safe-123','title'=>'T','sections'=>[['heading'=>'H','body'=>[]]]]]] as [$id,$data]){
 $failed=false;try{$gateway->exportReportCsv($id,$data);}catch(InvalidArgumentException|DomainException $e){$failed=true;}
 if(!$failed)throw new RuntimeException('INVALID_REPORT_ACCEPTED');
}
echo "PASS CSV report export v338\n";
