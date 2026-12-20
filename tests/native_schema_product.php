<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/NativeBatchImport.php';
use AIVisiory\ServiceWorkbench\{NativeImport,NativeBatchImport};

function schemaOrders(array $names):Generator {
    if (!$names) { yield []; return; }
    foreach ($names as $name)
        foreach (schemaOrders(array_diff($names,[$name])) as $rest) yield [$name,...$rest];
}
function schemaAssert(bool $ok,string $message):void {
    if (!$ok) throw new RuntimeException($message);
}
function schemaDocument(string $service,array $doc,array $expected,array $context):void {
    $direct=NativeImport::normalize($service,$doc);
    $rows=$doc['response']['rows'];
    $header=$doc;
    $header['response']['rows']=[];
    if(in_array($service,['gsc','ga4'],true)){
        $manifest=NativeBatchImport::describe($service,$header,count($rows));
        $batch=NativeBatchImport::normalize($service,$manifest,compact('header','rows')+['file_rows'=>count($rows)]);
        schemaAssert($direct===$batch,'Batch metadata or rows differ');
    }else{
        // Query and cannibalization consumers accept direct input only.
        try {
            NativeBatchImport::describe($service,$header,count($rows));
            throw new RuntimeException('Unexpected batch route');
        } catch(InvalidArgumentException $error){
            if($error->getMessage()!=='INVALID_NATIVE_MANIFEST')throw $error;
        }
    }
    schemaAssert($direct['rows']===$expected,'Row differs from literal expected output');
    sort($context["dimensions"],SORT_STRING); // Identity ignores dimension order after row mapping.
    foreach($context as $key=>$value) schemaAssert(($direct['_source_context'][$key]??null)===$value,"Mismatch in $key");
    if($service==='ga4') schemaAssert($direct['currency']===$doc['response']['metadata']['currencyCode'],'Currency mismatch');
}
function schemaValues(array $order,array $data):array {
    return array_map(static fn($key)=>['value'=>$data[$key]],$order);
}
$contract=json_decode(file_get_contents(__DIR__.'/../config/import_contracts_v511.json'),true,16,JSON_THROW_ON_ERROR);
$ga4=$contract['google_ga4'];
$gsc=$contract['google_gsc'];
$gaDimensions=['date'=>'20261101','sessionDefaultChannelGroup'=>'Organic Search','pageLocation'=>'https://example.org/item'];
$metrics=['sessions'=>'9','keyEvents'=>'1.250','conversions'=>'1.25','sessionsWithKeyEvents'=>'1','totalRevenue'=>''];
$search=['date'=>'2026-11-01','query'=>'synthetic','page'=>'https://example.org/item','device'=>'tablet','country'=>'usa'];
foreach([[$ga4['dimensions_allowed'],$gaDimensions],[$ga4['metrics_allowed'],$metrics],[$gsc['dimensions_allowed'],$search]] as [$keys,$map])
    schemaAssert(count($keys)===count($map)&&!array_diff($keys,array_keys($map)),'Uncovered contract field');
