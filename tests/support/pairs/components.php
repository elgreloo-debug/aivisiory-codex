<?php
declare(strict_types=1);
use AIVisiory\Growth\OpportunityEngine;
use AIVisiory\Seo\StoreExportPreflight;
use AIVisiory\ServiceWorkbench\{Analyses,Analytics,DatasetComparison,Executor};
require_once __DIR__."/windows.php";

// Exercise existing application components only. This does not certify a factor.
require_once __DIR__.'/visibility.php';
const PAIR_VISIBILITY=[
    'O06'=>'Declared observation origin','K14'=>'Overview entity by supported locale',
    'G03'=>'Overview page citation','G04'=>'AI Mode host citation','G05'=>'ChatGPT host citation',
    'G06'=>'Perplexity page citation','G07'=>'Copilot page citation',
    'G22'=>'Distinct planned prompts','G28'=>'Completed answer coverage',
];
require_once __DIR__.'/performance.php';
const PAIR_PERFORMANCE=['C17'=>'Mobile lab LCP','C18'=>'Desktop field p75','C21'=>'Task blocking time','O03'=>'Offline PageSpeed score'];
require_once __DIR__.'/content.php';
require_once __DIR__.'/orders.php';
require_once __DIR__.'/funnel.php';
const PAIR_INTENT=['B07'=>'Intent review','J01'=>'Information cues','J02'=>'Comparison cues',
    'J03'=>'Purchase cues','J04'=>'Navigation cues','J05'=>'Location cues'];
const PAIR_LAYOUT=['I16'=>'Form width','I09'=>'Vertical displacement','P18'=>'Button overflow',
    'H04'=>'Vertical offer bounds','I18'=>'Unnamed controls'];
const PAIR_COMPONENTS=PAIR_LAYOUT+PAIR_INTENT+PAIR_FUNNEL+PAIR_VISIBILITY+PAIR_PERFORMANCE+PAIR_BRIEFS+[
    'B28'=>'Reciprocal topic links','P13'=>'Topics without hubs',
    'P04'=>'Unique target coverage','B29'=>'Distinct supplied entities',
    'B21'=>'Model and feature in main text','B32'=>'Model and stated duration in main text',
    'G19'=>'AI referral sessions','O10'=>'Explicit paid medium',
    'O09'=>'Completed registration events','O12'=>'Request-local event deduplication',
    'H07'=>'Price breakdown','H32'=>'Net less supplied costs',
    'H24'=>'Order retry','H28'=>'Single currency average','O08'=>'Net revenue after refunds',
    'P06'=>'Shared missing attributes','J09'=>'Shared missing topics',
    'J12'=>'Rival heading structure','O04'=>'Scoped SERP task','J06'=>'Organic hosts','J10'=>'Organic position',
    'K10'=>'Displayed description','K11'=>'Reported product appearance',
    'P17'=>'Observed snippet','J14'=>'Observed local pack','K12'=>'Dated carousel',
    'G02'=>'AI crawler and index rules','G23'=>'Distinct responses citing competitor','G24'=>'Entity in supplied answer',
    'P08'=>'Graph E06 evidence','P11'=>'HTTP and robots meta diagnostics',
    "O01"=>"GSC property scope","O02"=>"GA4 sessions and timezone","O14"=>"Historical windows",
    'P03'=>'GA4 session rate','H20'=>'GA4 session rate','H26'=>'GA4 session rate',
    'O18'=>'GA4 missing values','J13'=>'Backlink domains','O05'=>'Backlink target',
    'J19'=>'GSC ranking opportunity','K18'=>'GSC CTR opportunity',
    'K17'=>'Annual search volume','J16'=>'Repeated seasonal peaks',
    'K09'=>'CTR at stable position','P14'=>'Landing conversion within campaign',
    'K15'=>'GSC CTR comparison','K16'=>'GSC position comparison',
    'O15'=>'Export freshness','O16'=>'Export row count',
];

