<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor as E,Analytics as A,Catalog,Input};
use AIVisiory\Audit\DiagnosticReport;
$n=0;function v276(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
function bad276(callable $fn,string $why):void{try{$fn();}catch(InvalidArgumentException $e){v276(true,$why);return;}v276(false,$why);}
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);$inputs=$fixture['inputs'];$context=['url'=>$fixture['url']];$base=E::run('page_seo',$inputs['page_seo'],7,'ru',$context);$context['report']=['id'=>1,'created_at'=>'2026-10-26 10:00:00','result'=>$base];$context['records']=[['id'=>1,'service_id'=>'page_seo']];
v276(count(Catalog::all())===39,'35 services plus4 named feature modes');
foreach(Catalog::all() as $id=>$definition){$out=E::run($id,$inputs[$id],7,'ru',$context);v276($out['service']===$id&&$out['status']==='PARTIAL',$id.' bounded actual execution');v276($out['source']!=='MOCK_FIXTURE'&&$out['billing_status']==='NOT_BILLABLE',$id.' source/billing');v276($out['metrics']!==[]||$out['detail']!==[],$id.' computed output');foreach($out['recommendations'] as $rec)v276(!array_diff(DiagnosticReport::FIELDS,array_keys($rec)),$id.'23fields');if($id!=='history'){ $empty=E::run($id,[],7,'en',$context);v276(in_array($empty['status'],['NEEDS_DATA','NEEDS_CONNECTION'],true)&&$empty['metrics']===[],$id.' missing source never succeeds');}}
$g=A::gsc($inputs['gsc']);v276($g['metrics']['clicks']===3&&$g['metrics']['impressions']===150,'GSC totals');v276(abs($g['metrics']['position']-9.3333333333)<0.00001,'impression weighted position');
$v=A::ga4($inputs['ga4']);v276($v['metrics']['conversion_rate']===.02&&$v['metrics']['conversions']===3,'session conversion distinct from event count');
$a=A::attribution($inputs['revenue_attribution']);v276(array_column($a['allocations'],'revenue_cents')===[51,50]&&$a['metrics']['revenue_cents']===101,'linear allocation exact cents');
foreach(['first_touch','last_touch'] as $model){$d=$inputs['revenue_attribution'];$d['model']=$model;v276(A::attribution($d)['allocations'][0]['revenue_cents']===101,$model.' allocation');}
$d=$inputs['revenue_attribution'];$d['orders'][]=$d['orders'][0];bad276(fn()=>A::attribution($d),'duplicate order rejected');$d=$inputs['gsc'];$d['rows'][]=$d['rows'][0];bad276(fn()=>A::gsc($d),'duplicate GSC row');
$d=$inputs['ga4'];$d['rows'][0]['converted_sessions']=101;bad276(fn()=>A::ga4($d),'inconsistent converted sessions');
$c=A::cannibalization($inputs['cannibalization']);v276(count($c['overlaps'])===1,'same-day query overlap');$d=$inputs['cannibalization'];$d['rows'][1]['date']='2026-10-21';v276(A::cannibalization($d)['overlaps']===[],'different days not called simultaneous overlap');
$d=$inputs['ai_page_analysis'];$d['suggestions'][0]['fact_ids']=['not-real'];bad276(fn()=>E::run('ai_page_analysis',$d,7,'en',$context),'invented fact reference');$d=$inputs['ai_page_analysis'];$d['suggestions'][0]['suggested_content']='<img onerror="alert(1)">';bad276(fn()=>E::run('ai_page_analysis',$d,7,'en',$context),'active draft rejected');
$ps=E::run('pagespeed',$inputs['pagespeed'],7,'en',$context);v276($ps['metrics']['lcp_ms']===4500&&$ps['detail']['assessments']['lcp_ms']['band']==='poor','p75 nearest rank, correct boundary');v276(count($ps['recommendations'])===1,'only observed non-good CWV recommended');
$kw=A::keywords($inputs['keyword_research']);v276(count($kw['clusters'])===1&&$kw['keywords'][1]['difficulty']===null,'lexical clustering and missing metric null');
$bl=E::run('broken_links',$inputs['broken_links'],7,'en',$context);v276($bl['metrics']['broken_observations']===1,'provided linked404 diagnosed');
$ai=E::run('ai_mentions',$inputs['ai_mentions'],7,'en',$context);v276($ai['metrics']['entity_matches']===1&&!str_contains(json_encode($ai),'Where to find parts?'),'AI observation computed, prompt not retained');
$no=E::run('gsc',array_replace($inputs['gsc'],['rows'=>[]]),7,'en',$context);v276($no['status']==='NEEDS_DATA'&&$no['metrics']['clicks']===null,'empty imported metrics are not zero traffic');
bad276(fn()=>Input::clean(['nested'=>['access_token'=>'never store']]),'secret fields blocked');bad276(fn()=>E::run('unknown',[],7),'unknown service');
echo "PASS service workbench v276: $n assertions,39 bounded operations; no provider calls or full-service certificate\n";
