<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Store,SavedMetricComparison,ReportComparison,View,Pdf};
$f=new LargeDatasetFixture();$db=$f->db;$n=0;
function storedScope(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
$d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
try{
 foreach(['en','ru','ua'] as $lang){
  $ids=[];foreach([false,true] as $known){$input=$d;if($known)$input['_source_context']=['property'=>'example.com','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false];$saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),$lang);$ids[]=$saved['report_id'];}
  $before=Store::get($db,$f->tenant,$f->user,$f->projects[0],$ids[0]);
  $cmp=SavedMetricComparison::get($db,$f->tenant,$f->user,$f->projects[0],$ids[0],$ids[0]);
  storedScope($cmp['status']==='INCOMPARABLE','stored missing scope');
  foreach($cmp['groups'] as $group)storedScope($group['change']===null&&$group['reason']==='MISSING_SOURCE_CONTEXT','no manufactured changes');
  storedScope(SavedMetricComparison::get($db,$f->tenant,$f->user,$f->projects[0],$ids[1],$ids[1])['status']==='COMPARABLE','stored explicit scope');
  $report=$before;$report['result']['detail']['metric_comparison']=ReportComparison::compare($before['result'],$before['result']);
  $reason=ReportComparison::reasonText('MISSING_SOURCE_CONTEXT',$lang);$html=View::render($report,$lang);$pdf=PdfUnicodeText::extract(Pdf::render($report,$lang));
  storedScope(str_contains(html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8'),$reason),'HTML missing context reason');
  storedScope(str_contains(preg_replace('/\s+/u',' ',$pdf),$reason),'PDF missing context reason');
  storedScope(Store::get($db,$f->tenant,$f->user,$f->projects[0],$ids[0])===$before,'saved history unchanged');
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Own disposable reports;read-only comparison,HTML/PDF EN/RU/UA,history unchanged','provider_calls'=>0]).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
