<?php
declare(strict_types=1);

function marketReviewCase(string $url,bool $after):array
{
    $date='2026-01-05';
    $serp=['query'=>'X2','language'=>'en','device'=>'mobile','market'=>'GB','city'=>'London','date'=>$date,
        'complete'=>true,'rival'=>'https://one.example/x','results'=>[
            ['type'=>'ad','url'=>'https://one.example/x'],['type'=>'organic','url'=>$url],
            ['type'=>'organic','url'=>'https://two.example/a'],['type'=>'organic','url'=>'https://two.example/b']
        ]];
    if($after){
        $serp['results'][]=['type'=>'local-pack'];
        $serp['results'][]=['type'=>'organic','url'=>'https://one.example/x'];
    }
    $demand=['query'=>'X2','language'=>'en','market'=>'GB','source'=>'demo','months'=>[]];
    foreach([2024,2025] as $year)for($i=1;$i<=12;$i++){
        $peak=$year===2024?12:($after?1:7);
        $demand['months'][]=['month'=>sprintf('%d-%02d',$year,$i),'volume'=>$peak===$i?100:10];
    }
    $offer=['query'=>$after?'price and delivery':'price','terms'=>'free returns','offer'=>'80 EUR'];
    $competitor=['url'=>'https://one.example/x','test_date'=>$date,'model'=>'X2','test_phrase'=>'load test',
        'excerpt'=>($after?'X2':'X20').' load test '.$date];
    $performance=['url'=>$url,'observed_at'=>$date.'T00:00:00Z',
        'image'=>['readable'=>true,'before_bytes'=>100000,'after_bytes'=>$after?40000:110000],
        'trace'=>['start_ms'=>0,'end_ms'=>500,'main_tasks'=>[['at_ms'=>0,'duration_ms'=>40],['at_ms'=>80,'duration_ms'=>$after?40:120]]],
        'field'=>['source'=>'field','device'=>'desktop','scope'=>'url','unit'=>'ms','lcp_p75'=>$after?2100:3000],
        'cache_status'=>$after?'Edge; hit':'Edge; fwd=miss',
        'psi'=>['strategy'=>'mobile','lighthouseResult'=>['configSettings'=>['formFactor'=>'mobile'],'finalUrl'=>$url,
            'categories'=>['performance'=>['score'=>$after?0.95:0.5]],
            'audits'=>['largest-contentful-paint'=>['numericValue'=>$after?1800:3700,'numericUnit'=>'millisecond']]]]];
    $market_review=compact('serp','offer','competitor','performance','demand');
    $paragraph='An example of a complete paragraph';
    $html=$after?'<p>80 EUR, free returns. bracket installation measured 10 V.</p><p>Journal 2026-01-05 correction protocol sample of 10</p><p>Company editor updates dated</p>':
        '<p>'.$paragraph.'</p><nav>bracket installation measured 10 V</nav>';
    $editorial=[
        'B09'=>compact('paragraph'),
        'B23'=>['claim'=>'12 V','reference'=>'12 V','variant'=>'X2','reference_variant'=>$after?'X2':'X20'],
        'B30'=>['own'=>true,'minutes'=>$after?10:0,'method'=>'meter'],
        'B31'=>['parts'=>'bracket','steps'=>'installation'],
        'D01'=>['setup'=>'installation','measurement'=>'measured 10 V'],
        'D02'=>['specialty'=>'physics','topic'=>$after?'physics':'music'],
        'D03'=>['author'=>'author','publisher'=>$after?'publisher':'author','kind'=>'association'],
        'D04'=>['source'=>'Journal','date'=>$date,'correction'=>'correction'],
        'D10'=>['source'=>'Journal','method'=>'protocol','sample'=>'sample of 10'],
        'D11'=>['spec'=>'12 V','reference'=>$after?'12 V':'24 V','variant'=>'X2','reference_variant'=>'X2','date'=>$date],
        'D13'=>['observed'=>$after,'start'=>'2025-01-01','end'=>$date,'baseline'=>0,'result'=>8,'change'=>'title'],
        'D14'=>['customer_id'=>'c1','consent_subject'=>$after?'c1':'c2','consent'=>true],
        'D15'=>['ids'=>['a',$after?'b':'a'],'total'=>2,'bins'=>[0,0,0,1,1]],
        'D16'=>['publisher'=>'Company','editor'=>'editor'],
        'D17'=>['corrections'=>'updates','dating'=>'dated'],
        'D19'=>['entity_id'=>'x','records'=>[['source'=>'one','entity_id'=>'x'],['source'=>'two','entity_id'=>$after?'x':'y']]],
        'D20'=>['checkout_id'=>'S1','return_id'=>$after?'S1':'S2'],
        'D21'=>['base_minor'=>10000,'price_minor'=>$after?8000:10000],
        'P16'=>['current'=>'Rev 2','cited'=>$after?'Rev  2':'Rev 1']
    ];
    return [$html,compact('market_review','editorial')];
}
