<?php
declare(strict_types=1);
require_once __DIR__.'/support/P2ServiceFixture_20261109.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf};

if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$root=dirname(__DIR__);
$relative=getenv('AIVISIORY_P2_CHAIN_OUT')?:'verification/service-p2-completion-2026-11-09/presentation';
if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$relative)||str_contains($relative,'..'))throw new RuntimeException('INVALID_OUTPUT');
$out=$root.'/'.$relative;
for($dir=$out;$dir!==$root;$dir=dirname($dir))if(is_link($dir)||is_file($dir.'/receipt.json')||is_file($dir.'/ledger.json'))throw new RuntimeException('REFUSE_SEALED_OR_SYMLINK_OUTPUT');
if(file_exists($out.'/chain.json'))throw new RuntimeException('NEW_PROOF_REQUIRED');
if(!is_dir($out))mkdir($out,0775,true);
$base=json_decode(file_get_contents(__DIR__.'/fixtures/semantic_acceptance_20261103/services.json'),true,64,JSON_THROW_ON_ERROR);
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/p2_conversion_growth_20261109.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
$n=0;$artifacts=[];
function chainCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function chainOracle(array $result,array $expected):void{
 foreach($expected as $path=>$value){$actual=$result;foreach(explode('.',$path) as $key){chainCheck(is_array($actual)&&array_key_exists($key,$actual),'missing '.$path);$actual=$actual[$key];}chainCheck(is_numeric($value)?is_numeric($actual)&&abs($actual-$value)<1e-10:$actual===$value,'oracle '.$path);}
}
foreach($cases as $service=>$case){
 $f=new P2ServiceFixture(['service_id'=>$service],['id'=>'observations'],$case,$base);
 try{
  foreach(['en','ru','uk'] as $lang)foreach(['input'=>'expected_paths','counterexample_input'=>'counterexample_expected_paths'] as $inputKey=>$oracleKey){
   $id=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],$service,$case[$inputKey],bin2hex(random_bytes(16)),$lang,$f->urlId)['report_id'];
   $saved=Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$id);$r=$saved['result'];chainOracle($r,$case[$oracleKey]);
   $html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);
   chainCheck(str_starts_with($pdf,'%PDF-')&&strlen($pdf)>1000,'PDF generated');
   $doc=new DOMDocument();$old=libxml_use_internal_errors(true);$loaded=$doc->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);chainCheck($loaded,'HTML parses');
   $expectedText=[];
   if($service==='conversion_opportunities'){
    $labelKeys=['gsc_clicks','gsc_impressions','ga4_sessions','ga4_conversions','converted_session_rate_percent','converted_session_rate_interval'];
    $labelValues=match($lang){
     'ru'=>['Клики GSC','Показы GSC','Сеансы GA4','События конверсии GA4','Доля сеансов с конверсией','Интервал доли сеансов с конверсией'],
     'uk'=>['Кліки GSC','Покази GSC','Сеанси GA4','Події конверсії GA4','Частка сеансів з конверсією','Інтервал частки сеансів з конверсією'],
     default=>['GSC clicks','GSC impressions','GA4 sessions','GA4 conversion events','Converted-session rate','Converted-session rate interval']};
    preg_match('~<dl class="metrics">(.*?)</dl>~s',$html,$metricHtml);
    foreach(array_combine($labelKeys,$labelValues) as $key=>$label){chainCheck(!str_contains($metricHtml[1]??'',$key),'no raw metric key '.$key);chainCheck(str_contains($metricHtml[1]??'',htmlspecialchars($label,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),'localized metric '.$key);$expectedText[]=$label;}

    $suppressed=$inputKey==='input';chainCheck(count($r['recommendations'])===($suppressed?0:1),'recommendation gate');
    if($suppressed){$warning=$r['limits'][0];chainCheck(str_contains($html,htmlspecialchars($warning,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),'localized HTML quality warning');$expectedText[]=$warning;}
   }
   $stem=$service.'-'.$inputKey.'-'.$lang;file_put_contents($out.'/'.$stem.'.html',$html);file_put_contents($out.'/'.$stem.'.pdf',$pdf);
   $artifacts[]=['service'=>$service,'variant'=>$inputKey,'locale'=>$lang,'html'=>$stem.'.html','pdf'=>$stem.'.pdf','pdf_expected_text'=>$expectedText,'independent_oracle'=>$oracleKey,'recommendations'=>count($r['recommendations'])];
   chainCheck(Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$id)['result']===$r,'render preserves saved evidence');
  }
 }finally{$f->cleanup();}
}
file_put_contents($out.'/chain.json',json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Real Store roundtrip, independent quality/growth oracles, server HTML and PDF generation; text extraction checked separately. No browser, visual, screen-reader or full PDF/UA acceptance.','artifacts'=>$artifacts],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL);
echo "PASS $n saved quality/growth presentation assertions;12 HTML/PDF pairs\n";
