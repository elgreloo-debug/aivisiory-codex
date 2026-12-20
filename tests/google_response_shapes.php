<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
use AIVisiory\Google\GoogleMetrics as M;

$request=M::ga4Payload('2026-11-01','2026-11-01');
$metrics=[['value'=>'2'],['value'=>'1'],['value'=>'0.25']];
$row=['dimensionValues'=>[['value'=>'20261101']],'metricValues'=>$metrics];
$daily=['metricHeaders'=>$request['metrics'],'dimensionHeaders'=>$request['dimensions'],'rows'=>[$row],'rowCount'=>1];
$period=['metricHeaders'=>$request['metrics'],'rows'=>[['metricValues'=>$metrics]],'rowCount'=>1];
$read=static fn($day,$total)=>M::ga4Window($request,static fn($q)=>isset($q['dimensions'])?$day:$total);
$verified=new ReflectionMethod(M::class,'verifiedRows');
$gsc=static fn($keys)=>$verified->invoke(null,'GSC',['rows'=>[[
    'keys'=>$keys,'clicks'=>1,'impressions'=>2,'ctr'=>0.5,'position'=>1,
]]],'2026-11-01','2026-11-01');
if ($read($daily,$period)[1]['sessions']!==2 || count($gsc(['2026-11-01']))!==1) throw new LogicException('valid reports rejected');
$cases=[
    'GSC extra dimension'=>fn()=>$gsc(['2026-11-01','unexpected']),
    'GA4 unknown envelope'=>fn()=>$read(['message'=>'failed'],$period),
    'GA4 wrong empty dimensions'=>fn()=>$read(['rowCount'=>0,'dimensionHeaders'=>[['name'=>'city']]],$period),
    'GA4 null empty metric headers'=>fn()=>$read(['rows'=>[],'metricHeaders'=>null],$period),
    'GA4 empty malformed'=>fn()=>$read([], $period),
    'GA4 extra unnamed field'=>fn()=>$read(['metricHeaders'=>[...$request['metrics'],[]]]+$daily,$period),
    'GA4 period shifted'=>fn()=>$read($daily,['metricHeaders'=>[[],...$request['metrics']]]+$period),
    'GA4 metadata type'=>fn()=>$read(['metadata'=>'invalid']+$daily,$period),
    'GA4 invalid threshold'=>fn()=>$read($daily,['metadata'=>['subjectToThresholding'=>0]]+$period),
    'GA4 sampling type'=>fn()=>$read(['metadata'=>['samplingMetadatas'=>false]]+$daily,$period),
    'GA4 invalid day header'=>fn()=>$read(['dimensionHeaders'=>'date']+$daily,$period),
    'GA4 invalid metrics'=>fn()=>$read($daily,['rows'=>[['metricValues'=>'bad']]]+$period),
];
$failed=[];
foreach ($cases as $label=>$case) {
    try { $case(); $failed[]=$label; }
    catch (UnexpectedValueException $e) { continue; }
    catch (TypeError $e) { $failed[]=$label.' TypeError'; }
}
if($failed)throw new LogicException(implode(', ',$failed));
echo "PASS Google valid reports and ".count($cases)." malformed responses rejected\n";

require_once __DIR__.'/../src/Google/GoogleReportResponse.php';
$decode=static fn($code,$raw,$service='searchconsole.googleapis.com',$ok=true)=>
    \AIVisiory\Google\GoogleReportResponse::decode(['ok'=>$ok,'http_status'=>$code,'body'=>$raw],$service);
foreach(['{}','{"rows":[]}','{"responseAggregationType":"byPage"}'] as $empty){
    if(M::normalizeGsc($decode(200,$empty))!==[])throw new LogicException('valid empty report rejected');
}
if($decode(200,json_encode($daily,JSON_THROW_ON_ERROR),'analyticsdata.googleapis.com')!==$daily)
    throw new LogicException('GA4 wire report changed');
