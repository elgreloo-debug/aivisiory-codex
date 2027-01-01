<?php
declare(strict_types=1);
use AIVisiory\Seo\{PageElements,FactorPresentation};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Signals33.php';
require_once __DIR__.'/support/PdfOrder.php';
function signalsRun(array $data,string $lang='en'):array{
 return Executor::run('page_seo',ServiceInputProtocol::normalize('page_seo',$data),7,$lang,['url'=>'https://example.org/page']);
}
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach(signals33() as $name=>$d){
 $n=(int)($name==='signals_after');$bad=1-$n;
 $r=signalsRun($d,$lang);
 $saved=['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$r];
 $html=pdfCompact(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 $checks=array_column($r['checks'],null,'code');
 $words=[];
 foreach([
  'B06'=>['secondary_total'=>2,'secondary_found'=>1+$n,'secondary_missing'=>$n?'—':'2','capture_issues'=>$bad],
  'B13'=>['phrase_paragraphs'=>1,'phrase_hits'=>2-$n,'phrase_repeats'=>$bad],
  'B11'=>['review_interval_days'=>30,'declared_age_days'=>$n?17:62,'future_change'=>0],
  'C13'=>['cache_invalid'=>$bad,'cache_fields'=>1],
  'C15'=>['font_preloads'=>2-$n,'font_duplicates'=>$bad,'font_cors_review'=>$bad,'font_bad_urls'=>0],
  'D12'=>['citation_refs'=>1,'citation_targets'=>$n,'citation_unlinked'=>$bad],
  'H11'=>['menu_links_checked'=>3-$n,'menu_vague'=>2*$bad,'menu_missing_names'=>$bad,'menu_conflicts'=>$bad],
  'G01'=>['deny_oaisearchbot'=>$bad,'deny_gptbot'=>$bad,'deny_claudebot'=>0,'deny_perplexitybot'=>0,'bot_unknown'=>0],
 ] as $id=>$facts){
  $c=FactorPresentation::check($checks[$id],$lang);
  pdfCheck($c['status']===($n?'OBSERVED':'NEEDS_REVIEW'),"$name $id ".$c['status']);
  pdfCheck($c['source']==='USER_IMPORTED_DATA',$id);
  foreach($facts as $key=>$expected){
   pdfCheck(($c['evidence'][$key]??null)===$expected,"$id $key");
   $words[]=PageElements::labels($lang)[$key];
  }
  foreach(['recommendation','limitation'] as $key){
   $words[]=$c[$key];
   pdfCheck($c[$key]!==''&&($lang==='en'||preg_match('/\p{Cyrillic}/u',$c[$key])),"$lang $id $key");
  }
 }
 foreach($words as $word)pdfCheck(str_contains($html,pdfCompact($word)),"HTML $word");
 $tmp=tempnam(sys_get_temp_dir(),'focus');
 try{
  file_put_contents($tmp,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($tmp,$lang,$words);
 }finally{unlink($tmp);}
 echo "PASS signals $lang $name 8 factors HTML PDF\n";
}
echo "PASS $pages pages, tagged order, bounds, localized text and numbering\n";
function signalsCheck(array $d):array{
 return array_column(signalsRun($d)['checks'],null,'code');
}
$good=signals33()['signals_after'];
foreach(['secondary_keywords'=>[null,[],['tea','TEA.'],['ЧАЙ'],[' '],[false],array_fill(0,21,'x')],'review_days'=>[0,-1,3651,1.5,'30',null]] as $key=>$values){
 foreach($values as $value){
  $d=$good;$d['page_capture'][$key]=$value;
  try{signalsRun($d);}catch(InvalidArgumentException){continue;}
  throw new RuntimeException("invalid $key accepted");
 }
}
$d=$good;
$d['html']='<html><body><div hidden><p>чай чай</p><cite>Example</cite></div><nav><p>чай чай</p></nav></body></html>';
$d['page_capture']['robots']['status']=503;
unset($d['http_evidence']['headers']);
$c=signalsCheck($d);
foreach(['B11','B13','C13','C15','D12','H11','G01'] as $id)pdfCheck($c[$id]['status']==='NOT_MEASURED',"missing $id");
pdfCheck($c['G01']['evidence']['bot_unknown']===4,'unavailable robots');
$d=$good;
$d['page_capture']['robots']['body']="User-agent: *\nDisallow: /\nUser-agent: PerplexityBot\nAllow: /page$\nUser-agent: ClaudeBot\nAllow: /";
$d['page_capture']['review_days']=17;
$d['http_evidence']['headers']['cache-control']=['private, no-cache="field, max-age=10"','max-age="300"'];
$c=signalsCheck($d);
pdfCheck($c['B11']['status']==='OBSERVED'&&$c['C13']['evidence']['cache_ttl_seconds']===300,'age boundary and quoting');
pdfCheck($c['G01']['evidence']['capture_issues']===2&&$c['G01']['evidence']['deny_perplexitybot']===0&&$c['G01']['evidence']['deny_claudebot']===0,'specific rule overrides');
$d['http_evidence']['headers']['cache-control']='private, no-store';
$d['html']=str_replace('2026-01-15','2026-02-02',$d['html']);
$c=signalsCheck($d);
pdfCheck($c['B11']['evidence']['future_change']===1&&$c['B11']['status']==='NEEDS_REVIEW','future modification');
pdfCheck($c['C13']['status']==='OBSERVED'&&$c['C13']['evidence']['cache_no_store']===1,'protected pages');
$d=$good;
$d['html']='<html><head><link rel="preload" as="font" href="bad ref"></head><body><p>Чай</p><p>Чай</p><p>Чайник</p><blockquote cite="javascript:void(0)">Test</blockquote><nav><a href="/a">Help</a><a href="/a">Help</a></nav></body></html>';
unset($d['http_evidence'],$d['page_capture']['robots'],$d['page_capture']['secondary_keywords']);
$c=signalsCheck($d);
pdfCheck(!isset($c['B06'])&&!isset($c['G01'])&&!isset($c['C13']),'missing observations');
pdfCheck($c['B13']['evidence']['phrase_hits']===2&&$c['B13']['evidence']['phrase_repeats']===0,'paragraph separation');
pdfCheck($c['D12']['evidence']['citation_unlinked']===1&&$c['C15']['evidence']['font_bad_urls']===1,'bad addresses');
pdfCheck($c['H11']['evidence']['menu_conflicts']===0,'same destination');
echo "PASS signal boundaries, absent data, date, privacy, bot rules, invalid input and hidden content\n";

// A URL-bound capture can establish the declared access policy without a second bot import.
foreach(['ru','ua','en'] as $lang){
 foreach(['allow','google','deny','agent-header','global-meta','agent-meta','outage','malformed','no-http'] as $scenario){
  $d=$good;
  $want=match($scenario){
   'allow','google'=>'OBSERVED',
   'outage','malformed','no-http'=>'NOT_MEASURED',
   default=>'NEEDS_REVIEW'
  };
  switch($scenario){
   case 'google':
    $d['http_evidence']['headers']['x-robots-tag']='googlebot: noindex';
    $d['html']='<meta name="googlebot" content="none">'.$d['html'];
    break;
   case 'deny':$d['page_capture']['robots']['body']="User-agent: OAI-SearchBot\nDisallow: /page";break;
   case 'agent-header':$d['http_evidence']['headers']['x-robots-tag']=['Googlebot: index','OAI-SEARCHBOT: none'];break;
   case 'global-meta':$d['html']='<meta name="robots" content="noindex">'.$d['html'];break;
   case 'agent-meta':$d['html']='<meta name="oai-searchbot" content="noindex">'.$d['html'];break;
   case 'outage':$d['page_capture']['robots']['status']=503;break;
   case 'malformed':$d['page_capture']['robots']['body']="User-agent: *\nDisallow: bad path";break;
   case 'no-http':unset($d['http_evidence']);break;
  }
  $checks=signalsRun($d,$lang)['checks'];
  $rows=array_values(array_filter($checks,fn($row)=>$row['code']==='G02'));
  $indexRules=array_values(array_filter($checks,fn($row)=>$row['code']==='P11'));
  if($scenario!=='no-http'){
   $indexStatus=in_array($scenario,['google','global-meta'],true)?'NEEDS_REVIEW':'OBSERVED';
   pdfCheck(count($indexRules)===1&&$indexRules[0]['status']===$indexStatus,"P11 $lang $scenario");
  }else pdfCheck(!$indexRules||$indexRules[0]['status']==='NOT_MEASURED','P11 requires HTTP');
  pdfCheck(count($rows)===1&&$rows[0]['status']===$want&&str_contains($rows[0]['recommendation'],'OAI-SearchBot'),"G02 $lang $scenario");
 }
}
$d=$good;
$d['page_capture']['content_review']['observed']=['origin'=>'manual_capture','url'=>'https://example.org/page',
 'observed_at'=>'2026-02-01T12:00:00Z','records'=>['bot'=>['agent'=>'PerplexityBot','http_status'=>200,'robots'=>"User-agent: *\nAllow: /"]]];
$d['http_evidence']['headers']['x-robots-tag']='PerplexityBot: noindex';
$rows=signalsRun($d)['checks'];
pdfCheck(count(array_filter($rows,fn($row)=>$row['code']==='G02'))===1,'G02 explicit source is unique');
$c=array_column($rows,null,'code');
pdfCheck($c['G02']['status']==='NEEDS_REVIEW'&&$c['P11']['status']==='OBSERVED','G02 manual agent scope');
echo "PASS G02 URL policy, missing evidence, overrides and bot scopes\n";
$d=$good;
$d['html']='<html><body><span hidden id="label">Help</span><span id="suffix">centre</span><nav>
 <a href="/a" aria-labelledby="label suffix label"></a><a href="/b">Help centre</a>
 <a href="/c" aria-labelledby="missing" aria-label="About"></a><a href="/d" aria-labelledby="label"></a>
 <a hidden href="/e"></a><a inert href="/f"></a><a href="/g"><span hidden>Ignore</span></a>
 </nav></body></html>';
$direct=AIVisiory\Seo\HtmlSignals::inspect($d['html'],'https://example.org/page')['page_extras']['H11'];
$c=array_column(signalsRun($d)['checks'],null,'code');
foreach(['menu_links_checked'=>5,'menu_missing_names'=>1,'menu_conflicts'=>1,'menu_vague'=>0] as $field=>$expected)
 pdfCheck($direct[$field]===$expected&&$c['H11']['evidence'][$field]===$expected,"H11 both paths $field");
echo "PASS H11 referenced labels before DOM cleanup and visible link counts\n";