function pairChange(string $id,array $args):array {
    $fixtures=json_decode(file_get_contents(__DIR__.'/../../fixtures/dataset_comparison_20261105/cases.json'),true,64,JSON_THROW_ON_ERROR);
    $reports=[];
    foreach(['baseline','current'] as $i=>$name){
        $data=$fixtures['gsc'][$name];
        $row=['date'=>$data['start'],'query'=>'tea','url'=>'https://example.org/page',
            'clicks'=>$id==='K15'?$args[$i]:10,'position'=>$id==='K16'?$args[$i]:5];
        if($id==='K16')$row['impressions']=100;
        elseif($args[2+$i]!==null)$row['impressions']=$args[2+$i];
        $data['rows']=[$row];
        try{
            $reports[]=Executor::run('gsc',$data,7)+['id'=>$i+1];
        }catch(InvalidArgumentException $e){
            if(!isset($row['impressions'])&&$e->getMessage()==='INVALID_INTEGER')return [null,'missing_impressions'];
            throw $e;
        }
    }
    $comparison=DatasetComparison::compare($reports[0],$reports[1],['query']);
    if($comparison['status']!=='COMPARABLE')throw new RuntimeException('Unexpected comparison state');
    $metric=$id==='K15'?'ctr':'position';
    $change=array_column($comparison['groups'][0]['changes'],null,'metric')[$metric];
    $delta=$change['after']-$change['before'];
    return [$metric==='ctr'?round(-100*$delta,8):$delta,[$change['before'],$change['after']]];
}

function pairExportBoundary(string $id,array $args):array {
    $set=eight33(7)['reference_after']['schema_review']['exports']['M18'];
    $manifest=$set['manifest'];
    $data=json_decode($set['json'],true,32,JSON_THROW_ON_ERROR);
    $now=1767484800;
    $age=0;
    if($id==='O15'){
        $age=$args[0]-$args[1];
        $manifest['max_age_seconds']=$args[2];
    }else{
        $manifest['row_count']=$args[0];
        $item=$data['rows'][0];
        $data['rows']=[];
        foreach($args[1] as $number)$data['rows'][]=['sku'=>'T'.$number]+$item;
    }
    $manifest['captured_at']=$data['captured_at']=gmdate('Y-m-d\TH:i:s\Z',$now-$age);
    $bytes=json_encode($data,JSON_THROW_ON_ERROR);
    $manifest['sha256']=hash('sha256',$bytes);
    try{
        $out=StoreExportPreflight::check($manifest,$bytes,$now);
        if(!$out['consistent']||$out['provider_verified'])throw new RuntimeException('Unexpected provider status');
        return [$id==='O15'?true:0,'consistent'];
    }catch(InvalidArgumentException $e){
        if($id==='O15'&&$e->getMessage()==='freshness')return [false,'freshness'];
        if($id==='O16'&&$e->getMessage()==='incomplete')return [$manifest['row_count']-count($data['rows']),'incomplete'];
        throw $e;
    }
}

