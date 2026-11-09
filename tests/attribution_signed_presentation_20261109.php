<?php
declare(strict_types=1);
require_once __DIR__.'/support/P2ServiceFixture_20261109.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf,MetricText,Analytics};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$root=dirname(__DIR__);$relative=getenv('AIVISIORY_ATTRIBUTION_CHAIN_OUT')?:'verification/attribution-signed-2026-11-09/presentation';
if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$relative)||str_contains($relative,'..'))throw new RuntimeException('INVALID_OUTPUT');
$out=$root.'/'.$relative;
for($dir=$out;$dir!==$root;$dir=dirname($dir))if(is_link($dir)||is_file($dir.'/receipt.json')||is_file($dir.'/ledger.json'))throw new RuntimeException('REFUSE_SEALED_OR_SYMLINK_OUTPUT');
if(file_exists($out.'/chain.json'))throw new RuntimeException('NEW_PROOF_REQUIRED');
if(!is_dir($out))mkdir($out,0775,true);
$manifest=json_decode(file_get_contents($root.'/config/service_input_modes_20261106.json'),true,64,JSON_THROW_ON_ERROR);
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/attribution_signed_20261109.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
$base=json_decode(file_get_contents(__DIR__.'/fixtures/semantic_acceptance_20261103/services.json'),true,64,JSON_THROW_ON_ERROR);
$n=0;$artifacts=[];
function attributionChainCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach($manifest['services'] as $row)foreach(array_merge($row['modes'],$row['feature_modes']) as $mode){
 if(($mode['service_id']??$row['service_id'])!=='revenue_attribution')continue;
 $key='revenue_attribution/'.$mode['id'];$case=$cases[$key];$f=new P2ServiceFixture($row,$mode,$case,$base);
 try{foreach(['en','ru','uk'] as $lang){
  $id=Store::save($f->db,$f->tenant,$f->user,$f->projects[0],$f->service,$case['input'],bin2hex(random_bytes(16)),$lang,$f->urlId)['report_id'];
  $saved=Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$id);$r=$saved['result'];
  attributionChainCheck($r['version']===Analytics::ATTRIBUTION_VERSION&&$r['metrics']['revenue_cents']===-101,'saved signed method andtotal');
  $wanted=$mode['id']==='canonical_feature'?['a'=>-34,'b'=>-34,'c'=>-33]:[$mode['id']==='first_touch'?'a':'c'=>-101];
  attributionChainCheck(array_column($r['detail']['allocations'],'revenue_cents','channel')===$wanted,'saved independent allocations');
  $html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);$labels=MetricText::labels($lang);
  attributionChainCheck(str_contains($html,'scope="col"')&&str_contains($html,$labels['allocation_breakdown']),'HTML labelled allocation table');
  attributionChainCheck(str_contains($text,$labels['allocation_breakdown'])&&str_contains($text,'USD'),'localized PDF currency context');
  foreach($wanted as $channel=>$amount){
   attributionChainCheck(str_contains($html,'https://example.org/'.$channel)&&str_contains($text,'https://example.org/'.$channel),'allocation target preserved');
   attributionChainCheck(str_contains($text,$labels['attributed_revenue'].': '.$amount.' '),'signed PDF allocation');
  }
  attributionChainCheck(Store::get($f->db,$f->tenant,$f->user,$f->projects[0],$id)['result']===$r,'render does notmutate stored report');
  $stem=$mode['id'].'-'.$lang;file_put_contents($out.'/'.$stem.'.html',$html);file_put_contents($out.'/'.$stem.'.pdf',$pdf);
  $artifacts[]=['mode'=>$key,'locale'=>$lang,'html'=>$stem.'.html','pdf'=>$stem.'.pdf','expected_allocations'=>$wanted,'currency'=>'USD','method'=>$r['version']];
 }}finally{$f->cleanup();}
}
file_put_contents($out.'/chain.json',json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Actual Store→HTML/PDF signed allocation andlocale text;not browser, visual or PDF/UA certification. No payment/refund provider invoked.','artifacts'=>$artifacts],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL);
echo "PASS $n saved signed-attribution HTML/PDF assertions;9 locale/model pairs\n";
