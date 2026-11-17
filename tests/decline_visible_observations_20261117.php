<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
use AIVisiory\ServiceWorkbench\{Executor,View,DeclineObservations};
$n=0;$fixtures=[];
function visibleObservation(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
foreach(['en','ru','ua'] as $lang)foreach([false,true] as $content)foreach([false,true] as $imported)foreach(['normal','sampled','no-alert'] as $case){
 $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>$case==='no-alert'?90:80]],'_source_context'=>['sampled'=>$case==='sampled']];
 if($content)$data['content_context']=['page_url'=>'https://example.com/observations','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];if($imported)$data['_input_origin']='USER_IMPORTED';
 $r=Executor::run('decline_detection',$data,7,$lang);$alerts=$case==='no-alert'?0:1;visibleObservation($r['metrics']['alerts']===$alerts,'literal alerts');visibleObservation(count($r['recommendations'])===($case==='normal'?1:0),'advice remains independent');
 $html=View::render(['id'=>1,'created_at'=>'2026-11-17 00:00:00','result'=>$r],$lang);$doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($doc);$tables=$xp->query('//section[@class="decline-observations"]//table');visibleObservation($tables->length===($alerts?1:0),'visible table independent of advice');
 if($alerts){$labels=DeclineObservations::labels($lang);visibleObservation($xp->query('//section[@class="decline-observations"]//caption')->item(0)->textContent===$labels['caption'],'localized caption');visibleObservation($xp->query('//section[@class="decline-observations"]//th[@scope="col"]')->length===6,'column semantics');visibleObservation($xp->query('//section[@class="decline-observations"]//tbody/tr')->length===1,'one measured interval');$cells=$xp->query('//section[@class="decline-observations"]//tbody/tr/td');$values=[];foreach($cells as $cell)$values[]=$cell->textContent;visibleObservation($values===['2026-01-01','2026-01-02','100','80','-20','1'],'literal interval values');}
 $fixtures[]=['lang'=>$lang,'labels'=>DeclineObservations::labels($lang),'result'=>$r];
}
$evil=$fixtures[0]['result'];$evil['detail']['alerts'][0]['date']='<img src=x onerror=alert(1)>';$html=DeclineObservations::render($evil,'en');visibleObservation(!str_contains($html,'<img')&&str_contains($html,'&lt;img'),'untrusted display text escaped');$evil['service']='action_plan';visibleObservation(DeclineObservations::render($evil,'en')==='','other service unchanged');
if(isset($argv[1])){if(!preg_match('~^verification/[a-z0-9-]+/fixtures\.json$~D',$argv[1])||file_exists($argv[1]))throw new RuntimeException('NEW_FIXTURE_OUTPUT_REQUIRED');file_put_contents($argv[1],json_encode($fixtures,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
echo json_encode(['status'=>'PASS','checks'=>$n,'profiles'=>count($fixtures),'scope'=>'Literal normal/sampled/no-alert results through serverHTML,localized table headers/values/escaping;no fabricated recommendations,not full service acceptance']).PHP_EOL;
