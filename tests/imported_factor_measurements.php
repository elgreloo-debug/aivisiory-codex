<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/DatasetFactorEvidence.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\Seo\DatasetFactorEvidence as D;
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$checks=0;$ids=[];
function imCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
function imValue(array $f,string $id,string $field,mixed $expected):void{global $ids;$actual=$f[$id]['evidence'][$field]??null;imCheck(is_numeric($actual)&&is_numeric($expected)?(float)$actual===(float)$expected:$actual===$expected,$id.'.'.$field);$ids[$id]=true;}
function imReject(callable $call,string $error):void{try{$call();throw new LogicException('accepted '.$error);}catch(InvalidArgumentException $e){imCheck($e->getMessage()===$error,$error);}}
$period=['start'=>'2026-10-01','end'=>'2026-10-31'];$at='2026-10-20T00:00:00Z';$url='https://example.org/a';
// Independent pencil arithmetic: 20+30=50 sessions,2+3=5 converted,
// 1000-125=875 minor units,875/50=17.5,0.25+1.125=1.375 events.
$ga=$period+['currency'=>'USD','url_dimension'=>'landingPagePlusQueryString','rows'=>[
 ['date'=>'2026-10-20','url'=>$url,'channel'=>'organic','sessions'=>20,'converted_sessions'=>2,'conversions'=>.25,'revenue_cents'=>1000],
 ['date'=>'2026-10-20','url'=>$url,'channel'=>'direct','sessions'=>30,'converted_sessions'=>3,'conversions'=>1.125,'revenue_cents'=>-125]]];
$f=D::build('ga4',$ga)['factors'];
foreach(['H28','H32','O08'] as $unknownId)imCheck($f[$unknownId]['status']==='NOT_MEASURED',$unknownId.' not inferred from supplied GA4 aggregates');
imValue($f,'H25','session_conversion_rate',.1);imValue($f,'H27','revenue_minor_units_per_session',17.5);
imValue($f,'H31','revenue_cents',875);imValue($f,'O13','revenue_cents',875);
imValue($f,'O11','pages',[$url=>['sessions'=>50,'converted_sessions'=>5,'conversions'=>1.375,'revenue_cents'=>875,'session_conversion_rate'=>.1]]);
$b=$ga;unset($b['url_dimension']);imCheck(D::build('ga4',$b)['factors']['O11']['status']==='NOT_MEASURED','unlabelled URL is not landing-page evidence');
$b=$ga;$b['url_dimension']='pagePath';imCheck(D::build('ga4',$b)['factors']['O11']['status']==='NOT_MEASURED','page path is not landing-page dimension');
$b=$ga;$b['url_dimension']='invented';imReject(fn()=>D::build('ga4',$b),'INVALID_URL_DIMENSION');
$b=$ga;unset($b['rows'][0]['converted_sessions']);$bf=D::build('ga4',$b)['factors'];
imCheck($bf['H25']['status']==='NOT_MEASURED'&&$bf['O11']['evidence']['pages'][$url]['converted_sessions']===null,'partial converted coverage unknown even if later row supplied');
$b=$ga;unset($b['rows'][1]['converted_sessions']);imCheck(D::build('ga4',$b)['factors']['H25']['status']==='NOT_MEASURED','last missing conversion coverage');
$b=$ga;$b['rows']=[];foreach(['H25','H27','H31','O11','O13'] as $id)imCheck(D::build('ga4',$b)['factors'][$id]['status']==='NOT_MEASURED',$id.' empty unknown');
$b=$ga;$b['rows'][0]['currency']='EUR';imReject(fn()=>D::build('ga4',$b),'INCONSISTENT_GA4');
$b=$ga;foreach($b['rows'] as &$row){$row['sessions']=0;$row['converted_sessions']=0;}unset($row);
$bf=D::build('ga4',$b)['factors'];imCheck($bf['H27']['status']==='NOT_MEASURED'&&$bf['H31']['status']==='OBSERVED','zero denominator distinct from revenue measurement');
$back=['observed_at'=>$at,'target_url'=>$url,'rows'=>[
 ['source_url'=>'https://links.example/a','target_url'=>$url,'anchor'=>'Shop','nofollow'=>false],
 ['source_url'=>'https://links.example/b','target_url'=>$url,'anchor'=>' SHOP ','nofollow'=>true],
 ['source_url'=>'https://sub.links.example/c','target_url'=>$url,'anchor'=>'']]];