function pairComponentValue(string $id,array $args):array {
    if($id==='G19'||$id==='O10'){
        $groups=[];
        foreach($id==='G19'?$args[0]:['example.org'] as $host){
            $source=$host??'(direct)';
            $medium=$id==='O10'?($args[0]??'(not set)'):($host===null?'(none)':'referral');
            $groups[$source][$medium]=($groups[$source][$medium]??0)+1;
        }
        $rows=[];
        foreach($groups as $source=>$media)foreach($media as $medium=>$n)$rows[]=['dimensionValues'=>[['value'=>$source],['value'=>$medium]],
            'metricValues'=>[['value'=>(string)$n]]];
        $report=\AIVisiory\Google\SessionTraffic::read(json_encode([
            'dimensionHeaders'=>[['name'=>'sessionSource'],['name'=>'sessionMedium']],
            'metricHeaders'=>[['name'=>'sessions']],'rowCount'=>count($rows),'rows'=>$rows],JSON_THROW_ON_ERROR));
        $channels=$report['channels'];
        return [$id==='G19'?$channels['ai_referral']:($channels['paid']===1?'paid':null),$report];
    }
    if($id==='J16'||$id==='K17'){
        $years=[];
        foreach($id==='J16'?$args[0]:array_slice($args,1) as $idx=>$value){
            $years[]=['year'=>2024+$idx,'market'=>'UA','language'=>'uk','source'=>'synthetic',
                'metric'=>$id==='K17'?$args[0]:'search-volume',($id==='J16'?'seasons':'annual_total')=>$value];
        }
        $result=\AIVisiory\ServiceWorkbench\KeywordDemand::analyze($years,2025);
        return [$id==='J16'?$result['repeated_peak']==='winter':$result['annual_change'],$result];
    }
    if(isset(PAIR_INTENT[$id])){
        $report=\AIVisiory\ServiceWorkbench\KeywordReview::review(['start'=>'2026-01-01','end'=>'2026-01-01',
            'rows'=>[['keyword'=>$args[0]]]],'en');
        $row=$report['rows'][0];
        $value=$id==='J05'?$row['local_cue']:match($row['suggestion']){
            'informational'=>'information','commercial'=>'compare','transactional'=>'purchase','navigational'=>'navigate',
            default=>null,
        };
        return [$value,$row];
    }
    if(isset(PAIR_FUNNEL[$id]))return pairFunnel($id,$args);
    if(in_array($id,['H07','H32','H24','H28','O08'],true))return pairOrders($id,$args);
    if($id==='O09'||$id==='O12')return pairRegistration($id,$args);
    if(in_array($id,['B21','B32'],true))return pairMainTerms($id,$args);
    if(in_array($id,['B28','P13'],true))return pairTopicLinks($id,$args);
    if(isset(PAIR_BRIEFS[$id]))return pairChecklist($args);
    if($id==='P06'||$id==='J09')return pairSharedGap($args);
    if(isset(PAIR_PERFORMANCE[$id]))return pairPerformance($id,$args);
    if(in_array($id,['P04','B29'],true)){
        $sample=$id==='P04'?['text'=>$args[0],'targets'=>$args[1]]:['text'=>implode(' ',$args[0]),'targets'=>['A','B']];
        $result=\AIVisiory\ServiceWorkbench\KeywordReview::coverage($sample);
        return [$result[$id==='P04'?'coverage_percent':'matched'],$result];
    }
    if(isset(PAIR_LAYOUT[$id])){
        [$field,$data]=match($id){
            'I16'=>['form_without_horizontal_scroll',['viewport_width'=>$args[0],'content_width'=>$args[1],'form_operable'=>$args[2]]],
            'I09'=>['displacement_px',['before_y'=>$args[0],'after_y'=>$args[1]]],
            'P18'=>['narrow_button_overflow',['viewport_width'=>$args[0],'button_right'=>$args[1]]],
            'H04'=>['offer_inside_vertical_bounds',['offer_top'=>$args[0],'offer_bottom'=>$args[1],'viewport_height'=>$args[2]]],
            'I18'=>['unnamed_controls',['navigation_names'=>$args[0]]],
        };
        $layout=\AIVisiory\ServiceWorkbench\LayoutObservation::review($data+
            ['observed_at'=>'2026-01-01T10:00:00Z','viewport_width'=>320,'viewport_height'=>800]);
        return [$layout[$field],$layout];
    }
    if($id==='K10'||$id==='K11'){
        $row=['url'=>'https://shop.test/p','position'=>3];
        $sample=['observed_at'=>'2026-01-01T12:00:00Z','location'=>'Kyiv'];
        if($id==='K10'){
            $sample['description']=$args[0];
            if($args[1]!==null)$row['snippet']=$args[1];
        }else $row['features']=[$args[0]];
        $sample['result']=$row;
        $r=\AIVisiory\ServiceWorkbench\KeywordReview::review(['start'=>'2026-01-01','end'=>'2026-01-01',
            'rows'=>[['keyword'=>'tea','intent'=>'commercial','observation'=>$sample]]],'en');
        $obs=$r['rows'][0]['observation'];
        return [$obs[$id==='K10'?'description_match':'product_result_reported']===true,$obs];
    }
    if($id==='J12'){
        $h=\AIVisiory\Seo\HtmlSignals::inspect($args[0],'https://rival.test/p')['headings'];
        return [[$h['h1'],$h['h2']],$h];
    }
    if(in_array($id,['P17','J14','K12'],true)){
        $feature=['P17'=>'featured_snippet','J14'=>'local-pack','K12'=>'carousel'][$id];
        $date=$id==='K12'?$args[1]:'2026-01-01';
        $data=['keyword'=>'tea','location'=>'Kyiv','rows'=>[['position'=>1,'url'=>'https://rival.test/p','features'=>$args[0]]]];
        if($date!==null)$data['observed_at']=$date.'T00:00:00Z';
        try{
            $result=Analyses::run('rank_tracking',$data);
        }catch(InvalidArgumentException $e){
            if($date===null&&$e->getMessage()==='INVALID_TEXT')return [false,'missing_observation_date'];
            throw $e;
        }
        $features=$result['observations'][0]['features'];
        return [in_array($feature,$features,true),['features'=>$features,'at'=>$result['observed_at']]];
    }
    if(in_array($id,['O04','J06','J10'],true))return pairSerp($id,$args);
    if(isset(PAIR_VISIBILITY[$id]))return pairVisibility($id,$args);
    if($id==='G02'){
        [$allowed,$indexable]=$args;
        $url='https://example.org/page';
        $body="User-agent: *\nDisallow: /\n";
        foreach($allowed as $agent)$body.="\nUser-agent: $agent\nAllow: /\n";
        [, $bots]=\AIVisiory\Seo\CaptureSignals::robots(['body'=>$body,'status'=>200],$url);
        $meta=$indexable?'index':'noindex';
        $html='<html><head><meta name="robots" content="'.$meta.'"></head><body>Example</body></html>';
        $result=Executor::run('indexability',['html'=>$html],7,'en',['url'=>$url]);
        $index=array_column($result['detail']['diagnostics']['checks'],null,'code')['NOINDEX_META']['status'];
        if($bots['deny_oaisearchbot']===null||!in_array($index,['PASS','ISSUE'],true))
            throw new RuntimeException('Unknown search access');
        return [$bots['deny_oaisearchbot']===0&&$index==='PASS',$bots+['index'=>$index]];
    }
    if($id==='G23'||$id==='G24'){
        $sample=['provider'=>'import','model'=>'synthetic','observed_at'=>'2026-01-01T00:00:00Z'];
        $responses=[];
        if($id==='G23'){
            foreach($args[0] as $i=>$refs){
                $urls=[];
                foreach($refs as $j=>$host)$urls[]="https://$host.example/article-$j";
                $responses[]=$sample+['prompt'=>"Question $i",'answer'=>'Sample answer','citations'=>$urls];
            }
        }else{
            $responses[]=$sample+['prompt'=>$args[0],'answer'=>$args[1],'citations'=>[]];
        }
        $result=Executor::run('ai_mentions',['entity'=>'Acme','responses'=>$responses],7,'en');
        $metrics=$result['metrics'];
        if($metrics['observations']!==count($responses))throw new RuntimeException('Missing imported response');
        if($id==='G24')return [$metrics['entity_matches']>0,$metrics];
        $hosts=array_column($result['detail']['observations'],'citation_hosts');
        $rivalResponses=count(array_filter($hosts,static fn($row)=>in_array('rival.example',$row,true)));
        return [$rivalResponses,$metrics+['hosts'=>$hosts]];
    }
    if($id==='P08'){
        [$complete,$links]=$args;
        $root='https://example.org/';
        $page=$root.'page';
        $graph=['root'=>$root,'observed_at'=>'2026-01-01T00:00:00Z','inventory_complete'=>$complete,
            'pages'=>[['url'=>$root],['url'=>$page]],'edges'=>$links];
        $result=Executor::run('technical_seo',['site_graph'=>$graph],7,'en',['url'=>$root]);
        $check=array_column($result['checks'],null,'code')['E06'];
        $proof=$check['evidence'];
        if(!array_key_exists('zero_inlink_nonroot_urls',$proof)||$proof['closed_inventory']!==$complete)
            throw new RuntimeException('Incomplete graph evidence');
        $orphans=$proof['zero_inlink_nonroot_urls'];
        if($orphans===null&&$check['status']!=='NOT_MEASURED')throw new RuntimeException('Unexpected graph verdict');
        return [$orphans===null?null:in_array($page,$orphans,true),['status'=>$check['status'],'urls'=>$orphans]];
    }
    if($id==='P11'){
        [$status,$directives,$title]=$args;
        $html='<html><head><title>'.htmlspecialchars($title,ENT_QUOTES).'</title>';
        if($directives)$html.='<meta name="robots" content="'.htmlspecialchars(implode(',',$directives),ENT_QUOTES).'">';
        $input=['html'=>$html.'</head><body>Example</body></html>',
            'http_evidence'=>['status'=>$status,'observed_at'=>'2026-01-01T00:00:00Z']];
        $result=Executor::run('page_seo',$input,7,'en',['url'=>'https://example.org/page']);
        $checks=array_column($result['detail']['diagnostics']['checks'],null,'code');
        $robots=$checks['NOINDEX_META']['status'];
        if($checks['HTTP_STATUS']['evidence']['status']!==$status||!in_array($robots,['ISSUE','PASS'],true))
            throw new RuntimeException('Incomplete indexing evidence');
        return [$robots==='ISSUE',['http'=>$checks['HTTP_STATUS']['status'],'robots'=>$robots,'title'=>$checks['MISSING_TITLE']['status']]];
    }
    if(in_array($id,["O01","O02","O14"],true))return pairSourceScope($id,$args);
    $url='https://example.org/page';
    if(in_array($id,['O15','O16'],true))return pairExportBoundary($id,$args);
    if(in_array($id,['K09','P14'],true))return pairMatchedRate($id,$args);
    if(in_array($id,['K15','K16'],true))return pairChange($id,$args);
    if(in_array($id,['P03','H20','H26','O18'],true)){
        $date='2026-01-04';
        // For these fixtures each action belongs to a distinct converted session.
        $row=['date'=>$date,'url'=>$url,'channel'=>'organic_search','sessions'=>$id==='O18'?1:$args[1],
            'conversions'=>0,'revenue_cents'=>0];
        if($id==='O18'){
            if(array_key_exists('value',$args[0]))$row['converted_sessions']=$args[0]['value'];
        }elseif($args[0]!==null){
            $row['converted_sessions']=$row['conversions']=$args[0];
        }
        $m=Analytics::ga4(['start'=>$date,'end'=>$date,'currency'=>'USD','rows'=>[$row]])['metrics'];
        $rate=$m['conversion_rate'];
        return [$id==='O18'?$m['converted_sessions']:($rate===null?null:100.0*$rate),$m];
    }
    if($id==='J13'||$id==='O05'){
        $target=$id==='J13'?$url:$args[2];
        $rows=[];
        foreach(($id==='J13'?$args[0]:[$args[0]]) as $source)
            $rows[]=['source_url'=>$source,'target_url'=>$id==='J13'?$url:$args[1]];
        try{
            $r=Analyses::run('backlinks',['observed_at'=>'2026-01-04T12:00:00Z','target_url'=>$target,'rows'=>$rows]);
            return [$id==='J13'?$r['metrics']['referring_domains']:$r['links'][0]['target_url']===$target,$r['metrics']];
        }catch(InvalidArgumentException $e){
            if($id==='O05'&&$e->getMessage()==='BACKLINK_TARGET_MISMATCH')return [false,$e->getMessage()];
            throw $e;
        }
    }
    if($id==='J19'||$id==='K18'){
        if($id==="K18"&&$args[2]!==true)throw new LogicException("Expected stable ranking fixture");
        $row=$id==='J19'?['position'=>$args[0],'impressions'=>$args[1],'clicks'=>40]:
            ['position'=>6,'impressions'=>$args[0],'clicks'=>$args[1]];
        $items=OpportunityEngine::fromGscPages([['url'=>$url]+$row]);
        if(!$items)return [null,'no_suggestion'];
        $item=$items[0];
        if($item['type']!==($id==='J19'?'NEAR_PAGE_ONE':'CTR_REVIEW'))throw new RuntimeException('Wrong opportunity');
        return [$id==='J19'?true:100.0*$item['evidence']['ctr'],$item['evidence']];
    }
    throw new LogicException("Unknown component $id");
}

