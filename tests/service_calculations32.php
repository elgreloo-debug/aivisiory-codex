<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/support/ServiceCases32.php';
use AIVisiory\ServiceWorkbench\Executor;
function expect32(bool $ok,string $name):void{
    if(!$ok)throw new RuntimeException($name);
    echo "PASS calculation $name\n";
}
function invalid32(callable $op,string $name):void{
    try{$op();}catch(InvalidArgumentException $e){echo "PASS counterexample $name\n";return;}
    throw new RuntimeException("Accepted $name");
}
$cases=cases32();
$url='https://example.org/page';
$ctx=['url'=>$url,'records'=>[['id'=>7,'service_id'=>'page_seo']]];
$ctx['report']=['id'=>1,'created_at'=>'2026-10-26 00:00:00','result'=>Executor::run('page_seo',$cases['page_seo/base'],7,'en',$ctx)];
$run=fn($id,$d)=>Executor::run($id,$d,7,'en',$ctx);
foreach(['gsc','gsc_queries'] as $id){
    $d=$cases["$id/base"];
    $r=$run($id,$d);
    $m=$r['metrics'];
    expect32($m['ctr']==0.02&&abs($m['position']-28/3)<1e-9&&$m['clicks']===3&&$m['impressions']===150,"$id weighted");
    $d['rows']=array_reverse($d['rows']);
    expect32($run($id,$d)['metrics']===$m,"$id permutation");
    foreach($d['rows'] as &$row){$row['impressions']=$row['clicks']=0;unset($row['position']);}unset($row);
    $m=$run($id,$d)['metrics'];
    expect32($m['ctr']===null&&$m['position']===null,"$id undefined denominators");
    $d['rows'][0]['position']=3;
    invalid32(fn()=>$run($id,$d),"$id position without impressions");
}
$m=$run('gsc',$cases['gsc/native_envelope'])['metrics'];
expect32($m['ctr']==0.02&&$m['position']==4,'GSC provider envelope');
$r=$run('ga4',$cases['ga4/native_envelope']);
expect32($r['detail']['currency']==='KWD'&&$r['metrics']['revenue_cents']===1234&&$r['metrics']['conversion_rate']===null,'KWD three decimals');
$d=$cases['ga4/base'];
$d['rows'][]=['channel'=>'email','sessions'=>25,'conversions'=>4,'converted_sessions'=>3,'revenue_cents'=>125]+$d['rows'][0];
$m=$run('ga4',$d)['metrics'];
expect32($m['conversion_rate']==0.04&&$m['sessions']===125&&$m['conversions']==7&&$m['revenue_cents']===12125,'GA4 weighted unique sessions');
unset($d['rows'][1]['converted_sessions']);
$m=$run('ga4',$d)['metrics'];
expect32($m['converted_sessions']===null&&$m['conversion_rate']===null,'GA4 partial coverage');
$d=$cases['rank_tracking/base'];
$d['rows'][]=['url'=>$url,'position'=>9];
expect32($run('rank_tracking',$d)['metrics']===['observations'=>2,'ranked_urls'=>1],'rank two positions one URL');
$d['rows'][]=$d['rows'][1];
invalid32(fn()=>$run('rank_tracking',$d),'repeated rank');
foreach(['keyword_recommendations','keyword_research'] as $id){
    $d=$cases["$id/base"];
    $d['rows']=[['keyword'=>'solar panel'],['keyword'=>'solar panel kit'],['keyword'=>'panel kit'],['keyword'=>'omega']];
    expect32($run($id,$d)['metrics']===['keywords'=>4,'clusters'=>2],"$id transitive and disjoint");
    $d['rows'][]=['keyword'=>' SOLAR PANEL '];
    invalid32(fn()=>$run($id,$d),"$id duplicate");
}
$r=$run('keyword_recommendations',$cases['keyword_recommendations/topic']);
expect32(!$r['metrics']&&count($r['detail']['checks'])===3&&$r['detail']['method']==='TOPIC_WORKFLOW_ONLY','topic is not demand');
foreach(['ctr_opportunities','ranking_opportunities'] as $id){
    $d=$cases["$id/base"];
    $examples=$id==='ctr_opportunities'
        ?[[2,100,10,1],[3,100,10,0],[0,99,9,0],[0,100,10.1,0],[1,1000,8,29]]
        :[[0,50,4,12.5],[0,50,20,2.5],[0,50,3.99,0],[0,50,20.01,0],[0,49,4,0],[1,1000,8,125]];
    foreach($examples as [$clicks,$impressions,$position,$score]){
        $d['gsc_metrics']=[compact('clicks','impressions','position')+['query'=>'parts']];
        $r=$run($id,$d);
        expect32(count($r['recommendations'])===(int)($score>0)&&($r['detail']['opportunities'][0]['priority_score']??0)==$score,"$id $clicks/$impressions @$position");
    }
    $o=$r['detail']['opportunities'][0];
    expect32($o['ctr_percent']==0.1&&$o['ctr_interval']['lower_percent']==0.018&&$o['ctr_interval']['upper_percent']==0.564,"$id Wilson interval");
    $d['gsc_metrics'][0]['url']='javascript:bad';
    invalid32(fn()=>$run($id,$d),"$id invalid segment URL");
}
$d=$cases['conversion_opportunities/base'];
foreach([[99,0,0],[100,0,1],[100,1,0],[101,1,1],[0,0,0],[100,115,0]] as [$sessions,$conversions,$flags]){
    $d['ga4']=compact('sessions','conversions');
    $r=$run('conversion_opportunities',$d);
    expect32(count($r['recommendations'])===$flags&&$r['metrics']['converted_session_rate_percent']===null
        &&($sessions>0||$r['metrics']['conversion_rate_percent']===null),"events $conversions / $sessions");
}
$d['ga4']['converted_sessions']=10;
$m=$run('conversion_opportunities',$d)['detail']['metrics'];
expect32($m['converted_session_rate_percent']==10&&$m['converted_session_rate_interval']['lower_percent']==5.52
    &&$m['converted_session_rate_interval']['upper_percent']==17.44,'Wilson only on binary sessions');