$f=D::build('backlinks',$back)['factors'];imValue($f,'F01','backlinks',3);imValue($f,'F01','nofollow_links',1);
foreach(['F03','F04','F09'] as $unknownId)imCheck($f[$unknownId]['status']==='NOT_MEASURED',$unknownId.' no inferred relevance quality or toxicity');
imValue($f,'F02','referring_hosts',['links.example'=>2,'sub.links.example'=>1]);imValue($f,'F05','anchor_counts',[''=>1,'shop'=>2]);
$b=$back;$b['rows']=[];imCheck(D::build('backlinks',$b)['factors']['F02']['status']==='NOT_MEASURED','no supplied links is not zero global referring domains');
$b=$back;$b['rows'][]=$b['rows'][0];imReject(fn()=>D::build('backlinks',$b),'DUPLICATE_BACKLINK');
$kw=$period+['rows'=>[['keyword'=>'zero','volume'=>0,'difficulty'=>0],['keyword'=>'unknown','volume'=>null,'difficulty'=>null],['keyword'=>'full','volume'=>100,'difficulty'=>100]]];
$f=D::build('keyword_recommendations',$kw)['factors'];imValue($f,'J15','keyword_volumes',['full'=>100,'unknown'=>null,'zero'=>0]);imValue($f,'J18','keyword_difficulties',['full'=>100,'unknown'=>null,'zero'=>0]);
$b=$kw;$b['rows']=[['keyword'=>'unknown']];imCheck(D::build('keyword_research',$b)['factors']['J18']['status']==='NOT_MEASURED','missing difficulty not invented');
$b=$kw;$b['rows'][0]['difficulty']=100.01;imReject(fn()=>D::build('keyword_research',$b),'INVALID_METRIC');
$ai=['entity'=>'Atlas','responses'=>[
 ['provider'=>'supplied','model'=>'fixture','observed_at'=>$at,'prompt'=>'p1','answer'=>'Atlas is present.','citations'=>[$url,$url,'https://other.example/']],
 ['provider'=>'supplied','model'=>'fixture','observed_at'=>$at,'prompt'=>'p2','answer'=>'Atlasian is a different token.','citations'=>['https://other.example/']]]];
$f=D::build('ai_mentions',$ai)['factors'];imCheck($f['G24']['status']==='NOT_MEASURED','supplied citation sample is not general brand visibility');imValue($f,'G20','entity_matches',1);imValue($f,'G20','entity_match_rate_percent',50);imValue($f,'G21','listed_citations',3);imValue($f,'G21','responses_with_citations',2);
$b=$ai;$b['responses']=[];imCheck(D::build('ai_mentions',$b)['factors']['G20']['status']==='NOT_MEASURED','empty answer sample not absence of brand visibility');
$gsc=$period+['rows'=>[
 ['date'=>'2026-10-20','query'=>'parts','url'=>$url,'device'=>'mobile','country'=>'ukr','clicks'=>1,'impressions'=>20,'position'=>4],
 ['date'=>'2026-10-20','query'=>'parts','url'=>'https://example.org/b','device'=>'mobile','country'=>'ukr','clicks'=>2,'impressions'=>30,'position'=>6]]];