function probeComponent(string $id,array $args,mixed $expected):array {
    [$value,$evidence]=pairComponentValue($id,$args);
    $ok=$value===$expected;
    if((is_float($value)||is_int($value))&&(is_float($expected)||is_int($expected)))
        $ok=abs($value-$expected)<1e-9;
    return ['status'=>$ok?'PASS':'FAIL','source'=>PAIR_COMPONENTS[$id],'actual'=>$value,'evidence'=>$evidence];
}

// Pure transport validation only. Never import code from another checkout or send a request.
function probeGoogleEndpoint(array $args,bool $expected):array {
    [$authorized,$status,$body]=$args;
    if(!$authorized)return ['status'=>'BLOCKED','reason'=>'authorization_missing'];
    try {
        $report=\AIVisiory\Google\GoogleReportResponse::decode([
            'ok'=>true,'http_status'=>$status,'body'=>json_encode($body,JSON_THROW_ON_ERROR)
        ],'searchconsole.googleapis.com');
        $actual=isset($report['rows'])&&is_array($report['rows']);
        $reason='HTTP_'.$status;
    }catch(RuntimeException $error){
        if($error->getMessage()!=='GOOGLE_API_UNAVAILABLE')return ['status'=>'ERROR','reason'=>'unexpected_response_error'];
        $actual=false;
        $reason=$error->getMessage();
    }
    return ['status'=>$actual===$expected?'PASS':'FAIL','source'=>'Google report response',
        'actual'=>$actual,'evidence'=>$reason];
}

