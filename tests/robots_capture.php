<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Audit\DiagnosticReport as D;
function ensureRobots(bool $ok,string $label):void{
 if(!$ok)throw new RuntimeException($label);
}
$url='https://large.example/new';
$at='2025-01-01T12:00:00Z';
$cases=[
 [['googlebot: none'],'all','ISSUE','ISSUE','index/noindex, follow/nofollow'],
 [['bingbot: none','INDEX, FOLLOW'],'all','PASS','PASS',''],
 [['noindex'],'','ISSUE','NOT_MEASURED',''],
 [['otherbot: noindex, none'],'index','NOT_MEASURED','NOT_MEASURED',''],
 [['max-snippet: 10, noindex'],'none','ISSUE','PASS',''],
 [['follow'],'nofollow','NOT_MEASURED','ISSUE','follow/nofollow'],
 [['none'],'follow','ISSUE','ISSUE','follow/nofollow'],
 [['noindexing'],'index','NOT_MEASURED','NOT_MEASURED',''],
 [['nofollow'],'index','NOT_MEASURED','NOT_MEASURED',''],
 [['index','googlebot: noindex'],'','ISSUE','ISSUE','index/noindex'],
 [['bingbot: noindex, googlebot: index'],'noindex','PASS','ISSUE','index/noindex'],
 [[], 'none','NOT_MEASURED','NOT_MEASURED',''],
 [[''],'all','NOT_MEASURED','NOT_MEASURED',''],
 [['all'],'none','PASS','ISSUE','index/noindex, follow/nofollow']
];
foreach($cases as $n=>[$header,$meta,$a,$b,$pairs]){
 $html='<html><head><title>A</title>'.($meta?'<meta name="googlebot" content="'.$meta.'">':'').'</head><body><h1>A</h1></body></html>';
 $capture=['status'=>200,'observed_at'=>$at,'headers'=>['X-Robots-Tag'=>$header]];
 $reports[$n]=D::build($html,$url,7,'en',$capture);
 $rows=array_column($reports[$n]['checks'],null,'code');
 foreach(['HTTP_ROBOTS'=>$a,'HTTP_META_CONFLICT'=>$b] as $key=>$status){
  ensureRobots($rows[$key]['status']===$status&&$rows[$key]['source']==='USER_SUPPLIED_HTTP_CAPTURE'&&$rows[$key]['evidence']['observed_at']===$at,"$n $key");
  ensureRobots(in_array($key,array_column(array_column($reports[$n]['recommendations'],'evidence'),'rule'),true)===($status==='ISSUE'),"recommendation $n $key");
 }
 ensureRobots($rows['HTTP_META_CONFLICT']['evidence']['opposing_rules']===$pairs,"pairs $n");
 if($n>1)continue;
 foreach(['en'=>'A35 · HTTP and HTML rules','ru'=>'A35 · Правила HTTP и HTML','ua'=>'A35 · Правила HTTP та HTML'] as $lang=>$title){
  $r=Executor::run('page_seo',['html'=>$html,'http_evidence'=>$capture],7,$lang,['url'=>$url]);
  $saved=['id'=>42,'created_at'=>'2026-12-18 00:00:00','result'=>$r];
  $view=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES,'UTF-8');
  $view=str_replace("\\/","/",$view);
  $file=tempnam(sys_get_temp_dir(),'robots');
  try{
   file_put_contents($file,Pdf::render($saved,$lang));
   $lines=[];exec('pdftotext -enc UTF-8 '.escapeshellarg($file).' -',$lines,$exit);
   ensureRobots($exit===0,"PDF $lang");$pdf=preg_replace('/\s+/u',' ',implode(' ',$lines));
  }finally{unlink($file);}
  foreach(['A04 · X-Robots-Tag',$title,$at,$pairs] as $term)ensureRobots(str_contains($pdf,$term)&&str_contains($view,$term),"$lang $term");
  foreach(['header_directives','meta_directives','opposing_rules','bingbot'] as $field)ensureRobots(!str_contains($pdf,$field),$field);
 }
}
foreach(['HTTP_ROBOTS','HTTP_META_CONFLICT'] as $key){
 ensureRobots(in_array($key,D::compare($reports[0],$reports[1])['resolved_issues'],true),'resolved');
 ensureRobots(in_array($key,D::compare($reports[0],$reports[11])['not_measured_now'],true),'lost evidence');
}
echo "PASS A04 A35, 14 cases, reanalysis, six HTML and PDF reports EN RU UA\n";
