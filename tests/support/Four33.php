<?php
declare(strict_types=1);
function four33():array{
    $root='https://example.org/';
    $time='2026-11-06T12:00:00Z';
    $words=fn($n)=>implode(' ',array_map(fn($i)=>"word$i",range(1,$n)));
    $base=['root'=>$root,'observed_at'=>$time,'inventory_complete'=>true];
    $inventory=fn($urls,$complete=true)=>['url_inventory'=>array_replace($base,['inventory_complete'=>$complete,'records'=>array_map(fn($url)=>['url'=>$root.$url],$urls)])];
    $graph=fn($n)=>['site_graph'=>$base+['pages'=>[['url'=>$root,'content_text'=>$words(22)],['url'=>$root.'other','content_text'=>$words($n)]],'edges'=>[]]];
    $html='<html><head><title>Test</title></head><body><a href="/a">A</a><a href="/a#section">again</a><a href="https://other.example/b">B</a></body></html>';
    $links=fn($a,$b)=>['html'=>$html,'link_responses'=>array_values(array_filter([
        $a?['url'=>$root.'a','observed_at'=>$time,'status'=>$a]:null,
        $b?['url'=>'https://other.example/b','observed_at'=>'2026-11-07T12:00:00Z','status'=>$b]:null]))];
    return [
        'duplicates'=>$inventory(['a','a','a','a?q=2','A']),
        'unique'=>$inventory(['a','a?q=2','A']),
        'partial'=>$inventory(['a'],false),
        'threshold'=>$graph(27),'below'=>$graph(28),'short'=>$graph(19),'identical'=>$graph(22),
        'missing'=>$links(410,404),'external'=>$links(200,404),'unresolved'=>$links(403,503),
        'absent'=>$links(null,200),'restored'=>$links(204,200)
    ];
}
