<?php
declare(strict_types=1);
use AIVisiory\Services\{LocalContentGapEvaluator,LocalPageAnalyzer};

// Match only the literal checklist represented in these controls. No semantic inference.
const PAIR_BRIEFS=[
    'B24'=>'Offer and terms tokens','N08'=>'Address and hours tokens',
    'D01'=>'Setup and measurement tokens','D04'=>'Correction tokens','D10'=>'Source and method tokens',
    'D16'=>'Editorial attribution tokens','D17'=>'Correction history tokens','G11'=>'Manufacturer and method tokens',
    'G17'=>'Supplied topic tokens',
    'B08'=>'Required attribute tokens','B31'=>'Parts and steps tokens',
    'G08'=>'Answer constraint tokens','G13'=>'Price and stock tokens',
    'H01'=>'Audience and problem tokens','H15'=>'Return policy tokens','J11'=>'Rival evidence tokens',
];

function pairChecklist(array $args):array
{
    [$terms,$required]=$args;
    $visible=htmlspecialchars(implode(' ',$terms),ENT_QUOTES,'UTF-8');
    $query=implode(' ',$required);
    $hidden=htmlspecialchars($query,ENT_QUOTES,'UTF-8');
    // Putting the entire brief in title and hidden text catches leakage into body evidence.
    $html="<!doctype html><html><head><title>$hidden</title></head><body><p hidden>$hidden</p><p>$visible</p></body></html>";
    $analysis=LocalPageAnalyzer::run('search_intent',['url'=>'https://shop.test/p','html'=>$html,'query'=>$query]);
    $alignment=$analysis['query_alignment'];
    if($alignment['terms']!==$required||$alignment['fields']['title']['missing_terms']!==[])
        throw new RuntimeException('Incomplete query tokens');
    $body=$alignment['fields']['body'];
    return [$body['missing_terms']===[],['scope'=>'VISIBLE_TOKEN_OVERLAP_ONLY']+$body];
}

function pairSharedGap(array $args):array
{
    [$own,$first,$second]=$args;
    $analysis=LocalContentGapEvaluator::evaluate('https://shop.test/p',$own,[
        ['url'=>'https://first.test/p','keywords'=>$first],['url'=>'https://second.test/p','keywords'=>$second],
    ]);
    $gaps=$analysis['result']['gaps'];
    $shared=array_filter($gaps,static fn($gap)=>$gap['competitor_count']===2);
    return [array_column($shared,'keyword'),['scope'=>'SUPPLIED_TERMS_ONLY','support'=>array_column($gaps,'competitor_count')]];
}

/** The same model string in secondary navigation must not satisfy the main section. */
function pairMainTerms(string $id,array $args):array
{
    $secondary=$id==='B21'?'footer':'nav';
    $query=$id==='B21'?'X2 filters':'X2 12 hours';
    [$main,$aside]=array_map(static fn(string $v)=>htmlspecialchars($v,ENT_QUOTES,'UTF-8'),$args);
    $html="<!doctype html><html><body><main><p>$main</p></main><$secondary>$aside</$secondary></body></html>";
    $report=LocalPageAnalyzer::run('search_intent',['url'=>'https://shop.test/p','html'=>$html,'query'=>$query]);
    $alignment=$report['query_alignment'];
    if(count($alignment['terms'])!==count(explode(' ',$query)))throw new RuntimeException('Incomplete product terms');
    $body=$alignment['fields']['body'];
    return [$body['coverage_percent']===100,['scope'=>'STATIC_MAIN_TERMS_ONLY']+$body];
}

function pairTopicLinks(string $id,array $args):array
{
    $pages=[];
    $base='https://shop.test/';
    if($id==='B28'){
        $links=['h'=>[],'a'=>[],'b'=>[]];
        foreach($args[0] as $edge){
            [$from,$to]=explode('-',$edge);
            $links[$from][]=$base.$to;
        }
        foreach($links as $path=>$targets)
            $pages[]=['url'=>$base.$path,'topic'=>'tea','hub'=>$path==='h','links'=>$targets];
    }else{
        $remaining=$args[1];
        foreach($args[0] as $i=>$topic){
            $k=array_search($topic,$remaining,true);
            $pages[]=['url'=>$base.$i,'topic'=>$topic,'hub'=>$k!==false,'links'=>[]];
            if($k!==false)unset($remaining[$k]);
        }
    }
    $r=\AIVisiory\ServiceWorkbench\TopicLinks::review($pages);
    return [$id==='B28'?$r['groups'][0]['reciprocal']:$r['missing_hubs'],$r];
}