$invalid=['[]','[1]','{"rows":{}}','{"rows":null}','{"rows":[[]]}','{"rows":[false]}','{"message":"unavailable"}',
          '{"metadata":[]}','{"error":null,"rows":[]}','{"rows":[],"responseAggregationType":{}}','{'];
foreach($invalid as $raw){
    try{$decode(200,$raw);throw new LogicException('Malformed response accepted');}
    catch(RuntimeException $e){if($e->getMessage()!=='GOOGLE_RESPONSE_INVALID')throw $e;}
}
foreach([[503,true],[204,true],[200,false]] as [$status,$ok]){
    try{$decode($status,'{"rows":[]}', 'searchconsole.googleapis.com',$ok);throw new LogicException('Unavailable response accepted');}
    catch(RuntimeException $e){if($e->getMessage()!=='GOOGLE_API_UNAVAILABLE')throw $e;}
}
echo "PASS Google wire reports, malformed objects, HTTP failures and incomplete transfer\n";

use AIVisiory\Google\GoogleReadFailure as Failure;
foreach ([
    [429,'{}','GOOGLE_QUOTA',429],
    [403,'{"error":{"errors":[{"reason":"userRateLimitExceeded"}]}}','GOOGLE_QUOTA',429],
    [403,'{"error":{"status":"RESOURCE_EXHAUSTED"}}','GOOGLE_QUOTA',429],
    [403,'{"error":{"message":"private"}}','GOOGLE_RESOURCE_DENIED',409],
    [401,'{}','GOOGLE_RECONNECT_REQUIRED',409],
] as [$status,$raw,$reason,$clientStatus]) {
    try { $decode($status,$raw); throw new LogicException('accepted failed response'); }
    catch (RuntimeException $e) {
        if ($e->getMessage()!==$reason || Failure::status($reason)!==$clientStatus) throw $e;
        foreach (['en','ru','uk'] as $locale) {
            $message=Failure::guidance($reason,$locale,'');
            if ($message==='' || str_contains($message,'private')) throw new LogicException('unsafe guidance');
        }
    }
}
$denial=['ok'=>true,'http_status'=>400,'body'=>'{"error":"invalid_grant","error_description":"private"}'];
Failure::check($denial,false);
try { Failure::check($denial,true); throw new LogicException('missing reconnect'); }
catch (RuntimeException $e) { if ($e->getMessage()!=='GOOGLE_RECONNECT_REQUIRED') throw $e; }
if (Failure::status('FORBIDDEN')!==403 || Failure::status('GOOGLE_API_UNAVAILABLE')!==503) throw new LogicException('failure mapping');
echo "PASS quota, revoked consent, permissions, provider errors and localized guidance\n";

require_once __DIR__.'/../src/Google/GoogleAnalyticsService.php';
use AIVisiory\Google\GoogleAnalyticsService as Service;
$sites=new ReflectionMethod(Service::class,'sites');
$site=['siteUrl'=>'sc-domain:example.org','permissionLevel'=>'siteRestrictedUser'];
$list=$sites->invoke(null,['siteEntry'=>[$site,$site,['siteUrl'=>'https://other.test/','permissionLevel'=>'siteUnverifiedUser']]]);
if (array_column($list,'id')!==['sc-domain:example.org']) throw new LogicException('site permissions or duplicates');
$properties=new ReflectionMethod(Service::class,'properties');
$urls=[];
$list=$properties->invoke(null,static function(string $url) use (&$urls):array {
    $urls[]=$url;
    $first=['property'=>'properties/41'];
    return count($urls)===1
        ? ['accountSummaries'=>[['propertySummaries'=>[$first]]],'nextPageToken'=>'a+b=']
        : ['accountSummaries'=>[['propertySummaries'=>[$first,['property'=>'properties/42'],['property'=>'accounts/43']]]]];
});
if (count($urls)!==2 || !str_ends_with($urls[1],'&pageToken=a%2Bb%3D') || array_column($list,'id')!==['properties/41','properties/42']) throw new LogicException('GA4 pagination');
try { $properties->invoke(null,static fn()=>['nextPageToken'=>'loop']); throw new LogicException('cycle accepted'); }
catch (RuntimeException $e) { if ($e->getMessage()!=='GA4_RESOURCE_LIST_INCOMPLETE') throw $e; }
try { $sites->invoke(null,['siteEntry'=>'broken']); throw new LogicException('malformed sites accepted'); }
catch (UnexpectedValueException $e) { if ($e->getMessage()!=='GOOGLE_RESPONSE_INVALID') throw $e; }
echo "PASS discovery permissions, deduplication, pagination and response validation\n";

