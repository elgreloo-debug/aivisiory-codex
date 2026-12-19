<?php
declare(strict_types=1);
function six33():array {
 $url='https://example.org/page';
 $cases=[];
 foreach([false,true] as $ok){
  $title=$ok?'Tea':'Page not found';$action=$ok?'/order':'http://example.org/order';
  $script=$ok?'':'<script>if(innerWidth>600)document.querySelector("main").append("Tea");</script>';
  $html='<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.$title.'</title></head>'.
   '<body><main><h1>'.$title.'</h1><form action="'.$action.'"></form></main>'.$script.'</body></html>';
  $desktop=$ok?$html:str_replace('</main>','Tea</main>',$html);
  $v=fn($s,$w)=>['url'=>$url,'html'=>$s,'width'=>$w,'scroll_width'=>$w];
  $cases[$ok?'capture_after':'capture_before']=['url'=>$url,'html'=>$html,
   'http_evidence'=>['status'=>200,'observed_at'=>'2026-01-01T00:00:00Z','headers'=>['x-robots-tag'=>$ok?'index':'noindex']],
   'page_capture'=>['url'=>$url,'robots'=>['url'=>'https://example.org/robots.txt','status'=>200,'body'=>"User-agent: *\nAllow: /"],
    'disabled'=>$v($html,1280),'desktop'=>$v($desktop,1280),'mobile'=>$v($html,360)]];
 }
 $cases['capture_partial']=['url'=>$url,'html'=>'<h1>Tea</h1>','page_capture'=>['url'=>$url]];
 return $cases;
}