$d=$cases['growth_opportunities/base'];
$d['keywords']=['Parts',' parts ','Tyres'];
foreach([[0,50,null],[25,50,100],[50,50,0],[100,50,-50]] as [$start,$end,$pct]){
    $d['history'][0]['value']=$start;$d['history'][1]['value']=$end;
    $r=$run('growth_opportunities',$d);
    expect32($r['metrics']['keyword_count']===2&&$r['detail']['trend']['absolute_change']==$end-$start
        &&($pct===null?$r['detail']['trend']['percent_change']===null:$r['detail']['trend']['percent_change']==$pct),"growth $start $end");
}
$d=$cases['post_fix_impact/base'];
$d['baseline']['gsc']['clicks']=0;
$d['ga4']['sessions']=5;
$r=$run('post_fix_impact',$d);
expect32($r['metrics']['gsc']['clicks']['percent_change']===null&&$r['metrics']['ga4']['sessions']['percent_change']==-50
    &&$r['metrics']['ga4']['conversions']['absolute_change']==1&&$r['detail']['attribution']==='NOT_ESTABLISHED','impact no attribution');
$d=['findings'=>[]];
foreach(['low','critical','medium','high','critical'] as $severity)$d['findings'][]=['code'=>'TEST_RULE','severity'=>$severity];
$r=$run('action_plan',$d);
expect32(array_column($r['detail']['actions'],'source_index')===[1,4,3,2,0]&&array_column($r['detail']['actions'],'priority')===['P0','P0','P1','P2','P3'],'plan stable ordering');
$d=$cases['monitoring/base'];
foreach([['lt',19,1],['lt',20,0],['gt',21,1],['gt',20,0]] as [$op,$value,$alerts]){
    $d['rules'][0]['operator']=$op;$d['readings']['clicks']=$value;
    $r=$run('monitoring',$d);
    expect32($r['metrics']['alerts']===$alerts&&count($r['recommendations'])===$alerts,"monitor $op $value");
}
$d['readings']=[];
$r=$run('monitoring',$d);
expect32($r['status']==='NEEDS_DATA'&&$r['metrics']['alerts']===null&&!$r['recommendations'],'missing reading');
$d=$cases['monitoring/schedule'];
expect32($run('monitoring',$d)['detail']['schedule']['interval_seconds']===60,'schedule');
$d['schedule']['source_service']='monitoring';
invalid32(fn()=>$run('monitoring',$d),'recursive schedule');
$d=$cases['ai_mentions/base'];
$d['responses'][0]['citations']=[$url,$url];
$d['responses'][]=['answer'=>'Auto Examples','citations'=>[]]+$d['responses'][0];
$m=$run('ai_mentions',$d)['metrics'];
expect32($m['entity_match_rate_percent']==50&&$m['listed_citations']===1&&$m['responses_with_citations']===1,'AI boundaries and duplicate citation');
foreach(['ai_page_analysis','search_intent'] as $id){
    $d=$cases["$id/base"];$r=$run($id,$d);
    expect32($r['metrics']['reviewable_suggestions']===1&&$r['recommendations'][0]['suggested_code_or_content']===$d['suggestions'][0]['suggested_content']
        &&$r['detail']['facts']['f1']===$d['facts'][0]['observation'],"$id fact binding");
    $d['suggestions'][0]['fact_ids']=['absent'];
    invalid32(fn()=>$run($id,$d),"$id unknown fact");
    $d['suggestions']=[];
    $r=$run($id,$d);
    expect32(!$r['recommendations'],"$id no suggestions");
}
$d=$cases['search_intent/html'];
$m=$run('search_intent',$d)['metrics'];
expect32($m['query_terms']===2&&$m['title_coverage_percent']==100&&$m['body_coverage_percent']==50&&$m['h1_coverage_percent']==50&&$m['description_coverage_percent']==0,'lexical coverage');
$d=$cases['mobile/base'];
foreach([374,375,376] as $width){
    $d['content_width']=$width;$r=$run('mobile',$d);
    expect32($r['metrics']['horizontal_overflow']===($width>375)&&count($r['recommendations'])===(int)($width>375),"width $width");
}
$d=$cases['broken_links/base'];
foreach([101,200,204,301,304,401,403,404,407,410,429,500,599] as $status){
    $d['link_responses'][0]['status']=$status;
    $r=$run('broken_links',$d);$m=$r['metrics'];
    $lost=(int)in_array($status,[404,410],true);$ok=(int)($status>=200&&$status<300);
    expect32($m['available_link_observations']===$ok&&$m['broken_observations']===($ok+$lost?$lost:null)&&$m['unresolved_link_responses']===1-$lost-$ok
        &&count($r['recommendations'])===$lost,"HTTP $status");
}
unset($d['link_responses']);
expect32($run('broken_links',$d)['metrics']['unmeasured_links']===1,'missing HTTP');
$d=$cases['technical_seo/site_graph'];
$m=$run('technical_seo',$d)['metrics'];
expect32($m['unique_edges']===2&&$m['reachable_pages']===2&&$m['zero_inlink_pages']===null,'partial graph');
$d['site_graph']['edges']=[];
$m=$run('technical_seo',$d)['metrics'];
expect32($m['reachable_pages']===1&&$m['unreachable_pages']===1,'isolated page');
$m=$run('technical_seo',$cases['technical_seo/url_inventory'])['metrics'];
expect32($m['unique_normalized_urls']===2&&$m['observed_duplicate_occurrences']===2&&$m['observed_duplicate_url_groups']===2,'duplicate groups');
$d=$cases['fix_verification/base'];
$d['html']=str_replace('</head>','<meta name="description" content="Added"></head>',$d['html']);
$r=$run('fix_verification',$d);
expect32(in_array('MISSING_DESCRIPTION',$r['detail']['comparison']['resolved_issues'],true)
    &&in_array('MISSING_ALT_ATTRIBUTE',$r['detail']['comparison']['persistent_issues'],true),'fixed and persistent');
