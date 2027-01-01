<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\Executor as E;
use AIVisiory\ServiceWorkbench\Pdf;
$n=0;function sem278(bool $ok,string $message):void{global $n;$n++;if(!$ok)throw new RuntimeException($message);}
set_error_handler(static function(int $level,string $message):never{throw new ErrorException($message,0,$level);});
$f=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true);$inputs=$f['inputs'];$base=E::run('page_seo',$inputs['page_seo'],7,'en',['url'=>$f['url']]);$context=['url'=>$f['url'],'report'=>['id'=>1,'created_at'=>'2026-10-01 00:00:00','result'=>$base],'records'=>[]];
$validFactors=array_column(json_decode(file_get_contents(__DIR__.'/../config/factors.json'),true),'ID');
foreach(['en','ru','ua'] as $lang)foreach($inputs as $id=>$input){
 $r=E::run($id,$input,7,$lang,$context);
 foreach($r['metric_provenance'] as $k=>$m){sem278(is_scalar($m['value'])||$m['value']===null,$id.' scalar metric '.$k);sem278(isset($m['period']['kind'],$m['reliability'],$m['analyzed_at']),$id.' provenance');}
 foreach($r['recommendations'] as $rec){
  if($id==='decline_detection'&&!isset($input['content_context'])){
   sem278($rec['factor']===[],'an aggregate series cannot establish page factor P05');
  }else sem278($rec['factor']!==[]&&!array_diff($rec['factor'],$validFactors),$id.' valid factor mapping');
 }
 $pdf=Pdf::render(['id'=>1,'created_at'=>gmdate('c'),'result'=>$r],$lang);sem278(str_starts_with($pdf,'%PDF-1.4')&&str_ends_with($pdf,"%%EOF\n"),$id.' valid PDF envelope');
}
$r=E::run('action_plan',['findings'=>[['code'=>'MISSING_TITLE','severity'=>'low'],['code'=>'NOINDEX_META','severity'=>'critical']]],7,'ru');
sem278($r['recommendations'][0]['priority']==='P0'&&$r['recommendations'][0]['severity']==='critical'&&$r['recommendations'][0]['group']==='CRITICAL_FIXES','D01 preserve critical and sort first');
sem278($r['recommendations'][0]['factor']===['A03']&&$r['recommendations'][0]['category']==='TECHNICAL_SEO','D10 source factor/category');
foreach(['backlinks'=>'rows','revenue_attribution'=>'orders'] as $id=>$key){$input=$inputs[$id];$input[$key]=[];$r=E::run($id,$input,7);sem278($r['status']==='NEEDS_DATA','D04/D05 unknown empty imports');sem278(!array_filter($r['metrics'],static fn($v)=>$v!==null),'empty metrics null');}
$r=E::run('conversion_opportunities',$inputs['conversion_opportunities'],7);sem278($r['metric_provenance']['conversion_rate_percent']['unit']==='percent','D09 percent unit');
$r=E::run('ai_mentions',$inputs['ai_mentions'],7);$at=$inputs['ai_mentions']['responses'][0]['observed_at'];sem278($r['metric_provenance']['observations']['period']['start']===$at,'D06 imported date range');
$input=$inputs['post_fix_impact'];$input['baseline_period']=['start'=>'2026-09-01','end'=>'2026-09-30'];$input['current_period']=['start'=>'2026-10-01','end'=>'2026-10-26'];$r=E::run('post_fix_impact',$input,7);$p=$r['metric_provenance'];sem278($p['gsc.clicks.before']['period']['start']==='2026-09-01'&&$p['gsc.clicks.after']['period']['start']==='2026-10-01','D03 before/after periods');sem278($p['gsc.clicks.percent_change']['unit']==='percent','nested change percent');
// Older persisted records remain exportable; do not mutate their historical JSON.
$r['metric_provenance']=['legacy'=>['value'=>['before'=>10,'after'=>5],'unit'=>'legacy','currency'=>null,'period'=>['start'=>'2026-01-01','end'=>'2026-02-01']]];sem278(str_starts_with(Pdf::render(['id'=>1,'created_at'=>gmdate('c'),'result'=>$r],'ru'),'%PDF'),'D02 legacy array PDF no warnings');
$many=array_fill(0,100,['code'=>'NOINDEX_META','severity'=>'critical']);$r=E::run('action_plan',['findings'=>$many],7,'ru');$long=Pdf::render(['id'=>1,'created_at'=>gmdate('c'),'result'=>$r],'ru');preg_match('~/Type /Pages .*?/Count ([0-9]+)~s',$long,$pages);sem278(isset($pages[1])&&(int)$pages[1]>1,'multi-page PDF is paginated');
restore_error_handler();echo 'PASS service semantics v278: '.$n.' assertions;117 new service/language PDF renders plus legacy; no provider calls'.PHP_EOL;
