<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf,DeclinePdfSections as Sections};
$n=0;function sharedStep(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
$norm=static fn(string $s):string=>preg_replace('/\s+/u',' ',trim($s));
foreach(['en','ru','ua'] as $lang)foreach([false,true] as $content){
 $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50],['date'=>'2026-01-03','value'=>25],['date'=>'2026-01-04','value'=>12]]];
 if($content)$data['content_context']=['page_url'=>'https://example.com/shared','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 $r=Executor::run('decline_detection',$data,7,$lang);$before=serialize($r);sharedStep(count($r['recommendations'])===3,'literal3recommendations');$lines=Sections::lines($r,$lang);
 foreach([1,2] as $step)sharedStep(substr_count(implode("\n",$lines),$r['recommendations'][0]['implementation_steps'][$step])===1,'common step printed once');
 $pdf=Pdf::render(['id'=>1,'created_at'=>'2026-11-17 00:00:00','result'=>$r],$lang);
 $text=$norm(PdfUnicodeText::extract(preg_replace('~/Artifact BMC.*?EMC~s','',$pdf)));
 foreach($r['recommendations'] as $rec){sharedStep(str_contains($text,$rec['recommendation_id']),'ID retained');foreach($rec['implementation_steps'] as $step)sharedStep(str_contains($text,$norm($step)),'all advice retained');sharedStep(str_contains($text,$norm($rec['recommended_fix'])),'individual fix retained');}
 sharedStep(serialize($r)===$before,'original report immutable');
 // Differing text at the same position must remain individual, not be erased.
 $changed=$r;$changed['recommendations'][2]['implementation_steps'][1]='Unique reviewed step';$lines=implode("\n",Sections::lines($changed,$lang));sharedStep(str_contains($lines,'Unique reviewed step'),'unique step retained');sharedStep(substr_count($lines,$r['recommendations'][0]['implementation_steps'][1])===2,'not common to all stays per recommendation');
}
echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>6,'targeted_pdf_exports'=>6,'scope'=>'Exact common-step grouping at same index only;every individual ID/fix/step and input immutability retained;not full visual/PDFUA acceptance']).PHP_EOL;