expect32($run('history',[])['metrics']['records']===1&&$run('reports',['report_id'=>1])['detail']['report']===$ctx['report'],'authorized references');
foreach(['first_touch'=>[101],'last_touch'=>[101],'linear'=>[51,50]] as $model=>$allocation){
    $d=$cases['revenue_attribution/base'];$d['model']=$model;
    expect32(array_column($run('revenue_attribution',$d)['detail']['allocations'],'revenue_cents')===$allocation,$model);
}
$required=[
    'Organization'=>'name url','LocalBusiness'=>'name address','Product'=>'name image','Offer'=>'price priceCurrency',
    'AggregateRating'=>'ratingValue ratingCount','BreadcrumbList'=>'itemListElement','Article'=>'headline author datePublished',
    'BlogPosting'=>'headline author datePublished','VideoObject'=>'name description thumbnailUrl uploadDate',
    'Recipe'=>'name recipeIngredient recipeInstructions','Event'=>'name startDate location',
    'JobPosting'=>'title description datePosted hiringOrganization','SoftwareApplication'=>'name applicationCategory operatingSystem',
    'FAQPage'=>'mainEntity'
];
foreach($required as $type=>$fields){
    $inspect=static function($node)use($run,$type){
        $r=$run('schema',['html'=>'<script type="application/ld+json">'.json_encode($node,JSON_THROW_ON_ERROR).'</script>']);
        return array_column($r['checks'],null,'code')['SCHEMA_'.strtoupper($type)];
    };
    $node=['@type'=>$type];
    $missing=$inspect($node);
    expect32($missing['status']==='ISSUE'&&$missing['evidence']['missing_advisory_fields']===str_replace(' ',', ',$fields),"schema $type absent");
    foreach(explode(' ',$fields) as $field)$node[$field]=match($field){
        'price','ratingValue','ratingCount'=>4,'priceCurrency'=>'USD','datePublished','uploadDate','startDate','datePosted'=>'2026-10-01',
        'url','image','thumbnailUrl'=>'https://example.org/a','itemListElement','mainEntity','recipeIngredient','recipeInstructions'=>['item'],default=>'Example'
    };
    expect32($inspect($node)['status']==='PASS',"schema $type present");
}
foreach(['rank_tracking','ga4','gsc','gsc_queries','keyword_recommendations','ai_mentions'] as $id){
    $d=$cases["$id/base"];$d[$id==='ai_mentions'?'responses':'rows']=[];
    $r=$run($id,$d);
    expect32($r['status']==='NEEDS_DATA'&&!$r['recommendations']&&!array_filter($r['metrics'],fn($v)=>$v!==null),"empty $id not zero");
}
foreach(['ctr_opportunities','ranking_opportunities'] as $id){
    $d=$cases["$id/base"];$row=$d['gsc_metrics'][0];
    $d['gsc_metrics']=[['query'=>'first']+$row,['query'=>'second']+$row,['query'=>'third','impressions'=>2000]+$row];
    $r=$run($id,$d);
    expect32(array_column($r['detail']['opportunities'],'source_index')===[2,0,1],"priority order $id");
    $d['gsc_metrics'][0]['impressions']=20;$d['gsc_metrics']=[$d['gsc_metrics'][0]];
    expect32(!$run($id,$d)['recommendations'],"no stale advice $id");
}
foreach(['history','reports'] as $id){
    $bad=$ctx;unset($bad[$id==='reports'?'report':'records']);
    try{Executor::run($id,$cases["$id/base"],7,'en',$bad);throw new RuntimeException("Missing $id context");}
    catch(LogicException $e){expect32(str_contains($e->getMessage(),'REQUIRED'),"missing $id context");}
}
$old=$ctx;$old['report']['result']['version']='different-method';
$comparison=Executor::run('fix_verification',$cases['fix_verification/base'],7,'en',$old)['detail']['metric_comparison'];
expect32($comparison['status']==='INCOMPARABLE'&&$comparison['changes']===[]&&in_array('version',$comparison['mismatched_fields'],true),'method changed');
$d=$cases['post_fix_impact/base'];
$d['baseline_period']=['start'=>'2026-01-01','end'=>'2026-01-31'];
invalid32(fn()=>$run('post_fix_impact',$d),'one missing period');
$d['current_period']=['start'=>'2026-01-31','end'=>'2026-02-28'];
invalid32(fn()=>$run('post_fix_impact',$d),'overlap on last day');
$d['current_period']['start']='2026-02-01';
expect32($run('post_fix_impact',$d)['detail']['attribution']==='NOT_ESTABLISHED','adjacent periods describe totals only');
$d=$cases['conversion_opportunities/base'];
$d['ga4']['period']=['start'=>'2026-01-01','end'=>'2026-01-31'];
invalid32(fn()=>$run('conversion_opportunities',$d),'nonmatching sources');
foreach(['competitor_analysis','content_gaps'] as $id){
    $d=$cases["$id/base"];
    $r=$run($id,$d);
    expect32($r['detail']['gap_evidence'][0]['evidence_urls']===[$d['pages'][1]['url']]
        &&$r['recommendations'][0]['evidence']['observations']['missing_terms']===['brake pads'],"$id source URL and term");
    $d['pages'][0]['keywords'][]='BRAKE PADS';
    $r=$run($id,$d);
    expect32(!$r['recommendations']&&$r['metrics']['missing_terms']===0,"$id corrected");
    array_pop($d['pages']);
    invalid32(fn()=>$run($id,$d),"$id missing comparison page");
}
$d=$cases['rank_tracking/base'];
$d['rows'][]=['url'=>'https://example.org/b','position'=>8];
foreach(['Kyiv','London'] as $place){
    $d['location']=$place;
    $r=$run('rank_tracking',$d);
    expect32($r['detail']['location']===$place&&$r['metrics']['ranked_urls']===2,"tied SERP $place");
}
foreach(['gsc_queries','gsc'] as $id){
    $d=$cases["$id/base"];$row=$d['rows'][0];
    $d['rows']=[['device'=>'mobile','country'=>'ukr']+$row,['device'=>'desktop','country'=>'ukr']+$row,['device'=>'mobile','country'=>'pol']+$row];
    $r=$run($id,$d);
    expect32($r['metrics']['clicks']===6&&$r['metrics']['position']==8&&array_column($r['detail']['rows'],'country')===['ukr','ukr','pol'],"$id split dimensions");
}
$d=$cases['images/base'];
foreach([''=>'MISSING_ALT_ATTRIBUTE',' alt=""'=>null,' alt="Wheel"'=>null] as $attrs=>$code){
    $d['html']='<img src="/wheel.jpg" width="10" height="10"'.$attrs.'>';
    $r=$run('images',$d);
    expect32(array_column(array_column($r['recommendations'],'evidence'),'rule')===($code?[$code]:[]),"image alt $attrs");
}
$d=['html'=>'<a href="#frag">Jump</a><a href="#frag">Again</a><a href="https://other.example/">Other</a>'];
expect32(!$run('internal_links',$d)['recommendations'],'fragments and repeated named links');
$d['html'].='<a>Missing target</a>';
expect32(in_array('EMPTY_ANCHORS',array_column(array_column($run('internal_links',$d)['recommendations'],'evidence'),'rule'),true),'missing link target');
