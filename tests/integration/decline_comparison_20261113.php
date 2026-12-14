<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Store,SavedMetricComparison as C,ReportComparison as R,View,Pdf,DatasetComparisonText as T};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$fixture=json_decode(file_get_contents(__DIR__.'/../fixtures/decline_comparison_20261113.json'),true,64,JSON_THROW_ON_ERROR);$n=0;$pdfChecks=0;$cleaned=0;
function dcc(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
foreach(['USER_SUPPLIED_DATA','USER_IMPORTED'] as $origin)foreach(['en','ru','uk','ua'] as $lang){$f=new LargeDatasetFixture();$db=$f->db;
 try{
  foreach($fixture['cases'] as $case){$saved=[];$inputs=[];
   foreach(['baseline','current'] as $side){$input=$case[$side];$which=$origin;if($side==='current'&&$case['mutation']==='origin')$which=$origin==='USER_IMPORTED'?'USER_SUPPLIED_DATA':'USER_IMPORTED';if($which==='USER_IMPORTED')$input['_input_origin']=$which;$inputs[$side]=$input;$saved[$side]=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$input,bin2hex(random_bytes(16)),$lang)['report_id'];}
   $before=[];foreach($saved as $side=>$id)$before[$side]=Store::get($db,$f->tenant,$f->user,$f->projects[0],$id);
   if(in_array($case['mutation'],['version','missing_provenance'],true)){
    // Legacy snapshots are test-owned in-memory records, never rewrites of stored history.
    $a=$before['baseline']['result'];$b=$before['current']['result'];$a['id']=$saved['baseline'];$b['id']=$saved['current'];if($case['mutation']==='version')$a['version']='decline-legacy-fixture-v0';else unset($a['metric_provenance']);$c=C::compare($a,$b);
   }else $c=C::get($db,$f->tenant,$f->user,$f->projects[0],$saved['baseline'],$saved['current']);
   dcc($c['status']===$case['expected_status'],$case['id'].' explicit status');
   if($c['reason']!==null&&$c['reason']!=='NO_COMPARABLE_METRICS')$reason=$c['reason'];else $reason=$c['groups'][0]['reason']??null;
   dcc($reason===$case['expected_reason'],$case['id'].' exact reason');
   if($case['expected_status']==='COMPARABLE'){
    $rows=array_column($c['groups'],null,'metric');dcc($rows['points_checked']['change']['before']===3&&$rows['points_checked']['change']['after']===3,'three observations retained');dcc($rows['alerts']['change']['before']===2&&$rows['alerts']['change']['after']===($case['id']==='same_input'?2:0),'independent alert count oracle');
   }else foreach($c['groups'] as $row)dcc($row['change']===null,'incomparable never manufactures change');
   $record=C::record($c,$f->projects[0],$lang);$immutable=serialize($record);$html=View::render($record,$lang);$flat=$record['result']['detail']['metric_comparison'];
   if($case['expected_reason']!==null){$text=R::reasonText($case['expected_reason'],$lang);dcc($text!==$case['expected_reason'],'localized reason exists');dcc(str_contains(html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8'),$text),'HTML explains reason');}
   else dcc(str_contains(html_entity_decode(strip_tags($html),ENT_QUOTES,'UTF-8'),T::get($lang)['scalar_scope']),'HTML discloses scalar scope');
   $pdf=Pdf::render($record,$lang);$extracted=PdfUnicodeText::extract($pdf);$pdfChecks++;dcc(str_starts_with($pdf,'%PDF-'),'actual comparison PDF');dcc(str_contains(preg_replace('/\s+/u',' ',$extracted),$case['expected_reason']!==null?$text:T::get($lang)['scalar_scope']),$case['id'].' '.$lang.' PDF reason or scalar limitation');dcc(serialize($record)===$immutable,'presentation immutable');
   // Re-analysis requires a fresh key; it must not alter either historical snapshot.
   $key=bin2hex(random_bytes(16));$again=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$inputs['current'],$key,$lang);dcc(!in_array($again['report_id'],$saved,true),'fresh analysis distinct ID');dcc(Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$inputs['current'],$key,$lang)['replayed'],'fresh analysis replay');
   foreach($saved as $side=>$id)dcc(Store::get($db,$f->tenant,$f->user,$f->projects[0],$id)===$before[$side],'original history immutable');
   dcc($record['result']['recommendations']===[],'comparison does not cause automatic fix/advice');
  }
  $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$f->tenant]);dcc((int)$q->fetchColumn()===30,'comparison/PDF no writes beyond explicit analyses');
  if($origin==='USER_SUPPLIED_DATA'&&$lang==='en'){
   $project=$f->projects[0];
   $empty=Store::save($db,$f->tenant,$f->user,$project,'decline_detection',[],bin2hex(random_bytes(16)),$lang);
   $input=['history'=>[['date'=>'2026-01-01','value'=>0],['date'=>'2026-01-02','value'=>0]],
    'content_context'=>['page_url'=>'https://example.com/zero','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],
    '_source_context'=>['property'=>'example.com','timezone'=>'UTC','filters'=>[],'complete'=>true,'sampled'=>false]];
   $zero=Store::save($db,$f->tenant,$f->user,$project,'decline_detection',$input,bin2hex(random_bytes(16)),$lang);
   $a=$empty['report_id'];$b=$zero['report_id'];
   foreach([[$a,$b],[$b,$a]] as [$baseline,$current]){
    $comparison=C::get($db,$f->tenant,$f->user,$project,$baseline,$current,['metric'=>'alerts']);
    dcc($comparison['status']==='INCOMPARABLE'&&$comparison['reason']==='NO_COMPARABLE_METRICS'&&$comparison['groups']===[],'empty stored report does not produce a delta');
   }
   $comparison=C::get($db,$f->tenant,$f->user,$project,$b,$b,['metric'=>'alerts']);
   $change=$comparison['groups'][0]['change']??null;
   dcc($comparison['status']==='COMPARABLE'&&($change['before']??null)===0&&($change['after']??null)===0,'measured zero survives MySQL and comparison');
  }
 }finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();$cleaned++;}
}
echo json_encode(['status'=>'PASS','checks'=>$n,'pdf_text_checks'=>$pdfChecks,'fixtures_cleaned'=>$cleaned,'scope'=>'Actual disposable MySQL reanalysis and scalar comparisons both origins/four locale aliases; legacy snapshots are in-memory; actual HTML/PDF text, not browser/visual/PDF-UA']).PHP_EOL;
