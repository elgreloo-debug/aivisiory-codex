<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,MetadataCanonical,ReportComparison};
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/metadata_canonical_syntax_20261112.json'),true,32,JSON_THROW_ON_ERROR);$n=0;
function syntaxCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach($cases as $case)foreach(['en','ru','uk','ua'] as $lang){
 $html='<html><head><title>Каталог — Україна</title><meta name="description" content="Опис"><link rel="canonical" href="'.htmlspecialchars($case['target'],ENT_QUOTES,'UTF-8').'"></head><body>Atlas</body></html>';
 $r=Executor::run('metadata',['html'=>$html],11,$lang,['url'=>'https://example.org/a']);$checks=array_column($r['checks'],null,'code');
 syntaxCheck($checks['CANONICAL_TARGET']['status']===$case['status'],$case['name'].' target');
 syntaxCheck($checks['CANONICAL_TARGET']['evidence']['invalid_targets']===($case['status']==='ISSUE'?1:0),$case['name'].' count');
 syntaxCheck($checks['CANONICAL_CONFLICT']['status']==='PASS',$case['name'].' one declaration');
 $recs=array_values(array_filter($r['recommendations'],fn($rec)=>$rec['evidence']['rule']==='CANONICAL_TARGET'));
 syntaxCheck(count($recs)===($case['status']==='ISSUE'?1:0),$case['name'].' recommendation trigger');
 syntaxCheck($r['version']===MetadataCanonical::VERSION&&$r['detail']['diagnostics']['version']===$r['version'],$case['name'].' methodology');
 syntaxCheck($r['detail']['metadata_input_sha256']===hash('sha256',$html),$case['name'].' source');
 $saved=['id'=>321,'created_at'=>'2026-11-12 12:00:00','result'=>$r];$view=View::render($saved,$lang);
 syntaxCheck(!str_contains($view,'href="/a|b"'),$case['name'].' no raw target link');
 // Representative changed invalid/encoded pair in all locales; no full PDF sweep.
 if(in_array($case['name'],['query-pipe','query-encoded-pipe'],true)){
  $pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);
  syntaxCheck(str_contains($text,'Каталог'),$lang.' PDF Unicode');
  foreach($recs as $rec){syntaxCheck(str_contains($view,htmlspecialchars($rec['problem'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$lang.' UI recommendation');syntaxCheck(str_contains($text,$rec['problem']),$lang.' PDF recommendation');}
 }
 $old=$r;$old['version']='metadata-20261106-canonical';$comparison=ReportComparison::compare($old,$r);
 syntaxCheck($comparison['status']==='INCOMPARABLE'&&in_array('version',$comparison['mismatched_fields'],true),$case['name'].' old method incomparable');
 syntaxCheck(ReportComparison::compare($r,$r)['status']==='COMPARABLE',$case['name'].' same method comparable');
}
syntaxCheck(strlen(MetadataCanonical::VERSION)<=40,'DB method length');
echo json_encode(['status'=>'PASS','assertions'=>$n,'independent_cases'=>count($cases),'locales'=>['en','ru','uk','ua'],'scope'=>'Canonical syntax and representative UI/PDF chain; no target fetch or full-service acceptance']).PHP_EOL;
