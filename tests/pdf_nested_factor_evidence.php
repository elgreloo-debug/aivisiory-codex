<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/PdfText.php';
use AIVisiory\ServiceWorkbench\PdfText;
$checks=0;
function nestedPdfCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
$e=['pages'=>['https://example.org/a'=>['sessions'=>50,'revenue_cents'=>875,'conversions'=>1.375,'session_conversion_rate'=>.1,'unknown'=>null]],'anchor_counts'=>[''=>1,'shop'=>2],'captured'=>false,'revenue_cents'=>875];
foreach(['en','ru','uk'] as $lang){
 $lines=PdfText::evidence($e,$lang);$text=implode("\n",$lines);
 foreach(['["sessions"]: 50','["revenue_cents"]: 875','["conversions"]: 1.375','["session_conversion_rate"]: 0.1','anchor counts[""]: 1','anchor counts["shop"]: 2'] as $expected)nestedPdfCheck(str_contains($text,$expected),$lang.' '.$expected);
 nestedPdfCheck(!str_contains($text,'…'),$lang.' nested data not silently replaced');
 nestedPdfCheck(str_contains($text,match($lang){'ru'=>'Выручка (в минимальных денежных единицах): 875','uk'=>'Дохід (у мінімальних грошових одиницях): 875',default=>'Revenue (minor units): 875'}),$lang.' raw revenue unit explicit');
 $large=['rows'=>array_fill(0,26,['value'=>1])];$text=implode("\n",PdfText::evidence($large,$lang));
 nestedPdfCheck(str_contains($text,match($lang){'ru'=>'Часть вложенных данных сокращена','uk'=>'Частину вкладених даних скорочено',default=>'Some nested evidence is omitted'}),$lang.' explicit row truncation');
 $tree=['v'=>1];for($i=0;$i<9;$i++)$tree=['nested'=>$tree];$lines=PdfText::evidence($tree,$lang);nestedPdfCheck(count($lines)===1,$lang.' depth capped and explained');
 $wide=array_fill(0,25,array_fill(0,25,1));$lines=PdfText::evidence(['rows'=>$wide],$lang);nestedPdfCheck(count($lines)===101,$lang.' global nested leaf budget plus omission notice');
 $lines=PdfText::evidence(['rows'=>['label'=>str_repeat('Я',2001)]],$lang);nestedPdfCheck(count($lines)===2&&mb_strlen($lines[0])<2100,$lang.' Unicode truncation is bounded and explicit');
}
echo "PASS $checks independent nested PDF evidence checks\n";
