<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/CompactServiceResponse.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
use AIVisiory\ServiceWorkbench\{CompactServiceResponse,Executor,ServiceJourney,View};

$keys=['gsc'=>'rows','gsc_queries'=>'rows','ga4'=>'rows','decline_detection'=>'alerts',
       'revenue_attribution'=>'allocations','rank_tracking'=>'observations',
       'ctr_opportunities'=>'opportunities','ranking_opportunities'=>'opportunities'];
foreach($keys as $service=>$key){
    foreach([0,1,20,21,365] as $count){
        $rows=array_fill(0,$count,['url'=>'https://example.test/table-only','amount'=>0]);
        $saved=['id'=>17,'service_id'=>$service,'page_url'=>null,'url_id'=>null,
            'result'=>['service'=>$service,'project_id'=>3,'detail'=>[$key=>$rows,'period'=>['start'=>'2026-01-01']],
                       'metrics'=>['events'=>$count],'recommendations'=>[]],
            'journey'=>['previous'=>4],'presentation'=>['decline_context_lines'=>['example']]];
        $before=serialize($saved);
        foreach([null,'','full','COMPACT','compact'] as $header){
            $view=CompactServiceResponse::prepare($saved,$header);
            if(serialize($saved)!==$before)throw new RuntimeException('Changed source report');
            if($count<=20||$header!=='compact'){
                if($view!==$saved)throw new RuntimeException('Changed normal or small response');
                continue;
            }
            if(($view['detail_grid']??null)!==['key'=>$key,'count'=>$count]
                ||array_key_exists($key,$view['result']['detail'])
                ||str_contains(json_encode($view,JSON_THROW_ON_ERROR),'table-only'))
                throw new RuntimeException('Unexpected payload for '.$service);
            $expected=$saved;
            unset($expected['result']['detail'][$key]);
            $expected['detail_grid']=['key'=>$key,'count'=>$count];
            if($view!==$expected)throw new RuntimeException('Missing metadata or unrelated report data');
        }
    }
}
foreach(['ai_mentions'=>'observations','monitoring'=>'alerts','keyword_research'=>'rows'] as $service=>$key){
    $saved=['service_id'=>$service,'result'=>['service'=>$service,'detail'=>[$key=>$rows]]];
    if(CompactServiceResponse::prepare($saved,'compact')!==$saved)throw new RuntimeException('Unrelated service');
}
foreach([null,'',[],['rows'=>$rows],array_combine(range(2,366),$rows)] as $value){
    $saved=['service_id'=>'ga4','result'=>['service'=>'ga4','detail'=>['rows'=>$value]]];
    if(CompactServiceResponse::prepare($saved,'compact')!==$saved)throw new RuntimeException('Not a table');
}
// The executor sorts recommendations independently of their input observations.
// A compact response may rely on the table only for verified, one-to-one rows.
$queries=[];
for($i=0;$i<23;$i++)$queries[]=['query'=>'term '.$i,'clicks'=>1,'impressions'=>1000,'position'=>8.5];
foreach(['ctr_opportunities'=>'P01','ranking_opportunities'=>'P02'] as $service=>$code){
    $result=Executor::run($service,['gsc_metrics'=>$queries],1,'ru');
    $saved=['id'=>17,'service_id'=>$service,'result'=>$result];
    $original=serialize($saved);
    $view=CompactServiceResponse::prepare($saved,'compact');
    $grid=$view['detail_grid']??[];
    if(($grid['key']??null)!=='opportunities'||($grid['count']??null)!==23||
       ($grid['recommendations_count']??null)!==23||($grid['checks_count']??null)!==24||
       !empty($view['result']['recommendations'])||isset($view['result']['detail']['opportunities'])||
       array_column($view['result']['checks'],'code')!==[$code])
        throw new RuntimeException($code.' lost report totals or retained duplicate advice');
    foreach([$view['result']['checks'][0],$view['result']['detail']['dataset_factor_observations'][$code]] as $item){
        if(($item['evidence']['candidate_count']??null)!==23||isset($item['evidence']['candidates']))
            throw new RuntimeException($code.' candidate summary');
    }
    if(serialize($saved)!==$original||CompactServiceResponse::prepare($saved,null)!==$saved)
        throw new RuntimeException($code.' changed complete response');
    $small=$saved;
    $small['result']=Executor::run($service,['gsc_metrics'=>array_slice($queries,0,20)],1,'uk');
    $smallView=CompactServiceResponse::prepare($small,'compact');
    if(($smallView['detail_grid']['recommendations_count']??null)!==20||!empty($smallView['result']['recommendations'])
       ||count($small['result']['recommendations'])!==20)throw new RuntimeException($code.' small report duplicated or lost advice');
    $example=$saved['result']['recommendations'][0];
    $example['suggested_code_or_content']='<em>example</em>';
    $html=View::recommendationBody($example,'ru');
    if(substr_count($html,'<li>')!==3||!str_contains($html,'</ol><pre>&lt;em&gt;example&lt;/em&gt;</pre>'))
        throw new RuntimeException($code.' steps or suggested code missing');
    $limited=$saved;
    $limited['result']=Executor::run($service,['gsc_metrics'=>$queries,'_source_context'=>['sampled'=>true]],1,'ru');
    $trimmed=CompactServiceResponse::prepare($limited,'compact');
    if(($trimmed['suppressed_count']??null)!==23||isset($trimmed['detail_grid'])||
       str_contains(json_encode($trimmed),'term 0')||count($limited['result']['detail']['suppressed_candidates'])!==23)
        throw new RuntimeException($code.' incomplete sample leaked or modified');
    $tiny=Executor::run($service,['gsc_metrics'=>[array_replace($queries[0],['impressions'=>100000])]],1,'ru');
    foreach(['ru','uk','en'] as $lang){
        $first=ServiceJourney::guide($result,$lang)['problem'];
        $title=ServiceJourney::guide($tiny,$lang)['problem'];
        if(!str_contains($first,'term 0 · CTR')||!str_contains($title,$lang==='en'?'<0.01% · #8.5':'<0,01% · #8,5'))
            throw new RuntimeException($code.' ties or localized numbers '.$lang);
    }
    $different=$saved;
    $different['result']['checks'][0]['evidence']['candidates'][0]['query']='independent evidence';
    $different['result']['detail']['dataset_factor_observations'][$code]['evidence']['candidates'][0]['query']='independent evidence';
    $kept=CompactServiceResponse::prepare($different,'compact');
    foreach([$kept['result']['checks'][0],$kept['result']['detail']['dataset_factor_observations'][$code]] as $item){
        if(($item['evidence']['candidates'][0]['query']??null)!=='independent evidence')
            throw new RuntimeException($code.' removed independent candidate evidence');
    }
    $partial=$saved;
    $partial['result']['detail']['data_quality']['recommendations_suppressed']=true;
    $suppressed=CompactServiceResponse::prepare($partial,'compact');
    if(isset($suppressed['detail_grid']['recommendations_count'])||isset($suppressed['detail_grid']['checks_count']))
        throw new RuntimeException($code.' suppressed advice was assigned to a table');
    $saved['result']['recommendations'][0]['evidence']['observations']['source_index']=99;
    $unmatched=CompactServiceResponse::prepare($saved,'compact');
    if(isset($unmatched['detail_grid']['recommendations_count'])||isset($unmatched['detail_grid']['checks_count'])||
       $unmatched['result']['recommendations']!==$saved['result']['recommendations']||
       $unmatched['result']['checks']!==$saved['result']['checks'])
        throw new RuntimeException($code.' unmatched observations must keep evidence and advice');
}
$responses=[];
for($i=1;$i<=100;$i++){
    $responses[]=['provider'=>'test data','model'=>'sample '.$i, 'observed_at'=>'2026-12-22T08:15:00Z',
        'answer'=>'Private response '.($i%2?'ACME':'Example'),'prompt'=>'Private prompt '.$i,
        'citations'=>['https://example.test/citation-'.$i]];
}
foreach([1,20,21,100] as $count){
    $r=Executor::run('ai_mentions',['entity'=>'ACME','responses'=>array_slice($responses,0,$count)],1,'ru');
    $saved=['service_id'=>'ai_mentions','result'=>$r,'id'=>27];
    $small=CompactServiceResponse::prepare($saved,'compact');
    if(($count<=20)!==($small===$saved)||CompactServiceResponse::prepare($saved,null)!==$saved)
        throw new RuntimeException('AI full or compact threshold');
    if($count>20&&(($small['detail_grid']??null)!==['key'=>'observations','count'=>$count]||
        str_contains(json_encode($small),'/citation-')||count($r['detail']['observations'])!==$count))
        throw new RuntimeException('AI citations on wrong page or missing totals');
    $raw=json_encode($saved);
    if(str_contains($raw,'Private response')||str_contains($raw,'Private prompt'))
        throw new RuntimeException('AI source text leaked');
    $html=View::render($saved,'ru','<div data-test-table></div>');
    if(!str_contains($html,'data-test-table')||!str_contains($html,'data-full-report')||str_contains($html,'/citation-'))
        throw new RuntimeException('AI saved detail with grid');
    $legacy=View::render($saved,'ru');
    if(!str_contains($legacy,'/citation-1')||str_contains($legacy,'data-full-report'))throw new RuntimeException('AI preview');
}
echo "PASS 9 report tables, opt-in only, empty/1/20/21/365 rows, P01/P02 originals, counts and mismatched evidence\n";
