<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/GroqExecutionPresentation.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$out=$argv[1]??'';
if(!is_dir($out))throw new RuntimeException('TEST_DIRECTORY_REQUIRED');
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$ids=[];$results=[];
$at='2026-10-01T12:00:00Z';$url='https://large.example/a';
$period=['start'=>'2026-10-01','end'=>'2026-10-02'];
$link=['target_url'=>$url,'source_url'=>'https://news.example/one','anchor'=>'Blue chair','nofollow'=>false];
$answer=['provider'=>'fixture','model'=>'offline','observed_at'=>$at,'prompt'=>'Which chair?','answer'=>'Крісло Blue Chair.','citations'=>[$url,$url]];
$g=['date'=>'2026-10-01','query'=>'blue chair','country'=>'ua','device'=>'mobile','url'=>$url,'impressions'=>10,'clicks'=>2,'position'=>3];
$key=['keyword'=>'Blue chair','volume'=>450,'difficulty'=>72];
$cases=[
 'backlinks'=>['observed_at'=>$at,'target_url'=>$url,'rows'=>[$link,['source_url'=>'https://news.example/two','anchor'=>'BLUE   CHAIR','nofollow'=>true]+$link,['source_url'=>'https://shop.news.example/three','anchor'=>'','nofollow'=>null]+$link,['source_url'=>'https://shop.news.example/four','target_url'=>$url]]],
 'keyword_recommendations'=>$period+['rows'=>[$key,['keyword'=>'Red chair','volume'=>0],['keyword'=>'Green chair','difficulty'=>0]]],
 'ai_mentions'=>['entity'=>'Blue Chair','responses'=>[$answer,['answer'=>'Blue Chairlift','citations'=>[]]+$answer]],
 'cannibalization'=>$period+['rows'=>[$g,['url'=>'https://large.example/b','query'=>'BLUE CHAIR']+$g]],
 'mobile'=>['observed_at'=>$at,'viewport_width'=>360,'content_width'=>410]
];
$after=[
 'backlinks'=>['rows'=>[['source_url'=>'https://only.example/x','target_url'=>$url]]]+$cases['backlinks'],
 'keyword_recommendations'=>$period+['rows'=>[['keyword'=>'Blue chair','volume'=>0,'difficulty'=>100]]],
 'ai_mentions'=>['responses'=>[['answer'=>'Blue Chairlift','citations'=>[]]+$answer]]+$cases['ai_mentions'],
 'cannibalization'=>$period+['rows'=>[$g,['date'=>'2026-10-02','url'=>'https://large.example/b']+$g]],
 'mobile'=>['content_width'=>360]+$cases['mobile']
];
$expected=[
 'backlinks'=>['F01'=>['backlinks'=>4,'follow_links'=>1,'nofollow_links'=>1,'unknown_relation_links'=>2],
 'F02'=>['referring_hosts'=>['news.example'=>2,'shop.news.example'=>2],'distinct_referring_hosts'=>2],
 'F05'=>['anchor_counts'=>[''=>1,'blue chair'=>2],'distinct_anchor_labels'=>2,'unknown_anchor_links'=>1]],
 'keyword_recommendations'=>['J15'=>['keyword_volumes'=>['Blue chair'=>450,'Green chair'=>null,'Red chair'=>0]],
 'J18'=>['keyword_difficulties'=>['Blue chair'=>72,'Green chair'=>0,'Red chair'=>null]]],
 'ai_mentions'=>['G20'=>['observations'=>2,'entity_matches'=>1,'entity_match_rate_percent'=>50],
 'G21'=>['listed_citations'=>1,'responses_with_citations'=>1]],
 'cannibalization'=>array_fill_keys(['B26','E12','P07'],['overlap_contexts'=>1,'queries_with_multiple_pages'=>1]),
 'mobile'=>['I01'=>['horizontal_overflow'=>true,'viewport_width'=>360,'content_width'=>410]]
];
$updated=[
 'backlinks'=>['F01'=>['backlinks'=>1,'follow_links'=>0,'nofollow_links'=>0,'unknown_relation_links'=>1],
 'F02'=>['distinct_referring_hosts'=>1],'F05'=>['distinct_anchor_labels'=>0,'unknown_anchor_links'=>1]],
 'keyword_recommendations'=>['J15'=>['keyword_volumes'=>['Blue chair'=>0]],'J18'=>['keyword_difficulties'=>['Blue chair'=>100]]],
 'ai_mentions'=>['G20'=>['entity_matches'=>0,'entity_match_rate_percent'=>0],'G21'=>['listed_citations'=>0,'responses_with_citations'=>0]],
 'cannibalization'=>array_fill_keys(['B26','E12','P07'],['overlap_contexts'=>0,'queries_with_multiple_pages'=>1]),
 'mobile'=>['I01'=>['horizontal_overflow'=>false,'viewport_width'=>360,'content_width'=>360]]
];
$bad=['backlinks'=>[['rows'=>[$link,$link]],['rows'=>[['target_url'=>'https://wrong.example']+$link]],['rows'=>[['nofollow'=>1]+$link]]],
 'keyword_recommendations'=>[['rows'=>[$key,$key]],['rows'=>[['difficulty'=>101]+$key]],['rows'=>[['volume'=>-1]+$key]]],
 'ai_mentions'=>[['responses'=>[$answer,$answer]],['responses'=>[['citations'=>['bad']]+$answer]]],
 'cannibalization'=>[['rows'=>[$g,$g]],['rows'=>[['date'=>'2025-01-01']+$g]]],
 'mobile'=>[['viewport_width'=>0],['content_width'=>-1],['observed_at'=>'not-a-date']]];