$base=['period'=>['start'=>'2026-11-01','end'=>'2026-11-02']];
$context=['complete'=>true,'sampled'=>false];
$headers=static fn($names)=>array_map(static fn($name)=>compact('name'),$names);
$cases=0;
$zones=['UTC','Europe/Kyiv','America/New_York','Asia/Kathmandu','Pacific/Auckland'];
$amounts=[['JPY KRW',0,'123',123],['USD EUR UAH GBP CAD AUD CHF CNY',2,'123.04',12304],['BHD KWD',3,'123.004',123004]];
foreach($amounts as [$codes,$digits,$money,$minor])foreach(explode(' ',$codes) as $currency)foreach($zones as $zone){
    foreach(schemaOrders(array_keys($gaDimensions)) as $dims){
        foreach([['conversions'],['keyEvents'],['conversions','keyEvents']] as $events)
        foreach([[],['sessionsWithKeyEvents']] as $optional)
        foreach(schemaOrders(['sessions','totalRevenue',...$events,...$optional]) as $names){
            $rows=$expected=[];
            foreach([['20261101','2026-11-01',$money,$minor],['20261102','2026-11-02','-'.$money,-$minor]] as [$raw,$iso,$input,$output]){
                $rows[]=['dimensionValues'=>schemaValues($dims,['date'=>$raw]+$gaDimensions),
                    'metricValues'=>schemaValues($names,['totalRevenue'=>$input]+$metrics)];
                $expected[]=['date'=>$iso,'url'=>'https://example.org/item','channel'=>'Organic Search',
                    'sessions'=>9,'conversions'=>1.25,'revenue_cents'=>$output]+($optional?['converted_sessions'=>1]:[]);
            }
            $doc=$base+['provider'=>'google_ga4','request_context'=>$context+['property'=>'properties/123','timezone'=>$zone],
                'response'=>['dimensionHeaders'=>$headers($dims),'metricHeaders'=>$headers($names),
                    'metadata'=>['timeZone'=>$zone,'currencyCode'=>$currency],'rowCount'=>2,'rows'=>$rows]];
            schemaDocument('ga4',$doc,$expected,$context+['dimensions'=>$dims,'metrics'=>$names,
                'currency_minor_digits'=>$digits,'timezone'=>$zone]);
            $cases++;
        }
    }
}
schemaAssert($cases===73440,'GA4 product size');
echo "PASS GA4 $cases combinations, 146880 expected rows per path, positive and negative revenue\n";
$cases=0;
foreach([[],['device'],['country'],['device','country']] as $extra)
foreach(schemaOrders([...$gsc['required_dimensions'],...$extra]) as $dims)
foreach(['gsc','gsc_queries','cannibalization'] as $service)
foreach([5,0,2] as $clicks){
    $keys=array_map(static fn($key)=>$search[$key],$dims);
    $doc=$base+['provider'=>'google_gsc','request_context'=>$context+['property'=>'sc-domain:example.org',
        'dimensions'=>$dims,'timezone'=>'America/Los_Angeles'],'response'=>['rows'=>[
            ['keys'=>$keys,'clicks'=>$clicks,'impressions'=>10,'position'=>2.5]]]];
    schemaDocument($service,$doc,[['date'=>'2026-11-01','query'=>'synthetic','url'=>'https://example.org/item',
        'device'=>in_array('device',$dims,true)?'tablet':'all','country'=>in_array('country',$dims,true)?'usa':'all',
        'clicks'=>$clicks,'impressions'=>10,'position'=>2.5]],$context+['dimensions'=>$dims,'timezone'=>'America/Los_Angeles']);
    $cases++;
}
schemaAssert($cases===1566,'GSC product size');
echo "PASS GSC $cases combinations, 3 services and revisions including zero\n";

// Day keys are local calendar labels. Never shift them on a DST boundary.
$zones=DateTimeZone::listIdentifiers();
schemaAssert(count($zones)>350,'Timezone database incomplete');
foreach($zones as $zone){
    $ga=$base+['provider'=>'google_ga4','request_context'=>$context+['property'=>'properties/123','timezone'=>$zone],
        'response'=>['dimensionHeaders'=>$headers(array_keys($gaDimensions)),'metricHeaders'=>$headers(['sessions','totalRevenue','keyEvents']),
            'metadata'=>['currencyCode'=>'EUR','timeZone'=>$zone],'rowCount'=>1,
            'rows'=>[['dimensionValues'=>schemaValues(array_keys($gaDimensions),$gaDimensions),
                'metricValues'=>[['value'=>'0'],['value'=>'-0.01'],['value'=>'0']]]]]];
    schemaDocument('ga4',$ga,[['date'=>'2026-11-01','url'=>'https://example.org/item','channel'=>'Organic Search',
        'sessions'=>0,'conversions'=>0,'revenue_cents'=>-1]],$context+['dimensions'=>array_keys($gaDimensions),'timezone'=>$zone]);
}
echo 'PASS '.count($zones)." canonical timezones, source day preserved\n";
foreach(['currencyCode'=>['XXX','eur','EURO'],'timeZone'=>['Not/AZone','UTC+INVALID']] as $field=>$values){
    foreach($values as $value){
        $bad=$ga;
        $bad['response']['metadata'][$field]=$value;
        unset($bad['request_context']['timezone']);
        foreach(['direct','batch'] as $path){
            try {
                if($path==='direct')NativeImport::normalize('ga4',$bad);
                else{
                    $bad['response']['rows']=[];
                    NativeBatchImport::describe('ga4',$bad,1);
                }
                throw new RuntimeException("Unexpected $field accepted");
            }catch(InvalidArgumentException $error){
                if($error->getMessage()!==($field==='currencyCode'?'UNSUPPORTED_CURRENCY_MINOR_UNIT':'INVALID_SOURCE_TIMEZONE'))throw $error;
            }
        }
    }
}
echo "PASS 10 currency and timezone refusals\n";