function pairSerp(string $id,array $args):array {
    $scope=['keyword'=>'tea','location_name'=>'Kyiv','language_name'=>'English','device'=>'mobile'];
    $status=20000;
    if($id==='O04'){
        $status=match($args[0]){'completed'=>20000,'accepted'=>20100};
        foreach(['city'=>'location_name','language'=>'language_name','device'=>'device'] as $name=>$key)
            if(!in_array($name,$args[1],true))unset($scope[$key]);
    }
    $items=[];
    foreach($id==='J06'?$args[0]:['https://rival.test/p'] as $i=>$url){
        $items[]=['type'=>$id==='J10'?$args[0]:'organic','rank_absolute'=>$id==='J10'?$args[1]:$i+1,'url'=>$url];
    }
    $task=['status_code'=>$status,'cost'=>0,'data'=>$scope,'updated_at'=>'2026-01-01T00:00:00Z',
        'result'=>$status===20000?[['items'=>$items]]:null];
    $fixture=['status_code'=>20000,'tasks'=>[$task],
        '_fixture'=>['status'=>'DEMO','provider'=>'dataforseo','live'=>false,'cost_is_synthetic'=>true]];
    $r=\AIVisiory\Platform\DataForSeoAdapter::scopedSerpFixture($scope,$fixture);
    if($r['billing_eligible']!==false)throw new RuntimeException('Fixture billing');
    if($id==='O04')return [$r['ok'],[$r['scope'],$r['error']['code']??null]];
    if(!$r['ok'])throw new RuntimeException('Unexpected provider failure');
    $hosts=array_map(static fn($row)=>strtolower(parse_url($row['url'],PHP_URL_HOST)),$r['items']);
    return [$id==='J06'?count(array_unique($hosts)):($r['items'][0]['position']??null),[$r['source_freshness'],$r['items']]];
}

