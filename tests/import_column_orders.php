<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/NativeBatchImport.php';
use AIVisiory\ServiceWorkbench\{NativeImport,NativeBatchImport};

function orders(array $map):Generator {
    if (!$map) {yield [];return;}
    foreach ($map as $key=>$v) {
        $rest=$map;
        unset($rest[$key]);
        foreach (orders($rest) as $tail) yield [$key=>$v]+$tail;
    }
}
function paths(string $service,array $document,array $expected):void {
    $direct=NativeImport::normalize($service,$document);
    if ($direct['rows']!==[$expected]) throw new RuntimeException('Direct order changed '.$service);
    // Query and cannibalization reports are direct-only consumers.
    if (!in_array($service,['gsc','ga4'],true)) return;
    $header=$document;
    $rows=$document['response']['rows'];
    $header['response']['rows']=[];
    $manifest=NativeBatchImport::describe($service,$header,count($rows));
    $batch=NativeBatchImport::normalize($service,$manifest,compact('rows','header')+['file_rows'=>count($rows)]);
    if ($direct!==$batch) throw new RuntimeException('Order changed '.$service);
}
$period=['start'=>'2026-01-01','end'=>'2026-01-31'];
$url='https://example.org/post';
$base=['complete'=>true,'sampled'=>false];
$gsc=0;
foreach ([[],['country'=>'usa'],['device'=>'mobile'],['country'=>'usa','device'=>'mobile']] as $extra) {
    foreach (orders(['date'=>'2026-01-15','query'=>'test','page'=>$url]+$extra) as $columns) {
        $doc=['provider'=>'google_gsc','period'=>$period,
            'request_context'=>$base+['property'=>'sc-domain:example.org','dimensions'=>array_keys($columns)],
            'response'=>['rows'=>[['keys'=>array_values($columns),'clicks'=>2,'impressions'=>8,'position'=>1.5]]]];
        foreach (['gsc','gsc_queries','cannibalization'] as $service) {
            paths($service,$doc,['date'=>'2026-01-15','query'=>'test','url'=>$url,'device'=>$columns['device']??'all',
                'country'=>$columns['country']??'all','clicks'=>2,'impressions'=>8,'position'=>1.5]);
            ++$gsc;
        }
    }
}
$gscDocument=$doc;
$headers=static fn($map)=>array_map(static fn($name)=>compact('name'),array_keys($map));
$values=static fn($map)=>array_map(static fn($value)=>compact('value'),array_values($map));
$ga=0;
foreach(orders(['date'=>'20260115','pageLocation'=>$url,'sessionDefaultChannelGroup'=>'Organic Search']) as $dims) {
    foreach ([['conversions'=>'1.25'],['keyEvents'=>'1.25'],['conversions'=>'1.25','keyEvents'=>'1.250']] as $events) {
        foreach ([[],['sessionsWithKeyEvents'=>'1']] as $optional) {
            foreach (orders(['sessions'=>'5','totalRevenue'=>'-3.45']+$events+$optional) as $metrics) {
                $doc=['provider'=>'google_ga4','period'=>$period,'request_context'=>$base+['property'=>'properties/123'],
                    'response'=>['dimensionHeaders'=>$headers($dims),'metricHeaders'=>$headers($metrics),
                        'metadata'=>['currencyCode'=>'USD','timeZone'=>'UTC'],'rowCount'=>1,
                        'rows'=>[['dimensionValues'=>$values($dims),'metricValues'=>$values($metrics)]]]];
                paths('ga4',$doc,['date'=>'2026-01-15','url'=>$url,'channel'=>'Organic Search','sessions'=>5,
                    'conversions'=>1.25,'revenue_cents'=>-345]+($optional?['converted_sessions'=>1]:[]));
                ++$ga;
            }
        }
    }
}
if ($ga!==1224||$gsc!==522) throw new RuntimeException('Coverage changed');
echo "PASS $gsc GSC direct (174 also batch), $ga GA4 direct and batch column orders\n";
function rejectOrder(string $service,array $document,string $code):void {
    foreach ([false,true] as $batch) {
        try {
            if (!$batch) NativeImport::normalize($service,$document);
            else {
                $header=$document;
                $rows=$header['response']['rows'];
                $header['response']['rows']=[];
                $manifest=NativeBatchImport::describe($service,$header,1);
                NativeBatchImport::normalize($service,$manifest,compact('rows','header')+['file_rows'=>1]);
            }
            throw new RuntimeException("Accepted $code");
        } catch (InvalidArgumentException $e) {
            if ($e->getMessage()!==$code) throw $e;
        }
    }
}
foreach (['country','searchAppearance'] as $column) {
    $bad=$gscDocument;
    $bad['request_context']['dimensions']=['date','query','page','country',$column];
    rejectOrder('gsc',$bad,'NATIVE_DIMENSIONS_REQUIRED');
}
foreach (['dimensionHeaders'=>['date','source'], 'metricHeaders'=>['sessions','unknownMetric']] as $key=>$replacements) {
    foreach ($replacements as $name) {
        $bad=$doc;
        $bad['response'][$key][0]['name']=$name;
        rejectOrder('ga4',$bad,'NATIVE_HEADERS_REQUIRED');
    }
}
foreach (['dimensionValues','metricValues'] as $key) {
    $bad=$doc;
    array_pop($bad['response']['rows'][0][$key]);
    rejectOrder('ga4',$bad,'NATIVE_KEYS_MISMATCH');
}
$bad=$doc;
$index=array_search('conversions',array_keys($metrics),true);
$bad['response']['rows'][0]['metricValues'][$index]['value']='3';
rejectOrder('ga4',$bad,'NATIVE_EVENT_METRIC_CONFLICT');
echo "PASS 18 refusals for unsupported, duplicate, truncated or conflicting columns\n";
