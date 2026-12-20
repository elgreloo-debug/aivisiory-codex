<?php
declare(strict_types=1);

function contentReviewCase(bool $after=false):array
{
    $url='https://example.org/page';
    $html='<html><head><meta name="robots" content="'.($after?'index':'noindex').'"></head><body>'
        .'<nav>Capacity</nav><main>Battery voltage. '.($after?'Capacity and fit.':'Voltages.').'</main></body></html>';
    $phrase=static fn($url,$phrases)=>compact('url','phrases')+['language'=>'en','market'=>'GB'];
    $content_review=[
        'keywords'=>['battery','voltage','fit','capacity','BATTERY'],
        'attributes'=>['voltage','capacity'],
        'comparison'=>['own'=>$phrase($url,$after?['battery','X2 fit']:['battery']),
            'rivals'=>[$phrase('https://one.example/item',['X2 fit','battery','extra']),
                $phrase('https://two.example/item',['x2 FIT','battery'])]],
        'graph'=>['complete'=>true,'pages'=>[
            ['url'=>$url,'links'=>[],'topic'=>'battery','hub'=>$after],
            ['url'=>'https://example.org/b','links'=>$after?[$url]:[],'topic'=>'Battery','hub'=>false],
            ['url'=>'https://example.org/c','links'=>[],'topic'=>'battery','hub'=>false]
        ]]
    ];
    return compact('url','html')+['http_evidence'=>['status'=>200,'observed_at'=>'2026-01-01T00:00:00Z','headers'=>[]],
        'page_capture'=>compact('url','content_review')];
}
