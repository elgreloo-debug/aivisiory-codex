<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,MetadataCanonical};
$checks=0;
function canonicalAssert(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/metadata_canonical_20261106.json'),true,512,JSON_THROW_ON_ERROR);
foreach($cases as $case){
 $links='';foreach($case['targets'] as $target)$links.='<link rel="alternate CANONICAL" href="'.htmlspecialchars($target,ENT_QUOTES,'UTF-8').'">';
 $html='<html><head><title>Атлас — Україна</title><meta name="description" content="Опис сторінки">'.$links.'</head><body><h1>Atlas</h1></body></html>';
 foreach(['en','ru','uk','ua'] as $lang){
  $r=Executor::run('metadata',['html'=>$html],11,$lang,['url'=>'https://example.org/a']);
  $byCode=array_column($r['checks'],null,'code');$target=$byCode['CANONICAL_TARGET'];$conflict=$byCode['CANONICAL_CONFLICT'];
  canonicalAssert($target['status']===$case['status'],$case['name'].' '.$lang.' target');
  canonicalAssert($conflict['status']===$case['conflict'],$case['name'].' conflict');
  canonicalAssert($target['evidence']['invalid_targets']===$case['invalid'],$case['name'].' invalid count');
  $rules=array_column(array_column($r['recommendations'],'evidence'),'rule');
  foreach(['CANONICAL_TARGET'=>$case['status'],'CANONICAL_CONFLICT'=>$case['conflict']] as $code=>$status)canonicalAssert(in_array($code,$rules,true)===($status==='ISSUE'),$case['name'].' recommendation '.$code);
  canonicalAssert($r['detail']['diagnostics']['version']===MetadataCanonical::VERSION&&$r['detail']['diagnostics']['rule_version']===MetadataCanonical::VERSION,$case['name'].' nested method identity');
  canonicalAssert($r['metrics']['checks']===count($r['checks']),$case['name'].' actual checks');
  $saved=['id'=>321,'created_at'=>'2026-11-06 12:00:00','result'=>$r];
  $view=View::render($saved,$lang);canonicalAssert(str_contains($view,'Атлас'),$case['name'].' Unicode UI');
  $pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);canonicalAssert(str_contains($text,'Атлас'),$case['name'].' Unicode PDF');
  foreach($r['recommendations'] as $rec){canonicalAssert(trim($rec['recommended_fix'])!=='',$case['name'].' localized fix');canonicalAssert(str_contains($view,htmlspecialchars($rec['problem'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$case['name'].' UI recommendation');canonicalAssert(str_contains($text,$rec['problem']),$case['name'].' PDF recommendation');}
  if(getenv('AIVISIORY_METADATA_CANONICAL_OUT')&&$case['name']==='ftp'){
   $out=getenv('AIVISIORY_METADATA_CANONICAL_OUT');if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..'))throw new RuntimeException('INVALID_OUTPUT');
   if(!is_dir($out))mkdir($out,0775,true);file_put_contents($out.'/metadata-'.$lang.'.pdf',$pdf);
  }
 }
}
canonicalAssert(Executor::version('metadata')===MetadataCanonical::VERSION,'version identity');
canonicalAssert(strlen(MetadataCanonical::VERSION)<=40,'stored version length');
$html='<html><head><title>Atlas</title></head><body><link rel="canonical" href="ftp://example.org/a"></body></html>';
canonicalAssert(MetadataCanonical::checks($html)[1]['status']==='NOT_MEASURED','body canonical excluded');
echo "PASS $checks canonical oracle/UI/PDF assertions across ".count($cases)." cases and four locale codes\n";
