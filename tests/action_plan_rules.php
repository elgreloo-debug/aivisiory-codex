<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportLocale.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportBudget.php';
use AIVisiory\Audit\RuleBook;
use AIVisiory\ServiceWorkbench\{Executor,ReportBudget,ReportLocale,ActionPlanRows};
$url='https://large.example/';
$source=Executor::run('page_seo',['url'=>$url,'html'=>'<html><head><title>Test</title></head><body>Test</body></html>'],1,'en',['url'=>$url]);
$expected=[];
foreach($source['checks'] as $check){
    if(!str_starts_with($check['code'],'SCHEMA_')&&in_array($check['code'],RuleBook::codes(),true))
        $expected[$check['code']]=$check['factors'];
}
if(count($expected)!==24)throw new RuntimeException('HTML contract changed');
$findings=[];
foreach($expected as $code=>$factors)$findings[]=['code'=>$code,'severity'=>'medium'];
$findings[]=['code'=>'CUSTOM_OBSERVATION','severity'=>'high'];
$saved=Executor::run('action_plan',['findings'=>$findings],1,'en');
if(!ActionPlanRows::eligible($saved))throw new RuntimeException('New native plan not recognized');
foreach(['ru','uk','en'] as $lang){
    $seen=[];
    foreach($saved['recommendations'] as $rec){
        $obs=$rec['evidence']['observations'];
        $code=$obs['finding_code'];
        if($code==='CUSTOM_OBSERVATION'){
            if($rec['evidence']['rule']!=='SERVICE_OPPORTUNITY'||$rec['factor']!==['P11'])throw new RuntimeException('Unknown code');
            continue;
        }
        $rule=RuleBook::rule($code,$lang);
        $check=$saved['checks'][array_search($obs['source_index'],array_column($saved['detail']['actions'],'source_index'),true)];
        $item=ReportLocale::recommendation($rec,$lang,$check);
        if($item['factor']!==$expected[$code]||$item['evidence']['rule']!==$code||$item['problem']!==$rule['title']
            ||$item['implementation_steps']!==$rule['steps']||$item['verification_method']!==$rule['verification']
            ||$item['suggested_code_or_content']!==null||$item['data_source']!=='USER_SUPPLIED_DATA'
            ||$item['priority']!=='P2'||$item['url']!==null)throw new RuntimeException($lang.' '.$code);
        $seen[$code]=true;
    }
    if(count($seen)!==24)throw new RuntimeException('Lost rule');
    $many=Executor::run('action_plan',['findings'=>array_fill(0,500,['code'=>'FORM_LABELS','severity'=>'medium'])],1,$lang);
    ReportBudget::assertFits('action_plan',$many,json_encode($many,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    echo "PASS action rules $lang 24 HTML codes, steps, factors, no fake target, custom code, 500 forms\n";
}
