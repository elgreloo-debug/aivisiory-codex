<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{DeclineContentContext as C,Executor as E};
$context=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
$history=[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]];$n=0;
$bad=['a%','a%0','a%ZZ','a%2G','a<bad>','a"b','a{b}','a|b','a^b','a`b','a\\b',"a\tb","a\nb","a\0b",'a b','a#fragment'];
$good=['https://example.com/a%20b','https://example.com/a%3Cb%3E','https://example.com/a%7Cb?x=%25','https://example.com/Path?X=A&x=a','http://example.com:8080/','https://example.com/a%2fb','https://example.com/a%2Fb'];
$good[]='https://example.com/'.str_repeat('a',2048-strlen('https://example.com/'));
foreach(['en','ru','uk','ua'] as $lang){
 foreach([null,[],42,'','https://example.com/'.str_repeat('a',2049-strlen('https://example.com/'))] as $url){
  try{C::validate(array_replace($context,['page_url'=>$url]));throw new LogicException('INVALID_TYPE_OR_LENGTH_ACCEPTED');}
  catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_CONTENT_CONTEXT')throw $e;$n++;}
 }
 foreach($bad as $tail){$c=array_replace($context,['page_url'=>'https://example.com/'.$tail]);
  try{E::run('decline_detection',['history'=>$history,'content_context'=>$c],7,$lang);throw new LogicException('INVALID_URL_ACCEPTED');}
  catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_CONTENT_CONTEXT')throw $e;$n++;}
 }
 foreach($good as $url){$c=array_replace($context,['page_url'=>$url]);$r=E::run('decline_detection',['history'=>$history,'content_context'=>$c],7,$lang);
  if($r['detail']['content_context']['page_url']!==$url||$r['detail']['alerts'][0]['content_context']['page_url']!==$url||$r['detail']['alerts'][0]['change_percent']!=-50)throw new RuntimeException('VALID_IDENTITY_CHANGED');$n++;
 }
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'URI syntax and exact identity; no reachability or source authenticity claim']).PHP_EOL;
