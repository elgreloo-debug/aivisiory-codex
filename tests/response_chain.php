<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
function assertChain(bool $valid,string $name):void{
 if(!$valid)throw new RuntimeException($name);
}
$url='https://large.example/new';$at='2025-01-01T00:00:00Z';
$html='<html><head><title>Example</title></head><body><h1>Test</h1></body></html>';
$hop=static fn(int $s,?string $to=null,string $path='/new')=>['url'=>'https://large.example'.$path,'status'=>$s]+($to===null?[]:['location'=>$to]);
$run=static fn(array $hops,string $lang='en',string $when='2025-01-01T00:00:00Z')=>Executor::run('page_seo',['html'=>$html,'crawl_evidence'=>['redirects'=>['observed_at'=>$when,'hops'=>$hops]]],7,$lang,['url'=>$url]);
$o='OBSERVED';$u='NOT_MEASURED';$r='NEEDS_REVIEW';
$cases=[
 [[$hop(302,'https://LARGE.example:443/new#part'),$hop(503)],$r,$r,$r,true,1],
 [[$hop(301,'/a'),$hop(200,null,'/a')],$o,$o,$o,false,0],
 [[$hop(302,'/a')],$r,$u,$u,null,0],
 [[$hop(307)],$r,$u,$u,null,0],
 [[$hop(308,'/new')],$r,$r,$u,true,0],
 [[$hop(304)],$o,$o,$o,false,0],
 [[$hop(404)],$o,$o,$r,false,1],
 [[$hop(502)],$o,$o,$r,false,1],
 [[$hop(103)],$r,$u,$u,null,0],
 [[$hop(303,'?k=1'),$hop(200,null,'/new?k=1')],$o,$o,$o,false,0],
 [[$hop(302,'/a'),$hop(307,'/b','/a'),$hop(308,'/c','/b'),$hop(204,null,'/c')],$r,$o,$o,false,0],
 [[$hop(301,'/a'),$hop(302,'/new','/a')],$r,$r,$u,true,0],
];
foreach($cases as $n=>[$hops,$chain,$loop,$error,$repeated,$count]){
 foreach(['en'=>['Repeated URL','No repeated URL'],'ru'=>['Повтор адреса','В снимке нет повторов'],'ua'=>['Повтор адреси','У знімку немає повторів']] as $lang=>$words){
  $result=$run($hops,$lang);$checks=array_column($result['checks'],null,'code');
  foreach(['A08'=>$chain,'A09'=>$loop,'A26'=>$error] as $key=>$expected){
   $c=$checks[$key];
   assertChain($c['status']===$expected&&$c['source']==='USER_SUPPLIED_CRAWL_CAPTURE'&&$c['observed_at']===$at,"$key $n");
   assertChain($c['evidence']['status_chain']===array_column($hops,'status'),"trace $n");
  }
  assertChain($checks['A09']['evidence']['loop_detected']===$repeated&&$checks['A26']['evidence']['error_response_count']===$count,"evidence $n");
  if($n>1)break;
  $saved=['id'=>55,'result'=>$result,'created_at'=>'2026-12-18 00:00:00'];
  $view=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES,'UTF-8');
  $tmp=tempnam(sys_get_temp_dir(),'chain');
  try{
   file_put_contents($tmp,Pdf::render($saved,$lang));$lines=[];
   exec('pdftotext -enc UTF-8 '.escapeshellarg($tmp).' -',$lines,$exit);
   assertChain(!$exit,'PDF');$pdf=preg_replace('/\s+/u',' ',implode(' ',$lines));
  }finally{unlink($tmp);}
  foreach([$at,$words[$n],$checks['A08']['recommendation'],$checks['A26']['recommendation']] as $term)
   assertChain(str_contains($pdf,$term)&&str_contains($view,$term),"$lang $term");
  foreach(['error_response_count','status_chain','complete_capture','redirect_hops','loop_detected'] as $field)assertChain(!str_contains($pdf,$field),$field);
  $stored[$n][$lang]=$saved;
 }
}
foreach(['en','ru','ua'] as $lang){
 $old=$stored[0][$lang]['result']['detail']['response_chain_observations'];
 $new=$stored[1][$lang]['result']['detail']['response_chain_observations'];
 foreach(['A08','A09','A26'] as $key)assertChain($old[$key]['status']===$r&&$new[$key]['status']===$o,'reanalysis');
}
foreach([[$hop(301,'')],[$hop(302,'/a'),$hop(200)],[$hop(200,'/a')],[$hop(200,null,'/other')],array_fill(0,7,$hop(302,'/new'))] as $bad){
 try{$run($bad);throw new RuntimeException('invalid chain accepted');}catch(InvalidArgumentException){}
}
try{$run([$hop(200)],'en','2999-01-01T00:00:00Z');throw new RuntimeException('future accepted');}catch(InvalidArgumentException){}
foreach([200=>$o,302=>$u,404=>$r,500=>$r] as $status=>$expected){
 $result=Executor::run('page_seo',['html'=>$html,'http_evidence'=>['observed_at'=>$at,'status'=>$status]],7,'en',['url'=>$url]);
 $checks=array_column($result['checks'],null,'code');
 assertChain($checks['A26']['status']===$expected&&!isset($checks['A09'])&&!isset($checks['A08']),'single response');
}
echo "PASS A08 A09 A26, 12 chains, six invalid captures, four single responses, six EN RU UA HTML and PDF reports\n";
