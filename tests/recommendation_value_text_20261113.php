<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
use AIVisiory\ServiceWorkbench\{RecommendationValueText as T,Executor,View};
$n=0;function rv(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$values=['impact'=>['traffic'=>null,'conversion'=>null,'revenue'=>null,'status'=>'NOT_ESTIMATED'],'effort'=>['level'=>'REQUIRES_REVIEW','cost'=>null],'confidence'=>['level'=>'CAPTURE_OBSERVATION_ONLY','data_quality'=>'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED'],'dependencies'=>['status'=>'NOT_ASSESSED','items'=>[]],'cost'=>['status'=>'UNKNOWN_NOT_ZERO','currency'=>null,'amount'=>null,'source'=>null],'status'=>'OPEN','source'=>'USER_SUPPLIED_DATA'];
$rec=['service'=>'decline_detection','data_source'=>'USER_SUPPLIED_DATA'];
foreach(['en','ru','uk','ua'] as $lang){
 foreach($values as $key=>$value){$before=serialize($value);$text=T::value($rec,$key,$value,$lang);rv(trim($text)!==''&&preg_match('//u',$text)===1,'nonempty UTF8 '.$lang.' '.$key);rv(!str_contains($text,'{')&&!str_contains($text,'UNKNOWN_NOT_ZERO')&&!str_contains($text,'CAPTURE_OBSERVATION_ONLY'),'readable known state '.$lang.' '.$key);rv(serialize($value)===$before,'immutable value');}
 $cost=T::value($rec,'cost',$values['cost'],$lang);rv(str_contains($cost,match($lang){'ru'=>'не означает нулевую','uk','ua'=>'не означає нульову',default=>'does not mean zero'}),'unknown cost is not zero '.$lang);
 $deps=T::value($rec,'dependencies',$values['dependencies'],$lang);rv(str_contains($deps,match($lang){'ru'=>'не подтверждает отсутствие','uk','ua'=>'не підтверджує відсутність',default=>'does not establish'}),'unknown dependencies not absent '.$lang);
 foreach(['cost'=>array_replace($values['cost'],['amount'=>0,'currency'=>'USD']),'impact'=>$values['impact']+['unexpected'=>0],'confidence'=>['level'=>'UNRECOGNIZED','data_quality'=>'PRIVATE_SENTINEL'],'dependencies'=>['status'=>'NOT_ASSESSED','items'=>['First task']]] as $key=>$value)rv(T::value($rec,$key,$value,$lang)===json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'unrecognized/additional values preserved '.$key);
 foreach([['service'=>'metadata','data_source'=>'USER_SUPPLIED_DATA'],['service'=>'decline_detection','data_source'=>'USER_IMPORTED_AI']] as $other)rv(T::value($other,'cost',$values['cost'],$lang)===json_encode($values['cost'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'other execution scopes unchanged');
 $r=Executor::run('decline_detection',['history'=>[['date'=>'2026-10-01','value'=>100],['date'=>'2026-10-02','value'=>50]]],7,$lang);$before=serialize($r);$html=View::render(['id'=>1,'created_at'=>'2026-11-13 10:00:00','result'=>$r],$lang);$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$x=new DOMXPath($dom);$nodes=$x->query('//dl[@class="recommendation-contract"]//dd');rv($nodes->length===11,'all contract fields retained');foreach($nodes as $node)rv(!str_contains($node->textContent,'{'),'known contract has no raw JSON');rv(serialize($r)===$before,'render preserves source report');
 $r['recommendations'][0]['confidence']=['unknown'=>'<script>window.UNSAFE=1</script>'];$html=View::render(['id'=>1,'created_at'=>'2026-11-13 10:00:00','result'=>$r],$lang);rv(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'unknown fallback HTML escaped');
}
rv(T::value($rec,'cost',$values['cost'],'ua')===T::value($rec,'cost',$values['cost'],'uk'),'UA alias');
rv(T::value($rec,'cost',$values['cost'],'invalid')===T::value($rec,'cost',$values['cost'],'en'),'unknown locale fallback');
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Known decline contract values localized; unknown/zero/other-service values retained; immutable safe HTML EN/RU/UA']).PHP_EOL;