$f=D::build('cannibalization',$gsc)['factors'];foreach(['B26','E12','P07'] as $id){imValue($f,$id,'overlap_contexts',1);imCheck($f[$id]['status']==='NEEDS_REVIEW',$id.' candidate review');}
$b=$gsc;$b['rows'][1]['date']='2026-10-21';imCheck(D::build('cannibalization',$b)['factors']['P07']['evidence']['overlap_contexts']===0,'different dates not same-context overlap');
$ctr=$period+['gsc_metrics'=>[['query'=>'exact','clicks'=>3,'impressions'=>100,'position'=>10],['query'=>'below','clicks'=>2,'impressions'=>100,'position'=>10]]];
$f=D::build('ctr_opportunities',$ctr)['factors'];imValue($f,'P01','candidate_count',1);imCheck($f['P01']['evidence']['candidates'][0]['query']==='below','CTR strict threshold');
$rank=$period+['gsc_metrics'=>[['query'=>'four','clicks'=>0,'impressions'=>50,'position'=>4],['query'=>'twenty','clicks'=>0,'impressions'=>50,'position'=>20],['query'=>'outside','clicks'=>0,'impressions'=>50,'position'=>20.001]]];
$f=D::build('ranking_opportunities',$rank)['factors'];imValue($f,'P02','candidate_count',2);
$mobile=['observed_at'=>$at,'viewport_width'=>390,'content_width'=>391];$f=D::build('mobile',$mobile)['factors'];imValue($f,'I01','horizontal_overflow',true);$b=$mobile;$b['content_width']=390;imCheck(D::build('mobile',$b)['factors']['I01']['status']==='OBSERVED','equal width boundary');
// Every new factor must retain provenance, limits and an explicit recheck contract.
$datasets=['ga4'=>$ga,'backlinks'=>$back,'keyword_recommendations'=>$kw,'ai_mentions'=>$ai,'cannibalization'=>$gsc,'ctr_opportunities'=>$ctr,'ranking_opportunities'=>$rank,'mobile'=>$mobile];
$out=getenv('AIVISIORY_SEMANTIC_OUT')?:'';
if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')))throw new RuntimeException('INVALID_OUTPUT');
foreach($datasets as $service=>$data){
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run($service,$data,71,$lang);$saved=['id'=>91,'created_at'=>'2026-11-03 12:00:00','result'=>$r];$html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);
  foreach($r['detail']['dataset_factor_observations'] as $id=>$factor){
   if(!isset($ids[$id]))continue;
   imCheck(str_contains($html,'<h5>'.$id.'</h5>')&&str_contains($html,htmlspecialchars(\AIVisiory\Seo\FactorPresentation::check(['code'=>$id,'source'=>$factor['source'],'status'=>$factor['status']],$lang)['limitation'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$id.' UI evidence and limits '.$lang);
   imCheck($factor['recommendation']['verification_method']==='RECHECK_COMPARABLE_SOURCE_SCOPE_AND_VERSION'&&$factor['certified']===false,$id.' honest recheck contract');
  }
  imCheck(str_contains($pdf,'/StructTreeRoot')&&str_contains($pdf,'/ToUnicode'),'tagged PDF '.$service.' '.$lang);
  if($out!==''){$dir=dirname(__DIR__).'/'.$out.'/pdf';if(!is_dir($dir))mkdir($dir,0775,true);file_put_contents($dir.'/'.$service.'-'.$lang.'.pdf',$pdf);}
 }
}
imCheck(count($ids)===18,'18 independently expected added factor observations');
if($out!=='')file_put_contents(dirname(__DIR__).'/'.$out.'/imported-factors.json',json_encode(['checks'=>$checks,'additional_factor_observation_ids'=>array_keys($ids),'fully_accepted'=>0,'scope'=>'Independent numerical/counterexample/UI/PDF contracts for supplied data; no provider or complete semantic certification'],JSON_PRETTY_PRINT));
echo "PASS $checks imported-factor assertions;18 additional bounded observations;0 fully accepted\n";
