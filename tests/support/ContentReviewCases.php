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
    $html=str_replace('</main>',($after?'<h1>X2</h1><h2>Cell</h2><p>X2 battery life 12.5 hours.</p>':'<h2>X20</h2>').'</main>',$html);
    $content_review['intent']=['query'=>$after?'buy X2 near me':'how to use X2','language'=>'en'];
    $content_review['structure']=true;
    $content_review['entities']=['X2','Cell','CELL'];
    $content_review['answer']=['model'=>'X2','subject'=>'battery life','unit'=>'hours'];
    $content_review['topic_map']=$content_review['comparison'];
    if($after){
        $content_review['graph']['pages'][0]['links']=['https://example.org/b','https://example.org/c'];
        $content_review['graph']['pages'][2]['links']=[$url];
    }
    require_once __DIR__.'/MarketReviewCases.php';
    [$extra,$inputs]=marketReviewCase($url,$after);
    $content_review+=$inputs;
    $html=str_replace('</main>',$extra.'</main>',$html);
    return compact('url','html')+['http_evidence'=>['status'=>200,'observed_at'=>'2026-01-01T00:00:00Z','headers'=>[]],
        'page_capture'=>compact('url','content_review')];
}
