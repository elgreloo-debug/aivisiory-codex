<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\Store;
use AIVisiory\ServiceWorkbench\Pdf;
$f=new LargeDatasetFixture();$db=$f->db;$n=0;
function ci(bool $b):void{global $n;if(!$b)throw new RuntimeException('DB content chain '.$n);$n++;}
try{
 $c=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 $d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>$c];
 foreach(['en','ru','uk','ua'] as $lang){$key=bin2hex(random_bytes(16));$s=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang);$a=Store::get($db,$f->tenant,$f->user,$f->projects[0],$s['report_id']);ci($a['result']['detail']['content_context']==$c);ci($a['result']['version']==='decline-content-exact-percent-20261122');ci($a['result']['recommendations'][0]['evidence']['observations']['content_context']==$c);ci(Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$d,$key,$lang)['replayed']===true);ci(Store::get($db,$f->tenant,$f->user,$f->projects[0],$s['report_id'])===$a);
 // Export the actual persisted report, not a separately fabricated Executor result.
 $pdf=Pdf::render($a,$lang);
 ci(str_starts_with($pdf,'%PDF-')&&strlen($pdf)>500,'persisted PDF signature');
 $pdfText=PdfUnicodeText::extract($pdf);
 ci(str_contains($pdfText,$c['page_url']),'persisted PDF contains original source URL');
 foreach($a['result']['recommendations'] as $recommendation){
  ci(str_contains($pdfText,$recommendation['recommendation_id']),'persisted PDF retains recommendation evidence ID');
 }
 ci(Pdf::render(Store::get($db,$f->tenant,$f->user,$f->projects[0],$s['report_id']),$lang)===$pdf,'persisted PDF deterministic replay');
 $history=Store::page($db,$f->tenant,$f->user,$f->projects[0],1,'decline_detection');
 ci($history['total']>=1&&in_array((string)$s['report_id'],array_map(static fn($row)=>(string)$row['id'],$history['items']),true),'saved report visible in owner history');
 $beforeInvalid=Store::page($db,$f->tenant,$f->user,$f->projects[0],1,'decline_detection')['total'];
 $bad=$d;$bad['content_context']['metric']='revenue';try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$bad,bin2hex(random_bytes(16)),$lang);throw new LogicException('invalid saved');}catch(InvalidArgumentException $e){ci($e->getMessage()==='INVALID_CONTENT_CONTEXT');}ci(!$db->inTransaction());
 ci(Store::page($db,$f->tenant,$f->user,$f->projects[0],1,'decline_detection')['total']===$beforeInvalid,'invalid input cannot create history entry');
 ci(Store::get($db,$f->tenant,$f->user,$f->projects[0],$s['report_id'])===$a,'invalid input cannot mutate saved report');
 ci(Pdf::render(Store::get($db,$f->tenant,$f->user,$f->projects[0],$s['report_id']),$lang)===$pdf,'invalid input cannot mutate saved PDF');
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual isolated MySQL content context,method,evidence,replay,immutable saved report,invalid rejection']).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
