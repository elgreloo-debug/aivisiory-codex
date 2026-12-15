<?php
declare(strict_types=1);
ob_start();
require_once getcwd().'/tests/support/LargeDatasetFixture.php';
require_once getcwd().'/tests/support/PdfUnicodeText.php';
require_once getcwd().'/src/ServiceWorkbench/Store.php';
require_once getcwd().'/src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,Pdf};
$fixture=new LargeDatasetFixture();
$db=$fixture->db;
$tenant=$fixture->tenant;
$user=$fixture->user;
$project=$fixture->projects[0];
// Expected HTML candidates and raw query lengths for the supplied page URLs.
$cases=[
 'mixed'=>['https://large.example/atlas?a=1&b=2','<img src="http://assets.example/a.png" alt="a"><img src="HTTP://assets.example/b.png" alt="b">',2,true,7],
 'secure'=>['https://large.example/atlas','<img src="https://assets.example/a.png" alt="a">',0,false,0],
 'relative'=>['https://large.example/relative?ref=%20','<img src="//assets.example/a.png" alt="a"><img src="/b.png" alt="b">',0,true,7],
 'cleartext'=>['http://large.example/plain','<img src="http://assets.example/a.png" alt="a">',0,false,0],
 'empty-query'=>['https://large.example/empty?#fragment','',0,false,0],
];
$seen=[];
try {
 $insert=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
 $urls=[];
 foreach($cases as $case=>[$url]){
  $insert->execute([$tenant,$project,$url,hash('sha256',$url,true)]);
  $urls[$case]=(int)$db->lastInsertId();
 }
 foreach(['en','ru','ua'] as $lang) {
  foreach($cases as $case=>[$url,$body,$mixed,$hasQuery,$length]) {
   $urlId=$urls[$case];
   $html='<!doctype html><html lang="en"><head><title>Atlas</title></head><body><h1>Atlas</h1>'.$body.'</body></html>';
   $data=['html'=>$html];
   $key=bin2hex(random_bytes(16));
   $save=Store::save($db,$tenant,$user,$project,'page_seo',$data,$key,$lang,$urlId);
   $id=$save['report_id'];
   $report=Store::get($db,$tenant,$user,$project,$id);
   $result=$report['result'];
   $measurements=$result['detail']['html_factor_observations'];
   $expected=[
    'A11'=>[$mixed>0?'NEEDS_REVIEW':'OBSERVED',['http_on_https_candidates'=>$mixed]],
    'A13'=>['OBSERVED',['has_query'=>$hasQuery,'query_length'=>$length]],
   ];
   foreach($expected as $fid=>[$status,$counts]){
    $factor=$measurements[$fid]??[];
    if(($factor['status']??null)!==$status||$factor['source']!=='HTML_ONLY'||$factor['limitation']==='')throw new RuntimeException("$lang $case $fid status ".json_encode($factor));
    foreach($counts as $field=>$count)if(($factor['evidence'][$field]??null)!==$count)throw new RuntimeException("$lang $case $fid $field ".json_encode($factor['evidence']));
    $rec=$factor['recommendation'];
    $allowed=match($status){'OBSERVED'=>['VERIFY_CONTEXT'],'NOT_MEASURED'=>['COLLECT_EVIDENCE'],default=>['MANUAL_REVIEW','EVIDENCE_BASED_REVIEW']};
    if(!in_array($rec['type'],$allowed,true)||trim($rec['text'])==='')throw new RuntimeException("$lang $case $fid advice ".json_encode($rec));
   }
   $repeat=Store::save($db,$tenant,$user,$project,'page_seo',$data,$key,$lang,$urlId);
   if(!$repeat['replayed']||$repeat['report_id']!==$id)throw new RuntimeException('REPLAY');
   $seen[]=$id;
   $text=PdfUnicodeText::extract(Pdf::render($report,$lang));
   file_put_contents(__DIR__."/logs/schema-$lang-$case-pdf.txt",$text);
   if(!str_contains($text,match($lang){'ru'=>'Отчёт сервиса','ua'=>'Звіт сервісу',default=>'Service report'}))throw new RuntimeException('PDF_LANGUAGE');
   foreach(['A11','A13'] as $fid)if(!str_contains($text,$fid))throw new RuntimeException('PDF_FACTOR '.$fid);
   echo "$lang $case saved, evidence/advice checked, replayed, PDF extracted\n";
  }
 }
 $history=Store::page($db,$tenant,$user,$project,1,'page_seo')['items'];
 if(array_map('intval',array_column($history,'id'))!==array_reverse($seen))throw new RuntimeException('HISTORY_OR_DUPLICATES');
 echo "PASS 15 persisted reports and 15 replays without duplicates\n";
 if(in_array('--http',$argv,true)){
  ini_set('session.use_cookies','0');
  session_cache_limiter('');
  session_start(\AIVisiory\Security\Security::sessionOptions(false));
  $sid=session_id();
  $_SESSION=['tenant_id'=>$tenant,'user_id'=>$user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
  session_write_close();
  $socket=stream_socket_server('tcp://127.0.0.1:0');
  $address=stream_socket_get_name($socket,false);
  fclose($socket);
  $server=proc_open([PHP_BINARY,'-S',$address,'-t','public','scripts/dev_router.php'],[0=>['file','/dev/null','r'],1=>['file',__DIR__.'/logs/schema-http-server.log','a'],2=>['file',__DIR__.'/logs/schema-http-server.log','a']],$pipes);
  try{
   echo json_encode(['base'=>'http://'.$address,'sid'=>$sid,'project'=>$project,'reports'=>$seen],JSON_THROW_ON_ERROR)."\n";
   ob_end_flush();
   flush();
   fgets(STDIN);
  }finally{
   proc_terminate($server);
   proc_close($server);
   session_start();
   $_SESSION=[];
   session_destroy();
  }
 }
}finally{
 foreach(['service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);
 $fixture->cleanup();
}
