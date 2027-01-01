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

// The input projection, factor checks and cluster membership can contain the same rows.
// Only the UI copy backed by a SQL table may omit the duplicate projections.
$terms=$links=[];
$target='https://website.example/path';
for($i=0;$i<25;$i++){
    $terms[]=['keyword'=>"семантика спільна hidden$i",'intent'=>'local','volume'=>$i?:null,
        'difficulty'=>$i===1?null:0,'target_url'=>"https://website.example/hidden$i"];
    $links[]=['source_url'=>"https://hidden$i.example/",'target_url'=>$target,
        'anchor'=>match($i){1=>null,2=>'',3,4=>'Shared label',default=>"Hidden$i"},
        'nofollow'=>[null,true,false][$i%3]];
}
$codes=['keywords'=>['J15'=>'keyword_volumes','J18'=>'keyword_difficulties'],
    'links'=>['F02'=>'referring_hosts','F05'=>'anchor_counts']];
foreach(['keyword_research'=>'keywords','keyword_recommendations'=>'keywords','backlinks'=>'links'] as $service=>$key){
    foreach([1,20,21,25] as $n){
        $input=$key==='links'?
            ['observed_at'=>'2025-02-01T00:00:00Z','target_url'=>$target,'rows'=>array_slice($links,0,$n)]:
            ['start'=>'2025-02-01','end'=>'2025-02-28','rows'=>array_slice($terms,0,$n)];
        if($n===25)$input['_input_origin']='USER_IMPORTED';
        $r=Executor::run($service,$input,4,'en');
        $saved=['id'=>12,'service_id'=>$service,'result'=>$r,'journey'=>ServiceJourney::guide($r,'uk')];
        $raw=serialize($saved);
        $small=CompactServiceResponse::prepare($saved,'compact');
        if(($n<=20)!==($small===$saved)||CompactServiceResponse::prepare($saved,null)!==$saved)
            throw new RuntimeException($service.' compact threshold');
        $html=View::render($saved,'uk','<div data-grid-placeholder></div>');
        if(!str_contains($html,'data-grid-placeholder')||!str_contains($html,'data-full-report')||
            str_contains(strtolower($html),'hidden0'))throw new RuntimeException($service.' duplicate grid evidence');
        if(!str_contains(strtolower(View::render($saved,'en')),'hidden0')||
           !str_contains(strtolower(View::render($saved,'en','')),'hidden0')||serialize($saved)!==$raw)
            throw new RuntimeException($service.' lost original rows or changed source');
        if($n<=20)continue;
        if(($small['detail_grid']??null)!==['key'=>$key,'count'=>$n]||isset($small['result']['detail'][$key])||
            str_contains(strtolower(json_encode($small,JSON_THROW_ON_ERROR)),'hidden0')||
            $small['result']['metrics']!==$r['metrics']||$small['journey']!==$saved['journey'])
            throw new RuntimeException($service.' compact metadata');
        $expected=$saved;
        unset($expected['result']['detail'][$key],$expected['result']['detail']['clusters']);
        $expected['detail_grid']=['key'=>$key,'count'=>$n];
        foreach($codes[$key] as $code=>$field){
            $i=array_search($code,array_column($r['checks'],'code'),true);
            if($i===false)throw new RuntimeException($service.' missing check '.$code);
            unset($expected['result']['checks'][$i]['evidence'][$field],
                $expected['result']['detail']['dataset_factor_observations'][$code]['evidence'][$field]);
        }
        if($expected!==$small)throw new RuntimeException($service.' missing independent findings');
    }
    $custom=$saved;
    $custom['result']['checks'][$i]['evidence'][$field]=['other snapshot'=>47];
    $custom['result']['detail']['dataset_factor_observations'][$code]['evidence'][$field]=['original'=>0];
    if($key==='keywords')$custom['result']['detail']['clusters'][0]['tokens'][]='review annotation';
    $custom['result']['recommendations'][]=['suggested_code_or_content'=>'retain this note'];
    $kept=CompactServiceResponse::prepare($custom,'compact')['result'];
    if($kept['checks'][$i]!==$custom['result']['checks'][$i]||
        $kept['detail']['dataset_factor_observations'][$code]!==$custom['result']['detail']['dataset_factor_observations'][$code]||
        ($kept['detail']['clusters']??null)!==($custom['result']['detail']['clusters']??null)||
        $kept['recommendations']!==$custom['result']['recommendations'])
        throw new RuntimeException($service.' independent data removed');
    foreach(['provider_execution','groq_import_receipt'] as $field){
        $provider=$saved;
        $provider['result']['detail'][$field]=[];
        if(CompactServiceResponse::prepare($provider,'compact')!==$provider)throw new RuntimeException('Provider branch');
    }
}
require_once __DIR__.'/../src/Google/LinkSummary.php';
$summary=AIVisiory\Google\LinkSummary::input(['hosts'=>['sample.example'=>1],
    'pages'=>['https://sample.example/path'=>null],'overlap'=>0,'dated'=>0,'rows'=>1]);