$cases['keyword_research']=$cases['keyword_recommendations'];
$after['keyword_research']=$after['keyword_recommendations'];
$expected['keyword_research']=$expected['keyword_recommendations'];
$updated['keyword_research']=$updated['keyword_recommendations'];
$bad['keyword_research']=$bad['keyword_recommendations'];
function requireImported(bool $ok,string $reason):void{if(!$ok)throw new LogicException($reason);}
try{
 foreach($cases as $service=>$input){
  $save=static fn($data,$token)=>Store::save($db,$f->tenant,$f->user,$p,$service,$data+['_input_origin'=>'USER_IMPORTED'],$token);
  foreach($bad[$service] as $invalid){
   try{$save($invalid+$input,bin2hex(random_bytes(16)));throw new LogicException('Invalid accepted '.$service);}
   catch(InvalidArgumentException $e){}
  }
  $phases=['before'=>$input,'after'=>$after[$service]];
  if($service!=='mobile')$phases['empty']=[($service==='ai_mentions'?'responses':'rows')=>[]]+$input;
  foreach($phases as $phase=>$data){
   $key=bin2hex(random_bytes(16));$saved=$save($data,$key);$again=$save($data,$key);
   requireImported($again['replayed']&&$saved['report_id']===$again['report_id']&&!in_array($saved['report_id'],$ids,true),'replay');
   $ids[$service.'-'.$phase]=$saved['report_id'];
  }
 }
 $count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$count->execute([$p]);
 requireImported((int)$count->fetchColumn()===count($ids),'unexpected writes');
 foreach($ids as $name=>$id){
  [$service,$phase]=explode('-',$name);
  $row=Store::get($db,$f->tenant,$f->user,$p,$id);
  $checks=array_column($row['result']['checks'],null,'code');
  if($phase==="empty"&&$service!=="cannibalization"){
   requireImported($row["result"]["status"]==="NEEDS_DATA"&&!$checks&&!$row["result"]["recommendations"],$name." empty");
   $results[$name]=[];continue;
  }
  foreach(($phase==='before'?$expected:$updated)[$service] as $code=>$values){
   $check=$checks[$code]??[];
   $status=$phase==='empty'||($phase==='after'&&$code==='F05')?'NOT_MEASURED':
    ($phase==='before'&&in_array($service,['mobile','cannibalization'],true)?'NEEDS_REVIEW':'OBSERVED');
   requireImported(($check['source']??null)==='USER_IMPORTED_DATA'&&$check['status']===$status,$name.' '.$code);
   if($phase==='empty')$values=['overlap_contexts'=>0,'queries_with_multiple_pages'=>0];
   foreach($values as $field=>$value){$actual=$check["evidence"][$field]??null;if(is_array($actual)&&is_array($value)){ksort($actual);ksort($value);}requireImported($actual===$value,$name.' '.$field.' '.json_encode($check["evidence"]));}
   $results[$name][$code]=[$status,$values];
  }
  foreach(['en','ru','uk'] as $lang){
   file_put_contents("$out/$name-$lang.html",View::render($row,$lang));
   file_put_contents("$out/$name-$lang.pdf",Pdf::render($row,$lang));
  }
 }
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
 foreach($ids as $id){
  try{Store::get($db,$f->tenant,$f->user,$p,$id);throw new LogicException('REVOKED_ACCESS');}
  catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 }
 echo json_encode($results,JSON_THROW_ON_ERROR);
}finally{
 $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();
}
