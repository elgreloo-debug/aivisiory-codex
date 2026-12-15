<?php
declare(strict_types=1);
ob_start();
require_once getcwd().'/tests/support/LargeDatasetFixture.php';
require_once getcwd().'/tests/support/PdfUnicodeText.php';
require_once getcwd().'/src/ServiceWorkbench/Store.php';
require_once getcwd().'/src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,Pdf};
require_once getcwd().'/src/Seo/PageReportPipeline.php';
use AIVisiory\Seo\PageReportPipeline;
$fixture=new LargeDatasetFixture();
$db=$fixture->db;
$tenant=$fixture->tenant;
$user=$fixture->user;
$project=$fixture->projects[0];
$url='https://large.example/metadata-test';
// Brand, title markup, expected status, checked count, matching count, mismatched fields.
$cases = [
 'unicode-match'=>['АвтоНова-Д','<title>АВТОНОВА-Д | Каталог</title><meta property="og:title" content="АвтоНова-Д"><meta name="twitter:title" content="(АвтоНова-Д)">','OBSERVED',3,3,[]],
 'combining-mark'=>['AND',"<title>AND\u{0301}</title><meta property=\"og:title\" content=\"(AND)\">",'NEEDS_REVIEW',2,1,['html_title']],
 'substring'=>['AND','<title>CANDY</title>','NEEDS_REVIEW',1,0,['html_title']],
 'brand-absent'=>[null,'<title>AND</title>','NOT_MEASURED',1,null,[]],
 'titles-absent'=>['AND','','NOT_MEASURED',0,0,[]],
];
$seen=[];
try {
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,hash('sha256',$url,true)]);
 $urlId=(int)$db->lastInsertId();
 foreach(['en','ru','ua'] as $lang) {
  foreach($cases as $case=>[$brand,$head,$status,$checked,$matched,$mismatched]) {
   $html='<!doctype html><html lang="en"><head>'.$head.'</head><body><article><h1>Atlas</h1></article></body></html>';
   $data=['html'=>$html];
   if($brand!==null)$data['brand_reference']=$brand;
   $key=bin2hex(random_bytes(16));
   $save=Store::save($db,$tenant,$user,$project,'page_seo',$data,$key,$lang,$urlId);
   $id=$save['report_id'];
   $report=Store::get($db,$tenant,$user,$project,$id);
   $result=$report['result'];
   $measurements=$result['detail']['html_factor_observations'];
   $expected=['checked_title_declarations'=>$checked,'matching_title_declarations'=>$matched,
              'nonmatching_title_fields'=>$mismatched,'brand_reference_supplied'=>$brand!==null];
   $pipeline=PageReportPipeline::analyze($html,$url,200,null,$brand);
   foreach([$pipeline['factor_evidence']['factors']['G15'], $measurements['G15']] as $factor){
    if($factor['status']!==$status||$factor['source']!=='HTML_ONLY'||$factor['limitation']==='')throw new RuntimeException("$lang $case status ".json_encode($factor));
    foreach($expected as $field=>$value){
     if(!array_key_exists($field,$factor['evidence'])||$factor['evidence'][$field]!==$value)throw new RuntimeException("$lang $case $field ".json_encode($factor['evidence']));
    }
   }
   $types=['OBSERVED'=>'VERIFY_CONTEXT','NOT_MEASURED'=>'COLLECT_EVIDENCE','NEEDS_REVIEW'=>'EVIDENCE_BASED_REVIEW'];
   if($measurements['G15']['recommendation']['type']!==$types[$status])throw new RuntimeException("$lang $case advice ".json_encode($measurements['G15']['recommendation']));
   $repeat=Store::save($db,$tenant,$user,$project,'page_seo',$data,$key,$lang,$urlId);
   if(!$repeat['replayed']||$repeat['report_id']!==$id)throw new RuntimeException('REPLAY');
   $seen[]=$id;
   $text=PdfUnicodeText::extract(Pdf::render($report,$lang));
   file_put_contents(__DIR__."/logs/schema-$lang-$case-pdf.txt",$text);
   if(!str_contains($text,match($lang){'ru'=>'Отчёт сервиса','ua'=>'Звіт сервісу',default=>'Service report'}))throw new RuntimeException('PDF_LANGUAGE');
   foreach(['G15'] as $fid)if(!str_contains($text,$fid))throw new RuntimeException('PDF_FACTOR '.$fid);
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