function pairMatchedRate(string $id,array $args):array
{
    $fixtures=json_decode(file_get_contents(__DIR__.'/../../fixtures/dataset_comparison_20261105/cases.json'),true,64,JSON_THROW_ON_ERROR);
    $service=$id==='P14'?'ga4':'gsc';
    $reports=[];
    foreach(['baseline','current'] as $index=>$name){
        $data=$fixtures[$service][$name];
        $row=['date'=>$data['start'],'url'=>'https://example.org/landing'];
        if($service==='ga4'){
            $data['_source_context']['filters']=['campaign'=>$args[$index+2]];
            $row+=['channel'=>'Email','sessions'=>100,'converted_sessions'=>$args[$index],
                'conversions'=>$args[$index],'revenue_cents'=>0];
        }else{
            $row+=['query'=>'tea','clicks'=>$args[$index],'impressions'=>100,'position'=>$args[$index+2]];
        }
        $data['rows']=[$row];
        $reports[]=Executor::run($service,$data,7)+['id'=>$index+1];
    }
    $comp=DatasetComparison::compare($reports[0],$reports[1],$service==='gsc'?['url','query']:['url']);
    if($comp['status']!=='COMPARABLE'){
        $reasons=array_unique(array_column($comp['aggregate_comparison']['not_measured'],'reason'));
        if($id==='P14'&&in_array('SAMPLE_SCOPE_MISMATCH',$reasons,true))return [null,'SAMPLE_SCOPE_MISMATCH'];
        throw new RuntimeException('Unexpected rate context');
    }
    $metrics=array_column($comp['groups'][0]['changes'],null,'metric');
    $change=$metrics[$service==='ga4'?'conversion_rate':'ctr'];
    if($id==='K09'&&$metrics['position']['change']!=='UNCHANGED')return [null,'POSITION_CHANGED'];
    return [round(100*($change['after']-$change['before']),8),['unit'=>'percentage_points',
        'before'=>$change['before'],'after'=>$change['after'],'causality_verified'=>false]];
}
