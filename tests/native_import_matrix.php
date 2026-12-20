<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/NativeBatchImport.php';
use AIVisiory\ServiceWorkbench\{NativeImport,NativeBatchImport,Executor,ReportComparison};

$checks=0;
function verifyImport(bool $ok,string $label):void {
    global $checks;
    if(!$ok)throw new RuntimeException($label);
    ++$checks;
}
function rejectImport(callable $action,string $reason):void {
    try{$action();}catch(InvalidArgumentException|DomainException $e){
        verifyImport($e->getMessage()===$reason,$reason.' got '.$e->getMessage());
        return;
    }
    throw new RuntimeException('accepted '.$reason);
}
function bothImports(string $service,array $doc):array {
    $header=$doc;
    $rows=$doc['response']['rows'];
    $header['response']['rows']=[];
    $manifest=NativeBatchImport::describe($service,$header,count($rows));
    $chunk=NativeBatchImport::normalize($service,$manifest,['header'=>$header,'rows'=>$rows,'file_rows'=>count($rows)]);
    $single=NativeImport::normalize($service,$doc);
    verifyImport($single===$chunk,$service.' single and batch differ');
    return $single;
}
$period=['start'=>'2026-10-20','end'=>'2026-11-03'];
$names=static fn(array $values)=>array_map(static fn($name)=>compact('name'),$values);
$values=static fn(array $items)=>array_map(static fn($value)=>compact('value'),$items);
$zones=['UTC','Europe/Kyiv','America/New_York','Asia/Kathmandu','Pacific/Auckland'];
$context=['property'=>'properties/123','complete'=>true,'sampled'=>false];
foreach([0=>'JPY KRW',2=>'USD EUR UAH GBP CAD AUD CHF CNY',3=>'BHD KWD'] as $digits=>$codes){
    foreach(explode(' ',$codes) as $currency)foreach($zones as $zone){
        $money=[0=>'12',2=>'12.34',3=>'12.345'][$digits];
        $minor=[0=>12,2=>1234,3=>12345][$digits];
        $doc=['provider'=>'google_ga4','period'=>$period,'request_context'=>$context+['timezone'=>$zone],
            'response'=>['dimensionHeaders'=>$names(['sessionDefaultChannelGroup','pageLocation','date']),
            'metricHeaders'=>$names(['totalRevenue','keyEvents','sessions','sessionsWithKeyEvents']),
            'metadata'=>['currencyCode'=>$currency,'timeZone'=>$zone],'rowCount'=>1,
            'rows'=>[['dimensionValues'=>$values(['Organic Search','https://example.org/a','20261101']),
                'metricValues'=>$values([$money,'3','12','2'])]]]];
        $result=bothImports('ga4',$doc);
        verifyImport($result['rows'][0]['revenue_cents']===$minor&&$result['_source_context']['currency_minor_digits']===$digits,$currency);
        verifyImport($result['rows'][0]['date']==='2026-11-01'&&$result['_source_context']['timezone']===$zone,$zone);
        $corrected=$doc;
        $corrected['response']['rows'][0]['metricValues'][0]['value']='-'.$money;
        verifyImport(bothImports('ga4',$corrected)['rows'][0]['revenue_cents']===-$minor,'refund');
        $bad=$doc;
        $bad['response']['rows'][0]['metricValues'][0]['value']=$money.($digits?'1':'.1');
        rejectImport(fn()=>NativeImport::normalize('ga4',$bad),'MONEY_PRECISION_LOSS');
        $bad=$doc;
        $bad['response']['metadata']['timeZone']='Asia/Tokyo';
        rejectImport(fn()=>NativeImport::normalize('ga4',$bad),'NATIVE_TIMEZONE_MISMATCH');
        $bad['response']['rows']=[];
        rejectImport(fn()=>NativeBatchImport::describe('ga4',$bad,1),'NATIVE_TIMEZONE_MISMATCH');
    }
}
$ga=Executor::run('ga4',$doc,1);
verifyImport($ga['metrics']['sessions']===12&&$ga['metrics']['revenue_cents']===12345,'GA4 report');
$changed=$doc;
$changed['response']['metadata']['currencyCode']='BHD';
verifyImport(ReportComparison::compare($ga,Executor::run('ga4',$changed,1))['not_measured']!==[],'cross-currency');
foreach(['desktop','mobile','tablet'] as $device){
    $gsc=['provider'=>'google_gsc','period'=>$period,'request_context'=>['property'=>'sc-domain:example.org',
        'dimensions'=>['country','query','device','date','page'],'timezone'=>'America/Los_Angeles','sampled'=>false,'complete'=>true],
        'response'=>['rows'=>[['keys'=>['usa','item',$device,'2026-11-01','https://example.org/a'],'clicks'=>5,'impressions'=>10,'position'=>2]]]];
    verifyImport(bothImports('gsc',$gsc)['rows'][0]['device']===$device,'GSC device');
    $before=Executor::run('gsc',$gsc,1);
    $gsc['response']['rows'][0]['clicks']=2;
    $after=Executor::run('gsc',$gsc,1);
    verifyImport($before['metrics']['clicks']===5&&$after['metrics']['clicks']===2,'corrected report');
    $gsc['request_context']['startRow']=1;
    verifyImport(bothImports('gsc',$gsc)['_source_context']['complete']===false,'partial page');
}
echo "PASS $checks import checks, 12 currencies, 5 time zones, GA4 refunds, GSC revisions, no provider calls\n";
