<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonStore.php';
require_once __DIR__.'/../src/ServiceWorkbench/DatasetComparisonView.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,DatasetComparison as C,DatasetComparisonStore as S,DatasetComparisonText as T,DatasetComparisonView,View,Pdf};
$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);$count=0;$cases=[];$reports=[];
function dc(bool $ok,string $name):void{global $count;if(!$ok)throw new RuntimeException($name);$count++;}
function resultFor(string $service,array $data,int $id):array{$r=Executor::run($service,$data,7);$r['id']=$id;return $r;}
foreach(['gsc','ga4'] as $service){$f=$fixtures[$service];$a=resultFor($service,$f['baseline'],11);$b=resultFor($service,$f['current'],12);$reports[$service]=[$a,$b];$dimension=$service==='gsc'?'query':'channel';$before=serialize([$a,$b]);$r=C::compare($a,$b,[$dimension]);dc($r['status']==='PARTIAL_COMPARISON',$service.' partial status');dc(serialize([$a,$b])===$before,'immutable '.$service);
 $groups=[];foreach($r['groups'] as $group)$groups[$group['dimensions'][$dimension]]=$group;
 foreach($f['expected'] as $key=>$expected){$group=$groups[$key];if(is_string($expected)){dc($group['status']===$expected,$key.' missing-side status');dc($group['baseline']===null||$group['current']===null,$key.' no invented zero');dc($group['changes']===[],$key.' no invented changes');continue;}
  foreach(['before'=>'baseline','after'=>'current'] as $side=>$field)foreach($expected[$side] as $metric=>$value)dc($group[$field][$metric]===$value||is_numeric($value)&&is_numeric($group[$field][$metric])&&abs($group[$field][$metric]-$value)<1e-12,$service.' '.$key.' '.$side.' '.$metric);
 }
 if($service==='gsc'){
  $upper=C::compare($a,$b,['query'],['country'=>'UA','device'=>'MOBILE']);
  $lower=C::compare($a,$b,['query'],['country'=>'ua','device'=>'mobile']);
  dc($upper['total_groups']>0&&$upper['groups']===$lower['groups'],'case insensitive country and device filters');
  dc(C::compare($a,$b,['query'],['url'=>'https://example.org/A'])['total_groups']===0,'case sensitive path filter');
 }
 $cases[$service]=$r;
 $ordered=$b;foreach($ordered['metric_provenance'] as &$prov)$prov['period']=array_reverse($prov['period'],true);unset($prov);dc(C::compare($a,$ordered,[$dimension])['status']===$r['status'],'MySQL JSON object ordering '.$service);

 $rowsReversed=$b;$rowsReversed['detail']['rows']=array_reverse($b['detail']['rows']);dc(C::compare($a,$rowsReversed,[$dimension])===$r,'row order independence '.$service);
 foreach(C::DIMENSIONS[$service] as $dim){$x=C::compare($a,$b,[$dim]);dc($x['total_groups']>0,'dimension '.$service.' '.$dim);}
 dc(C::compare($a,$b,C::DIMENSIONS[$service])['total_groups']>0,'all dimensions '.$service);
 dc(C::compare($a,$b,[$dimension],[$dimension=>'not found'])['reason']==='NO_MATCHING_BREAKDOWN','empty filter '.$service);
 $selected=$service==='gsc'?'alpha':'Direct';$x=C::compare($a,$b,[$dimension],[$dimension=>$selected]);dc($x['total_groups']===1&&$x['status']==='COMPARABLE','exact filter '.$service);
 dc(C::compare($a,$a,[$dimension])['groups']!==[],'repeat/self comparison '.$service);
 foreach(['value','unit','source','period'] as $key){$bad=$b;$metric=array_key_first($bad['metric_provenance']);$bad['metric_provenance'][$metric][$key]=$key==='value'?-99:'invalid';dc(C::compare($a,$bad,[$dimension])['status']==='INCOMPARABLE','corrupt provenance '.$service.' '.$key);}
 foreach(['property'=>'other','timezone'=>'UTC','sampled'=>true,'complete'=>false,'filters'=>['country'=>'US']] as $key=>$value){$bad=$b;foreach($bad['metric_provenance'] as &$p)$p['sample_scope']['source_context'][$key]=$value;unset($p);dc(C::compare($a,$bad,[$dimension])['status']==='INCOMPARABLE','context mismatch '.$service.' '.$key);}
 foreach(['timezone'=>'not-a-zone','property'=>'','filters'=>null] as $key=>$value){$left=$a;$right=$b;foreach([&$left,&$right] as &$report)foreach($report['metric_provenance'] as &$p)$p['sample_scope']['source_context'][$key]=$value;unset($report,$p);dc(C::compare($left,$right,[$dimension])['reason']==='REPORT_CONTEXT_NOT_COMPARABLE'&&C::compare($left,$right,[$dimension])['aggregate_comparison']['not_measured'][0]['reason']==='INVALID_SOURCE_CONTEXT','invalid equal context '.$service.' '.$key);}
 $bad=$b;array_pop($bad['detail']['rows']);dc(C::compare($a,$bad,[$dimension])['reason']==='INCOMPLETE_OR_INVALID_SAVED_DATASET','truncated preview '.$service);
 $bad=$b;unset($bad['detail']['rows']);dc(C::compare($a,$bad,[$dimension])['reason']==='INCOMPLETE_OR_INVALID_SAVED_DATASET','historical rows missing '.$service);
 $bad=$b;$bad['detail']['method']='different';dc(C::compare($a,$bad,[$dimension])['reason']==='DATASET_METHOD_MISMATCH','method details '.$service);
 $bad=$b;$bad['version']='older';dc(C::compare($a,$bad,[$dimension])['aggregate_comparison']['mismatched_fields']===['version'],'method version '.$service);
 $bad=$b;$bad['project_id']=8;dc(C::compare($a,$bad,[$dimension])['status']==='INCOMPARABLE','project identity '.$service);
 $bad=$b;unset($bad['metric_provenance']);dc(C::compare($a,$bad,[$dimension])['status']==='INCOMPARABLE','legacy provenance missing '.$service);
 foreach([[[],[],1],[['bogus'],[],1],[[$dimension,$dimension],[],1],[[$dimension],['bogus'=>'x'],1],[[$dimension],[$dimension=>[]],1],[[$dimension],[$dimension=>"a\n"],1],[[$dimension],[$dimension=>str_repeat('x',2049)],1],[[$dimension],[],0],[[$dimension],[],100001]] as [$dims,$filter,$page]){try{C::compare($a,$b,$dims,$filter,$page);throw new LogicException('invalid options accepted');}catch(InvalidArgumentException $e){dc(true,'invalid options '.$service);}}
}
[$a,$b]=$reports['ga4'];$bad=$b;$bad['detail']['currency']='EUR';dc(C::compare($a,$bad,['channel'])['reason']==='INCOMPLETE_OR_INVALID_SAVED_DATASET','detail/provenance currency mismatch');$bad=$b;foreach($bad['metric_provenance'] as &$p)if($p['unit']==='minor_currency_units')$p['currency']='EUR';unset($p);dc(C::compare($a,$bad,['channel'])['status']==='INCOMPARABLE','mixed currencies');
[$a,$b]=$reports['gsc'];$bad=$b;foreach($bad['metric_provenance'] as &$p)$p['period']['end']='2026-11-15';unset($p);dc(C::compare($a,$bad,['query'])['status']==='INCOMPARABLE','unequal duration');
$tz=$b;foreach($tz['metric_provenance'] as &$p)$p['sample_scope']['source_context']['timezone']='UTC';unset($p);$cases['timezone']=C::compare($a,$tz,['query']);
// Calendar duration across DST, without treating a local day as a fixed 86400 seconds.
$dstA=$fixtures['gsc']['baseline'];$dstB=$fixtures['gsc']['current'];$dstA['start']='2026-10-22';$dstA['end']='2026-10-28';$dstB['start']='2026-10-29';$dstB['end']='2026-11-04';foreach($dstA['rows'] as &$row)$row['date']='2026-10-22';unset($row);foreach($dstB['rows'] as &$row)$row['date']='2026-10-29';unset($row);dc(C::compare(resultFor('gsc',$dstA,1),resultFor('gsc',$dstB,2),['query'])['total_groups']===4,'DST equal calendar duration');
// Exact workbench row limit and pagination: every supplied query is unique.
$large=$fixtures['gsc']['baseline'];$large['rows']=[];for($i=0;$i<1000;$i++){$row=$fixtures['gsc']['baseline']['rows'][0];$row['query']=sprintf('q-%04d',$i);$large['rows'][]=$row;}
$la=resultFor('gsc',$large,21);$lb=resultFor('gsc',$large,22);$started=microtime(true);$first=C::compare($la,$lb,['query']);$last=C::compare($la,$lb,['query'],[],40);dc($first['total_groups']===1000&&$first['total_pages']===40,'1000 groups exact limit');dc(count($first['groups'])===25&&count($last['groups'])===25,'bounded pages');dc($first['groups'][0]['dimensions']['query']==='q-0000'&&$last['groups'][24]['dimensions']['query']==='q-0999','deterministic pagination');dc(C::compare($la,$lb,['query'],[],41)['groups']===[],'out of range page no duplicates');$elapsed=microtime(true)-$started;dc($elapsed<10,'bounded local runtime');
$tooLarge=$lb;$tooLarge['detail']['rows'][]=$tooLarge['detail']['rows'][0];dc(C::compare($la,$tooLarge,['query'])['reason']==='INCOMPLETE_OR_INVALID_SAVED_DATASET','over row limit rejected');
$out=getenv('AIVISIORY_COMPARISON_OUT')?:'';if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file(__DIR__.'/../'.$out.'/receipt.json')))throw new RuntimeException('INVALID_OR_SEALED_OUTPUT');
foreach($cases as $name=>$comparison)foreach(['en','ru','uk','ua'] as $lang){$saved=S::record($comparison,7,$lang);$snapshot=serialize($saved);$html=View::render($saved,$lang);dc(str_contains($html,T::get($lang)['page_limit']),'localized page scope '.$name.' '.$lang);$pdf=Pdf::render($saved,$lang);dc(str_starts_with($pdf,'%PDF-'),'PDF '.$name.' '.$lang);dc(serialize($saved)===$snapshot,'render immutable '.$name.' '.$lang);dc(str_contains(DatasetComparisonView::render($lang),'aria-live="polite"'),'accessible status '.$lang);if($out!==''&&$lang!=='ua'){if(!is_dir(__DIR__.'/../'.$out.'/pdf'))mkdir(__DIR__.'/../'.$out.'/pdf',0775,true);file_put_contents(__DIR__.'/../'.$out.'/pdf/'.$name.'-'.$lang.'.pdf',$pdf);}}
$evil=$fixtures['gsc']['baseline'];$evil['rows'][0]['query']='<img src=x onerror=alert(1)>'; $r=resultFor('gsc',$evil,3);$x=C::compare($r,$r,['query']);$html=View::render(S::record($x,7,'en'),'en');dc(!str_contains($html,'<img src=x')&&str_contains($html,'&lt;img'),'escaped group labels');
if($out!=='')file_put_contents(__DIR__.'/../'.$out.'/unit.json',json_encode(['status'=>'PASS','assertions'=>$count,'large_comparison_seconds'=>$elapsed,'memory_peak_bytes'=>memory_get_peak_usage(true),'cases'=>$cases],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
echo "PASS $count dataset comparison assertions\n";
