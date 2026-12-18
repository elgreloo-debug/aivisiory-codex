<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Audit\DiagnosticReport as D;
function crawlCheck(bool $ok,string $key):void{
 if(!$ok)throw new RuntimeException($key);
}
$url='https://large.example/new';
$at='2025-01-01T00:00:00Z';
$file=['status'=>200,'observed_at'=>$at];
$html='<html><head><title>Example</title></head><body><h1>Example</h1></body></html>';
$block="User-agent: *\nDisallow: /new";
$allow=$block."\nUser-agent: Googlebot\nAllow: /new";
$ns='xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
$entry="<url><loc>$url</loc></url>";
$xml="<urlset $ns>$entry</urlset>";
$index="<sitemapindex $ns><sitemap><loc>https://large.example/map.xml</loc></sitemap></sitemapindex>";
$o='OBSERVED';$r='NEEDS_REVIEW';$u='NOT_MEASURED';
$cases=[
 [$block,$xml,$r,$o,$r,true],
 [$allow,$xml,$o,$o,$o,false],
 [null,$xml,null,$o,$r,null],
 [$allow,null,$o,null,null,null],
 [$block,$index,$r,$o,$u,null],
 [$allow,"<urlset $ns/>",$o,$r,$u,null],
 [$allow,"<urlset $ns><bad/></urlset>",$o,$r,$u,null],
 [$allow,'<bad',$o,$r,$u,null],
 [$allow,'<!DOCTYPE x>'.$xml,$o,$u,$u,null],
 [$allow,str_replace('/new','/other',$xml),$o,$o,$r,null],
 [$allow,"<urlset $ns>$entry$entry</urlset>",$o,$o,$r,false],
 [$allow,str_replace('</url>','<lastmod>2025-02-30</lastmod></url>',$xml),$o,$r,$r,false],
 [429,$xml,$u,$o,$r,null],
 [404,$xml,$r,$o,$r,null],
 [$allow,503,$o,$u,$u,null],
 [$allow,"<urlset $ns>$entry<url><loc>/bad</loc></url></urlset>",$o,$r,$r,false],
 [$allow,str_replace('large.example','other.example',$xml),$o,$o,$r,null],
];
foreach($cases as $n=>[$robots,$map,$a,$b,$c,$conflict]){
 $input=[];
 foreach(['robots'=>$robots,'sitemap'=>$map] as $key=>$body){
  if($body!==null)$input[$key]=(is_int($body)?['status'=>$body]:['body'=>$body])+$file;
 }
 $reports[$n]=D::build($html,$url,7,'en',[],$input);
 $data=['html'=>$html,'crawl_evidence'=>$input];
 foreach(['en'=>['Listed but blocked','URL listed and allowed','XML parsed'],'ru'=>['Адрес в карте заблокирован','Адрес в карте доступен для обхода','XML прочитан'],'ua'=>['Адресу в карті заблоковано','Адреса в карті доступна для обходу','XML прочитано']] as $lang=>$phrases){
  $result=Executor::run('page_seo',$data,7,$lang,['url'=>$url]);
  $checks=array_column($result['checks'],null,'code');
  foreach(['A05'=>$a,'A06'=>$b,'A32'=>$c] as $id=>$status){
   crawlCheck(($checks[$id]['status']??null)===$status,"$n $id");
   if($status!==null)crawlCheck($checks[$id]['observed_at']===$at&&$checks[$id]['source']==='USER_IMPORTED_DATA',"$n source");
  }
  crawlCheck(($checks['A32']['evidence']['listed_but_blocked']??null)===$conflict,"$n conflict");
  if($n>1)break;
  $saved=['id'=>1,'created_at'=>'2026-12-18 00:00:00','result'=>$result];
  $view=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES,'UTF-8');
  $tmp=tempnam(sys_get_temp_dir(),'crawl');
  try{
   file_put_contents($tmp,Pdf::render($saved,$lang));
   $lines=[];exec('pdftotext -enc UTF-8 '.escapeshellarg($tmp).' -',$lines,$exit);
   crawlCheck(!$exit,'pdftotext');$pdf=preg_replace('/\s+/u',' ',implode(' ',$lines));
  }finally{unlink($tmp);}
  foreach([$phrases[$n],$phrases[2],$checks['A05']['recommendation'],$at] as $term)
   crawlCheck(str_contains($pdf,$term)&&str_contains($view,$term),"$lang $term");
  foreach(['robots_rules_not_actual','single_provided_XML','one_file_not_complete','single_file_no_remote','listed_but_blocked','capture_url','robots_sha256','invalid_lastmod','matched_rule'] as $key)
   crawlCheck(!str_contains($pdf,$key),$key);
 }
}
foreach([['url'=>'https://wrong.example/robots.txt'],['observed_at'=>'2999-01-01T00:00:00Z']] as $bad){
 try{D::build($html,$url,7,'en',[],['robots'=>$bad+$file]);throw new RuntimeException('bad capture accepted');}catch(InvalidArgumentException){}
}
crawlCheck(in_array("SITEMAP_CONSISTENCY",D::compare($reports[0],$reports[2])["not_measured_now"],true),"lost robots is not a fix");
$delta=D::compare($reports[0],$reports[1]);
foreach(['ROBOTS_ACCESS','SITEMAP_CONSISTENCY'] as $key)crawlCheck(in_array($key,$delta['resolved_issues'],true),$key);
crawlCheck(in_array('SITEMAP_FORMAT',D::compare($reports[7],$reports[1])['resolved_issues'],true),'format');
echo "PASS A05 A06 A32, 17 cases, two invalid captures, reanalysis, six HTML and PDF reports EN RU UA\n";
