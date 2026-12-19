<?php
declare(strict_types=1);
use AIVisiory\Growth\OpportunityEngine;
use AIVisiory\Seo\StoreExportPreflight;
use AIVisiory\ServiceWorkbench\{Analyses,Analytics,DatasetComparison,Executor};
require_once __DIR__."/windows.php";

// Exercise existing application components only. This does not certify a factor.
require_once __DIR__.'/visibility.php';
const PAIR_VISIBILITY=[
    'G03'=>'Overview page citation','G04'=>'AI Mode host citation','G05'=>'ChatGPT host citation',
    'G06'=>'Perplexity page citation','G07'=>'Copilot page citation',
    'G22'=>'Distinct planned prompts','G28'=>'Completed answer coverage',
];
const PAIR_COMPONENTS=PAIR_VISIBILITY+[
    'G02'=>'AI crawler and index rules','G23'=>'Distinct responses citing competitor','G24'=>'Entity in supplied answer',
    'P08'=>'Graph E06 evidence','P11'=>'HTTP and robots meta diagnostics',
    "O01"=>"GSC property scope","O02"=>"GA4 sessions and timezone","O14"=>"Historical windows",
    'P03'=>'GA4 session rate','H20'=>'GA4 session rate','H26'=>'GA4 session rate',
    'O18'=>'GA4 missing values','J13'=>'Backlink domains','O05'=>'Backlink target',
    'J19'=>'GSC ranking opportunity','K18'=>'GSC CTR opportunity',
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
