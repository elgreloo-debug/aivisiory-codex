<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/DataForSeoAdapter.php';
use AIVisiory\Platform\DataForSeoAdapter as Adapter;

$scope=['keyword'=>'чай','location_name'=>'Kyiv','language_name'=>'Ukrainian','device'=>'mobile'];
$row=['type'=>'organic','rank_absolute'=>2,'url'=>'https://a.test/p'];
$fixture=['_fixture'=>['status'=>'DEMO','provider'=>'dataforseo','live'=>false,'cost_is_synthetic'=>true],
    'status_code'=>20000,'cost'=>0,'tasks'=>[['data'=>$scope,'cost'=>0,'status_code'=>20000,
        'result'=>[['items'=>[['type'=>'paid'],$row]]]]]];
$r=Adapter::scopedSerpFixture($scope,$fixture);
if(!$r['ok']||count($r['items'])!==1||$r['items'][0]['position']!==2||$r['billing_eligible']||$r['customer_charge_usd']!==null)
    throw new RuntimeException('Invalid organic fixture');
foreach([
    ['FIXTURE_COST_MUST_BE_SYNTHETIC_ZERO',['cost'=>5]],
    ['FIXTURE_COST_MUST_BE_SYNTHETIC_ZERO',['tasks'=>[['cost'=>0.1]]]],
    ['INVALID_DATAFORSEO_COST',['cost'=>null]],
    ['INVALID_DATAFORSEO_COST',['tasks'=>[['cost'=>'0']]]],
    ['DATAFORSEO_FIXTURE_SUBJECT_MISMATCH',['tasks'=>[['data'=>['device'=>'desktop']]]]],
    ['DATAFORSEO_FIXTURE_SUBJECT_MISMATCH',['tasks'=>[['data'=>['language_name'=>'English']]]]],
    ['DATAFORSEO_FIXTURE_SUBJECT_MISMATCH',['tasks'=>[['data'=>['location_name'=>'London']]]]],
    ['DATAFORSEO_FIXTURE_REQUIRED',['_fixture'=>['live'=>true]]],
    ['INVALID_SERP_PAGE',['tasks'=>[['result'=>[['items'=>null]]]]]],
    ['INVALID_SERP_ITEM',['tasks'=>[['result'=>[['items'=>[null]]]]]]],
    ['INVALID_ORGANIC_RESULT',['tasks'=>[['result'=>[['items'=>[1=>['rank_absolute'=>0]]]]]]]],
    ['INVALID_ORGANIC_URL',['tasks'=>[['result'=>[['items'=>[1=>['url'=>'file:///tmp/sample']]]]]]]],
    ['SERP_SCOPE_REQUIRED',[],['device'=>null]],
    ['SERP_SCOPE_REQUIRED',[],['language_name'=>null]],
] as $test){
    [$code,$override]=$test;
    try{
        Adapter::scopedSerpFixture(($test[2]??[])+$scope,array_replace_recursive($fixture,$override));
        throw new RuntimeException("Accepted $code");
    }catch(DomainException|UnexpectedValueException|InvalidArgumentException $e){
        if($e->getMessage()!==$code)throw $e;
    }
}
$fixture['tasks'][0]['result']=[];
if(!Adapter::scopedSerpFixture($scope,$fixture)['empty'])throw new RuntimeException('Empty response');
$fixture['tasks'][0]['status_code']=20100;
$r=Adapter::scopedSerpFixture($scope,$fixture);
if($r['ok']||$r['error']['code']!==20100||$r['billing_eligible'])throw new RuntimeException('Accepted as completed');
echo "PASS scoped SERP, 14 invalid fixtures, empty and pending\n";
