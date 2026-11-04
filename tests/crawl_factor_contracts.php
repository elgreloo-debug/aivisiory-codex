<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CrawlFactorEvidence.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\Seo\{CrawlFactorEvidence as C,FactorPresentation as F};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$checks=0;$out=getenv('AIVISIORY_CRAWL_OUT')?:'';
if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')))throw new RuntimeException('INVALID_OUTPUT');
function crawlCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
$url='https://example.org/catalog/part';$at='2026-11-01T00:00:00Z';
$xml='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'.$url.'</loc><lastmod>2026-10-31</lastmod></url></urlset>';
$input=['robots'=>['status'=>200,'observed_at'=>$at,'body'=>"User-agent: *\nDisallow: /catalog\nAllow: /catalog/part\n"],'sitemap'=>['status'=>200,'observed_at'=>$at,'body'=>$xml]];
$f=C::build($input,$url)['factors'];
crawlCheck($f['A05']['status']==='OBSERVED'&&$f['A05']['evidence']['decision']==='ALLOWED','longer allow rule wins');
crawlCheck($f['A05']['evidence']['matched_rule']===['type'=>'allow','pattern'=>'/catalog/part'],'specific matched rule');
crawlCheck($f['A06']['evidence']['entries']===1&&$f['A06']['evidence']['invalid_lastmod']===0&&$f['A06']['status']==='OBSERVED','one valid dated entry');
crawlCheck($f['A32']['evidence']['listed_in_provided_file']===true&&$f['A32']['status']==='OBSERVED','target is in provided urlset');
foreach(['A05'=>'robots','A06'=>'sitemap','A32'=>'sitemap'] as $id=>$kind){crawlCheck($f[$id]['evidence']['content_sha256']===hash('sha256',$input[$kind]['body']),$id.' content binding');crawlCheck($f[$id]['certified']===false&&$f[$id]['source']==='USER_IMPORTED_DATA',$id.' no forged live status');}
foreach(['A02','A17','A33'] as $id)crawlCheck($f[$id]['status']==='NOT_MEASURED',$id.' rules not actual access/index coverage');
$b=$input;$b['robots']['body']="User-agent: *\nDisallow: /\nUser-agent: Googlebot\nAllow: /\n";
crawlCheck(C::build($b,$url)['factors']['A05']['evidence']['matched_group']==='googlebot','specific product group overrides wildcard');
$b=$input;$b['robots']['body']="User-agent: *\nDisallow: /catalog\n";crawlCheck(C::build($b,$url)['factors']['A05']['status']==='NEEDS_REVIEW','disallowed is review, not removal');
$b=$input;$b['robots']['status']=503;crawlCheck(C::build($b,$url)['factors']['A05']['status']==='NOT_MEASURED','503 no fabricated allow');
$b=$input;$b['robots']['status']=429;$limited=C::build($b,$url)['factors']['A05'];crawlCheck($limited['status']==='NOT_MEASURED'&&$limited['evidence']['decision']==='UNREACHABLE','429 is unavailability, not missing robots rules');
$b=$input;$b['robots']['status']=404;crawlCheck(C::build($b,$url)['factors']['A05']['status']==='NEEDS_REVIEW','404 is not a200 capture');
$b=$input;$b['robots']['body']='';crawlCheck(C::build($b,$url)['factors']['A05']['evidence']['decision']==='ALLOWED','empty200 robots has no disallow rules');
$b=$input;$b['sitemap']['body']=str_replace('<lastmod>2026-10-31</lastmod>','<lastmod>2026-02-30</lastmod>',$xml);$f=C::build($b,$url)['factors'];crawlCheck($f['A06']['status']==='NEEDS_REVIEW'&&$f['A32']['evidence']['invalid_lastmod']===1,'impossible date rejected');
$b=$input;$b['sitemap']['body']=str_replace('</urlset>','<url><loc>'.$url.'</loc></url><url><loc>https://other.example/x</loc></url></urlset>',$xml);$f=C::build($b,$url)['factors'];crawlCheck($f['A32']['evidence']['duplicate_entries']===1&&$f['A32']['evidence']['foreign_host_entries']===1&&$f['A32']['status']==='NEEDS_REVIEW','independent duplicate and foreign counts');
$b=$input;$b['sitemap']['body']=str_replace($url,'https://example.org/other',$xml);$f=C::build($b,$url)['factors'];crawlCheck($f['A32']['evidence']['listed_in_provided_file']===false&&$f['A32']['status']==='NEEDS_REVIEW','not in one file is bounded review only');
$b=$input;$b['sitemap']['body']='<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://example.org/child.xml</loc></sitemap></sitemapindex>';$f=C::build($b,$url)['factors'];crawlCheck($f['A06']['status']==='OBSERVED'&&$f['A32']['status']==='NOT_MEASURED','index is not fetched recursively');
$b=$input;$b['sitemap']['body']='<!DOCTYPE x [<!ENTITY x SYSTEM "file:///etc/passwd">]><urlset>&x;</urlset>';crawlCheck(C::build($b,$url)['factors']['A06']['status']==='NOT_MEASURED','unsafe XML not parsed or counted');
$b=$input;$b['sitemap']['status']=404;foreach(['A06','A32'] as $id)crawlCheck(C::build($b,$url)['factors'][$id]['status']==='NOT_MEASURED',$id.' unavailable file unknown');
$b=$input;$b['sitemap']['url']='https://other.example/sitemap.xml';try{C::build($b,$url);throw new LogicException('foreign accepted');}catch(InvalidArgumentException $e){crawlCheck($e->getMessage()==='CRAWL_ORIGIN_MISMATCH','foreign origin rejected');}
$b=$input;$b['sitemap']['body']='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.str_repeat('<url><loc>'.$url.'</loc></url>',5001).'</urlset>';crawlCheck(C::build($b,$url)['factors']['A06']['status']==='NOT_MEASURED','5001 entries bounded without invented count');
$html='<html><head><title>Atlas</title></head><body><h1>Atlas</h1></body></html>';
foreach(['page_seo','technical_seo','robots_sitemap','indexability','fix_verification'] as $service){
 $context=['url'=>$url];if($service==='fix_verification')$context['report']=['result'=>Executor::run('page_seo',['html'=>$html],7,'en',['url'=>$url])];
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run($service,['html'=>$html,'crawl_evidence'=>$input],7,$lang,$context);$observations=$r['detail']['crawl_factor_observations'];
  crawlCheck(count($observations)===($service==='indexability'?1:3),$service.' bounded service scope');
  crawlCheck($r['metrics']['checks']===count($r['checks']),$service.' check count includes canonical evidence');
  $saved=['id'=>123,'created_at'=>'2026-11-03 12:00:00','result'=>$r];$view=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);
  foreach($observations as $id=>$factor){$text=F::dictionary($lang);crawlCheck(str_contains($view,htmlspecialchars($text['limitations'][$id],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'))&&str_contains($view,$id),$service.' localized '.$id);}
  if($out!==''){$dir=dirname(__DIR__).'/'.$out.'/pdf';if(!is_dir($dir))mkdir($dir,0775,true);file_put_contents($dir.'/'.$service.'-'.$lang.'.pdf',$pdf);}
 }
}
if($out!=='')file_put_contents(dirname(__DIR__).'/'.$out.'/crawl-factor-contracts.json',json_encode(['checks'=>$checks,'factor_ids'=>['A05','A06','A32'],'fully_accepted'=>0,'scope'=>'Independent supplied robots/sitemap fixtures and localized workbench/PDF; no actual crawl/index certification'],JSON_PRETTY_PRINT));
echo "PASS $checks crawl factor contracts\n";