foreach(['backlinks'=>$summary,'keyword_recommendations'=>['topic'=>'Original topic','url'=>$target]] as $service=>$data){
    $saved=['id'=>12,'service_id'=>$service,'result'=>Executor::run($service,$data,4,'en')];
    if(CompactServiceResponse::prepare($saved,'compact')!==$saved||
        View::render($saved,'en','<div data-grid-placeholder></div>')!==View::render($saved,'en'))
        throw new RuntimeException($service.' alternative source must retain the full report');
}
echo "PASS 3 additional keyword and backlink tables, exact projections, no-grid fallback, GSC and topic isolation\n";

// Competitor phrases occur five times. The ranked table and input terms have different orders.
$own='https://site.example/selected';
$phrases=['01','1','запчастини Київ'];
for($i=4;$i<=25;$i++)$phrases[]='hidden-term-'.$i;
foreach(['content_gaps','competitor_analysis'] as $service){
    foreach([1,20,21,25] as $count){
        $input=['start'=>'2026-02-01','end'=>'2026-02-28','pages'=>[
            ['url'=>'https://zeta.example/','keywords'=>array_slice($phrases,0,$count)],
            ['url'=>$own,'keywords'=>['shared','private-own-term']],
            ['url'=>'https://alpha.example/','keywords'=>['shared',$phrases[$count-1]]],
            ['url'=>'https://beta.example/','keywords'=>['shared']],
        ]];
        if($service==='competitor_analysis')$input['_input_origin']='USER_IMPORTED';
        $result=Executor::run($service,$input,4,'en',['url'=>$own]);
        // JSON round trips may reorder the pages object and normalize numeric coverage.
        $result=json_decode(json_encode($result,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
        ksort($result['detail']['pages'],SORT_STRING);
        $saved=['id'=>16,'service_id'=>$service,'page_url'=>$own,'url_id'=>7,'result'=>$result,
            'journey'=>ServiceJourney::guide($result,'uk'),'presentation'=>AIVisiory\ServiceWorkbench\ReportLocale::patch($result,'uk')];
        $snapshot=serialize($saved);
        $compact=CompactServiceResponse::prepare($saved,'compact');
        if(($count<=20)!==($saved===$compact)||CompactServiceResponse::prepare($saved,null)!==$saved)
            throw new RuntimeException($service.' invalid compact threshold');
        $full=View::render($saved,'uk');
        $inline=View::render($saved,'uk','<div data-gap-grid></div>');
        if(!str_contains($full,'private-own-term')||str_contains($full,'data-full-report')||
            !str_contains($inline,'data-gap-grid')||!str_contains($inline,'data-full-report')||
            str_contains($inline,'private-own-term')||str_contains($inline,'hidden-term-')||
            str_contains($inline,'zeta.example')||!str_contains($inline,'missing_terms_count')||
            !str_contains($inline,'class="recommendation"')||serialize($saved)!==$snapshot)
            throw new RuntimeException($service.' lost full report or repeated phrases');
        if($count<=20)continue;
        $expected=$saved;
        foreach(['gaps','gap_evidence','pages'] as $field)unset($expected['result']['detail'][$field]);
        $signal=array_search('CONTENT_GAP',array_column($result['checks'],'code'),true);
        if($signal===false||count($result['recommendations'])!==1)throw new RuntimeException('Expected one comparison task');
        $summary=['method'=>$result['detail']['method'],'missing_terms_count'=>$count];
        $expected['result']['checks'][$signal]['evidence']=$summary;
        $expected['result']['recommendations'][0]['evidence']['observations']=$summary;
        $expected['detail_grid']=['key'=>'gap_evidence','count'=>$count];
        if($compact!==$expected||str_contains(json_encode($compact),'hidden-term-'))
            throw new RuntimeException($service.' changed totals, action, journey, or evidence');
    }
    $custom=$saved;
    $custom['result']['checks'][$signal]['evidence']['missing_terms']=['independent comparison'];
    $custom['result']['recommendations'][0]['evidence']['observations']['annotation']='different rule';
    $kept=CompactServiceResponse::prepare($custom,'compact');
    if(!isset($kept['detail_grid'])||$kept['result']['checks']!==$custom['result']['checks']||
       $kept['result']['recommendations']!==$custom['result']['recommendations'])
        throw new RuntimeException($service.' removed independent comparison evidence');
    foreach(['missing','outside','duplicate','coverage','annotated','count','empty'] as $case){
        $different=$saved;
        $detail=&$different['result']['detail'];
        switch($case){
            case 'missing':$detail['gaps'][0]='not in table';break;
            case 'outside':$detail['gap_evidence'][0]['evidence_urls'][0]=$own;break;
            case 'duplicate':$detail['gap_evidence'][0]['evidence_urls'][1]=$detail['gap_evidence'][0]['evidence_urls'][0];break;
            case 'coverage':$detail['gap_evidence'][0]['competitor_coverage_percent']=99.99;break;
            case 'annotated':$detail['gap_evidence'][0]['annotation']='preserve distinct facts';break;
            case 'count':$detail['metrics']['missing_terms']++;break;
            case 'empty':$detail['pages'][$own]=[];break;
        }
        unset($detail);
        if(CompactServiceResponse::prepare($different,'compact')!==$different||
            View::render($different,'ru','<div data-gap-grid></div>')!==View::render($different,'ru'))
            throw new RuntimeException($service.' lost nonstandard input '.$case);
    }
}
echo "PASS 2 gap tables, ranked and numeric terms, reordered pages, preserved task and evidence, mismatched reports unchanged\n";

// The two cannibalization tables count URLs, separately from queries and context-level advice.
$observation=static fn(string $query,int $day,string $slug)=>[
    'query'=>'private-query-'.$query,'date'=>sprintf('2026-01-%02d',$day),'device'=>'desktop','country'=>'ua',
    'url'=>'https://test.example/private-path-'.$slug,'impressions'=>30,'clicks'=>1,'position'=>5.5];
$split=[$observation('split',1,'one'),$observation('split',2,'two')];
$pair=[$observation('same',1,'one'),$observation('same',1,'two')];
$many=[...$pair,$observation('same',2,'one'),$observation('same',2,'three'),...$split];
for($i=1;$i<=12;$i++){
    $many[]=$observation('term'.$i,1,'a'.$i);
    $many[]=$observation('term'.$i,1,'b'.$i);
}
foreach([[$split,2,0,0],[$pair,2,2,1],[$many,29,28,14]] as [$rows,$urlCount,$contextRows,$tasks]){
    $data=['start'=>'2026-01-01','end'=>'2026-01-31','rows'=>$rows];
    if($tasks>1)$data['_input_origin']='USER_IMPORTED';
    $r=Executor::run('cannibalization',$data,7,'en');
    $r=json_decode(json_encode($r,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    $saved=['id'=>18,'service_id'=>'cannibalization','result'=>$r,'journey'=>ServiceJourney::guide($r,'ru'),
        'presentation'=>AIVisiory\ServiceWorkbench\ReportLocale::patch($r,'ru')];
    $snapshot=serialize($saved);
    $compact=CompactServiceResponse::prepare($saved,'compact');
    $copy=$compact['result'];
    if(($compact['detail_grid']??null)!==['key'=>'query_page_summaries','count'=>$urlCount,
        'overlap_count'=>$contextRows,'checks_count'=>count($r['checks']),'recommendations_count'=>$tasks]||
        $copy['metrics']!==$r['metrics']||$compact['journey']!==$saved['journey']||
        count($copy['recommendations'])!==min(1,$tasks)||count($copy['checks'])!==count($r['checks'])-$tasks+min(1,$tasks)||
        isset($copy['detail']['query_page_summaries'])||isset($copy['detail']['overlaps']))
        throw new RuntimeException('Overlap table totals or summary');
    if($tasks&&(($copy['recommendations'][0]['evidence']['observations']['overlap_contexts']??null)!==$tasks||
        $copy['recommendations'][0]['recommended_fix']!==$r['recommendations'][0]['recommended_fix']||
        count($compact['presentation']['recommendations'])!==1))
        throw new RuntimeException('Grouped advice or translated fields missing');
    $json=json_encode($compact,JSON_THROW_ON_ERROR);
    if(str_contains($json,'private-path-')||str_contains($json,'private-query-')||str_contains($json,'same_context_overlaps'))
        throw new RuntimeException('Overlap duplicate projection in compact POST');
    foreach(['ru','uk','en'] as $lang){
        $html=View::render($saved,$lang,'<div data-both-grids></div>');
        if(!str_contains($html,'data-both-grids')||!str_contains($html,'data-full-report')||
            str_contains($html,'private-path-')||str_contains($html,'private-query-')||
            substr_count($html,'class="recommendation"')!==min(1,$tasks)||
            str_contains($html,'href="#overlap_rows"')!==($tasks>0))
            throw new RuntimeException('Overlap grid fallback or displayed recommendation '.$lang);
    }
    if(!str_contains(View::render($saved,'ru'),'private-path-')||CompactServiceResponse::prepare($saved,null)!==$saved||
       serialize($saved)!==$snapshot)throw new RuntimeException('Original overlap report changed');
}
foreach(['advice','signal','observation','translation','id'] as $case){
    $different=$saved;
    $i=array_search('QUERY_OVERLAP',array_column($r['checks'],'code'),true);
    switch($case){
        case 'advice':$different['result']['recommendations'][1]['problem']='Distinct advice';break;
        case 'signal':$different['result']['checks'][$i]['evidence']['note']='Keep';break;
        case 'observation':$different['result']['recommendations'][0]['evidence']['observations']['date']='2026-01-30';break;
        case 'translation':$different['presentation']['recommendations'][1]['problem']='Distinct translation';break;
        case 'id':$different['result']['recommendations'][1]['recommendation_id']=$r['recommendations'][0]['recommendation_id'];break;
    }
    $kept=CompactServiceResponse::prepare($different,'compact');
    if($kept['result']['recommendations']!==$different['result']['recommendations']||
        $kept['result']['checks'][$i]!==$different['result']['checks'][$i]||
        $kept['presentation']!==$different['presentation'])throw new RuntimeException('Lost independent overlap advice '.$case);
}
$different=$saved;
$different['result']['checks'][0]['evidence']['same_context_overlaps'][0]['note']='separate evidence';
$different['result']['detail']['dataset_factor_observations']['K06']['evidence']['groups']['extra.url']=[];
$different['result']['metric_provenance']['overlap_contexts']['sample_scope']['url'][]='https://different.example/';
$kept=CompactServiceResponse::prepare($different,'compact')['result'];
if($kept['checks'][0]!==$different['result']['checks'][0]||
    $kept['metric_provenance']!==$different['result']['metric_provenance']||
    $kept['detail']['dataset_factor_observations']['K06']!==$different['result']['detail']['dataset_factor_observations']['K06'])
    throw new RuntimeException('Changed independent comparison projections');
echo "PASS overlap tables, separate page and context counts, original API, advice, localizations and mismatch protection\n";
