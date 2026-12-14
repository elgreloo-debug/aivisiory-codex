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
$url='https://large.example/metadata-test';
$alternate=static fn(string $lang,string $url):string=>'<link rel="alternate" hreflang="'.$lang.'" href="'.$url.'">';
$en=$alternate('en','https://large.example/en/');
$cases=[
 'valid'=>[$en.$alternate('uk','https://large.example/uk/'),2,'OBSERVED','OBSERVED',0],
 'duplicate'=>[$en.$alternate('en','https://large.example/en-other/'),2,'NEEDS_REVIEW','NEEDS_REVIEW',1],
 'no-declaration'=>['',0,'NOT_MEASURED','NOT_MEASURED',0],
];
$seen=[];
try {
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,hash('sha256',$url,true)]);
 $urlId=(int)$db->lastInsertId();
 foreach(['en','ru','ua'] as $lang) {
  foreach($cases as $case=>[$head,$count,$a22,$n10,$issues]) {
   $html='<!doctype html><html lang="en"><head>'.$head.'</head><body>' . '<p>Atlas</p>' . '</body></html>';
   $data=['html'=>$html];
   $key=bin2hex(random_bytes(16));
   $save=Store::save($db,$tenant,$user,$project,'page_seo',$data,$key,$lang,$urlId);
   $id=$save['report_id'];
   $report=Store::get($db,$tenant,$user,$project,$id);
   $result=$report['result'];
   $measurements=$result['detail']['html_factor_observations'];
   $expected=[
    'A22'=>[$a22,'hreflang_entries',$count],
    'N10'=>[$n10,'declared_hreflang_links',$count],
   ];
   foreach($expected as $fid=>[$status,$field,$count]){
    $factor=$measurements[$fid]??[];
    if(($factor['status']??null)!==$status||$factor['source']!=='HTML_ONLY'||$factor['limitation']==='')throw new RuntimeException("$lang $case $fid status ".json_encode($factor));
    if(($factor['evidence'][$field]??null)!==$count)throw new RuntimeException("$lang $case $fid $field");
    $advice=$factor['recommendation']['type']??null;
    $literalAdvice=['OBSERVED'=>['VERIFY_CONTEXT'],'NOT_MEASURED'=>['COLLECT_EVIDENCE'],'NEEDS_REVIEW'=>[$fid==='N10'?'EVIDENCE_BASED_REVIEW':'MANUAL_REVIEW']][$status];
    if(!in_array($advice,$literalAdvice,true))throw new RuntimeException("$lang $case $fid advice ".$advice);
   }
   if($measurements['N10']['evidence']['declaration_issues']!==$issues)throw new RuntimeException('issue count');
   if($issues&& !in_array('DUPLICATE_HREFLANG_LANGUAGE',$measurements['A22']['evidence']['declaration_issues'],true))throw new RuntimeException('duplicate issue');
   $repeat=Store::save($db,$tenant,$user,$project,'page_seo',$data,$key,$lang,$urlId);
   if(!$repeat['replayed']||$repeat['report_id']!==$id)throw new RuntimeException('REPLAY');
   $seen[]=$id;
   $text=PdfUnicodeText::extract(Pdf::render($report,$lang));
   file_put_contents(__DIR__."/logs/schema-$lang-$case-pdf.txt",$text);
   if(!str_contains($text,match($lang){'ru'=>'Отчёт сервиса','ua'=>'Звіт сервісу',default=>'Service report'}))throw new RuntimeException('PDF_LANGUAGE');
   foreach(['A22','N10'] as $fid)if(!str_contains($text,$fid))throw new RuntimeException('PDF_FACTOR '.$fid);
   echo "$lang $case saved, evidence/advice checked, replayed, PDF extracted\n";
  }
 }
 $history=Store::page($db,$tenant,$user,$project,1,'page_seo')['items'];
 if(array_map('intval',array_column($history,'id'))!==array_reverse($seen))throw new RuntimeException('HISTORY_OR_DUPLICATES');
 echo "PASS 9 persisted reports and 9 replays without duplicates\n";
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
