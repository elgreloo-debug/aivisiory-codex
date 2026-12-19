<?php
declare(strict_types=1);
use AIVisiory\Services\{LocalContentGapEvaluator,LocalPageAnalyzer};

// Match only the literal checklist represented in these controls. No semantic inference.
const PAIR_BRIEFS=[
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
