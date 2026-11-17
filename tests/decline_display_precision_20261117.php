<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,DeclineObservations,DeclineRecommendations};
$n=0;function displayPrecision(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$old=ini_get('precision');$serialize=ini_get('serialize_precision');
try{
 ini_set('precision','3');ini_set('serialize_precision','3');
 foreach([9007199254740991.0,4503599627370495.0,0.12345678901234567,1e100,5e-324] as $value){$text=DeclineRecommendations::number($value);displayPrecision((float)json_decode($text,true,512,JSON_THROW_ON_ERROR)===$value,'lossless roundtrip');displayPrecision(ini_get('serialize_precision')==='3','setting restored');}
 foreach(['en','ru','ua'] as $lang)foreach([false,true] as $content){
  $data=['history'=>[['date'=>'2026-01-01','value'=>9007199254740991],['date'=>'2026-01-02','value'=>0]]];if($content)$data['content_context']=['page_url'=>'https://example.com/precision','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
  $r=Executor::run('decline_detection',$data,7,$lang);$before=serialize($r);$saved=['id'=>1,'created_at'=>'2026-11-17 00:00:00','result'=>$r];
  $table=DeclineObservations::render($r,$lang);displayPrecision(str_contains($table,'<td>9007199254740991</td>'),'HTML exact maximum');displayPrecision(str_contains(View::render($saved,$lang),'<td>9007199254740991</td>'),'server view exact maximum');
  $previousLabel=$content?match($lang){'ru'=>'Предыдущее значение','ua'=>'Попереднє значення',default=>'Previous value'}:'previous';
  $expectedLine=$previousLabel.': 9007199254740991';displayPrecision(in_array($expectedLine,\AIVisiory\ServiceWorkbench\DeclinePdfSections::lines($r,$lang),true),'PDF observation field exact,not only recommendation');
  $pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract(preg_replace('~/Artifact BMC.*?EMC~s','',$pdf));displayPrecision(str_contains($text,'9007199254740991'),'PDF exact maximum');displayPrecision(!str_contains($text,'9.007199254741E+15'),'no rounded exponent');displayPrecision(serialize($r)===$before,'stored values unchanged');
 }
}finally{if($old!==false)ini_set('precision',$old);if($serialize!==false)ini_set('serialize_precision',$serialize);}
echo json_encode(['status'=>'PASS','checks'=>$n,'targeted_pdf_exports'=>6,'scope'=>'Lossless canonical numeric display in HTML/PDF under low PHP precision;generic/content3locales;no calculation or saved-data mutation']).PHP_EOL;