$pagesRequest=new ReflectionMethod(M::class,'pagesRequest');
$pageRows=new ReflectionMethod(M::class,'pageRows');
foreach(['GSC'=>'sc-domain:example.org','GA4'=>'properties/123'] as $type=>$resource){
    [$endpoint,$query]=$pagesRequest->invoke(null,$type,$resource,'example.org','2026-11-01','2026-11-28');
    if($type==='GSC'){
        if($query['dimensions']!==['page'] || $query['dimensionFilterGroups'][0]['filters'][0]['expression']!=='^https?://example\.org/')throw new LogicException('GSC page scope');
        $response=['rows'=>[['keys'=>['https://example.org/page'],'clicks'=>3,'impressions'=>20,'ctr'=>0.15,'position'=>4]]];
        $expected=['https://example.org/page',3,20];
        $wrong=$response;
        $wrong['rows'][0]['keys'][0]='https://example.org.other.test/page';
    }else{
        if($query['dimensionFilter']['filter']['stringFilter']!==['matchType'=>'EXACT','value'=>'example.org'])throw new LogicException('GA host');
        $response=['dimensionHeaders'=>$query['dimensions'],'metricHeaders'=>$query['metrics'],'rowCount'=>1,'rows'=>[
            ['dimensionValues'=>[['value'=>'example.org'],['value'=>'/page']],'metricValues'=>[['value'=>'21'],['value'=>'10']]]]];
        $expected=['example.org/page',21,10];
        $wrong=$response;
        $wrong['rows'][0]['dimensionValues'][0]['value']='other.test';
    }
    if($pageRows->invoke(null,$type,'example.org',$response)!==[$expected])throw new LogicException('Wrong page report');
    try{$pageRows->invoke(null,$type,'example.org',$wrong);throw new LogicException('Foreign host accepted');}
    catch(UnexpectedValueException $e){if($e->getMessage()!=='INVALID_'.$type.'_DIMENSIONS')throw $e;}
}
try{$pagesRequest->invoke(null,'GSC','sc-domain:example.org','notexample.org','2026-11-01','2026-11-28');throw new LogicException('Wrong property accepted');}
catch(RuntimeException $e){if($e->getMessage()!=='RESOURCE_NOT_ACCESSIBLE')throw $e;}
echo "PASS project page reports and cross-domain exclusions\n";
[, $queries]=$pagesRequest->invoke(null,'GSC','sc-domain:example.org','example.org','2026-11-01','2026-11-07',true);
if($queries['dimensions']!==['query']||empty($queries['dimensionFilterGroups']))throw new LogicException('Missing hostname scope');
$results=$pageRows->invoke(null,'GSC','example.org',['rows'=>[['keys'=>['term'],'clicks'=>1,'impressions'=>4,'ctr'=>0.25,'position'=>3]]],true);
if($results!=[['term',1,4,25,3]])throw new LogicException('Query metrics');
[, $sessions]=$pagesRequest->invoke(null,'GA4','properties/123','example.org','2026-11-01','2026-11-07',true);
if(array_column($sessions['metrics'],'name')!==['sessions','activeUsers'])throw new LogicException('Wrong GA4 metrics');
$response['metricHeaders']=$sessions['metrics'];
if($pageRows->invoke(null,'GA4','example.org',$response,true)!==[$expected])throw new LogicException('GA4 sessions');
echo "PASS seven-day queries and GA4 sessions\n";
