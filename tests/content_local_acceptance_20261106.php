<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,Text};
$checks=0;
function contentLocalCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/content_local_20261106.json'),true,512,JSON_THROW_ON_ERROR);
foreach(['en','ru','uk','ua'] as $lang){
 $errors=Text::errors($lang);contentLocalCheck(array_keys($errors)===array_keys(Text::errors('en')),'error translation keys');foreach($errors as $value)contentLocalCheck(is_string($value)&&trim($value)!=='','error translation nonempty');
 foreach($fixture['cases'] as $case){
  $r=Executor::run('content',['html'=>$case['html']],11,$lang,['url'=>'https://example.org/a']);$observations=$r['detail']['metadata_factor_observations'];$byCode=array_column($r['checks'],null,'code');
  contentLocalCheck(array_keys($observations)===['B01','B02','B03','B04'],'declared factors only');
  foreach($case['factors'] as $id=>$expected){contentLocalCheck($observations[$id]['status']===$expected['status']&&!$observations[$id]['certified'],$case['name'].' '.$id.' status');foreach($expected as $key=>$value)if($key!=='status')contentLocalCheck($observations[$id]['evidence'][$key]===$value,$case['name'].' '.$id.' '.$key);}
  foreach($case['diagnostics'] as $code=>$expected)contentLocalCheck($byCode[$code]['status']===$expected,$case['name'].' '.$code);
  $rules=array_column(array_column($r['recommendations'],'evidence'),'rule');foreach($case['diagnostics'] as $code=>$expected)contentLocalCheck(in_array($code,$rules,true)===($expected==='ISSUE'),$case['name'].' diagnostic recommendation '.$code);
  contentLocalCheck($r['metrics']['checks']===count($r['checks'])&&count($r['checks'])===8,'eight measured checks');
  contentLocalCheck(!isset($r['metrics']['content_quality_score'])&&!isset($r['metrics']['visible_word_count']),'no unsupported quality/visibility claim');
  contentLocalCheck($r['detail']['metadata_input_sha256']===hash('sha256',$case['html']),'source binding');
  $saved=['id'=>321,'created_at'=>'2026-11-06 12:00:00','result'=>$r];$view=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);
  foreach($r['recommendations'] as $rec){contentLocalCheck(trim($rec['recommended_fix'])!==''&&str_contains($view,htmlspecialchars($rec['problem'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),'localized UI recommendation');contentLocalCheck(str_contains($text,$rec['problem']),'localized PDF recommendation');}
  contentLocalCheck(str_contains($view,'Атлас')&&str_contains($text,'Атлас'),'Unicode evidence in UI/PDF');
  if($case['name']==='two_jumps'&&in_array($lang,['en','ru','uk'],true)&&getenv('AIVISIORY_CONTENT_OUT')){$out=getenv('AIVISIORY_CONTENT_OUT');if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..'))throw new RuntimeException('INVALID_OUTPUT');if(!is_dir($out))mkdir($out,0775,true);file_put_contents($out.'/content-'.$lang.'.pdf',$pdf);}
 }
}
echo "PASS $checks content oracle/UI/PDF/error-localization assertions across ".count($fixture['cases'])." cases\n";
