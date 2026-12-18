<?php
declare(strict_types=1);
function graph33():array {
    $root='https://example.org/';
    $page=fn($id)=>['url'=>$root.$id,'content_sha256'=>hash('sha256',$id==='c'?'b':$id)];
    $edge=fn($a,$b)=>['from'=>$root.$a,'to'=>$root.$b];
    $base=['root'=>$root,'observed_at'=>'2026-11-06T12:00:00Z','inventory_complete'=>true,
        'pages'=>array_map($page,['','a','b','c','d','e']),
        'edges'=>[$edge('','a'),$edge('','a'),$edge('a','b'),$edge('c','c'),$edge('d','e'),$edge('e','d')]];
    $fixed=$base;
    $fixed['observed_at']='2026-11-07T12:00:00Z';
    $fixed['edges'][]=$edge('','b');
    $fixed['edges'][]=$edge('b','c');
    $fixed['pages'][3]['content_sha256']=hash('sha256','c');
    $open=$base;
    $open['edges'][]=$edge('b','missing');
    unset($open['pages'][2]['content_sha256']);
    $empty=array_replace($base,['pages'=>[],'edges'=>[]]);
    return compact('base','fixed','open','empty');
}
