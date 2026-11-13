<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$n=0;$old=date_default_timezone_get();
function dc(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function dcReject(array $input,string $code='INVALID_HISTORY'):void{try{E::run('decline_detection',$input,7);throw new LogicException('ambiguous input accepted');}catch(InvalidArgumentException $e){dc($e->getMessage()===$code,'strict decline schema');}}
$base=['history'=>[['date'=>'2011-12-29','value'=>100],['date'=>'2011-12-30','value'=>50]]];
try{
 foreach(['UTC','Pacific/Apia','America/New_York','Europe/Kyiv','Pacific/Kiritimati'] as $tz){date_default_timezone_set($tz);$before=serialize($base);$r=E::run('decline_detection',$base,7);dc($r['metrics']===['points_checked'=>2,'alerts'=>1],'same result '.$tz);dc($r['detail']['alerts'][0]['previous_date']==='2011-12-29'&&$r['detail']['alerts'][0]['date']==='2011-12-30'&&$r['detail']['alerts'][0]['comparison_days']===1,'Gregorian skipped civil date '.$tz);dc(date_default_timezone_get()===$tz&&serialize($base)===$before,'timezone and input unchanged '.$tz);
  $dst=E::run('decline_detection',['history'=>[['date'=>'2026-03-07','value'=>100],['date'=>'2026-03-09','value'=>50]]],7);dc($dst['detail']['alerts'][0]['comparison_days']===2,'calendar days across DST '.$tz);
 }
 foreach(['currency','metric','unit','timezone','value_typo'] as $field){$bad=$base;$bad['history'][0][$field]='USD';$bad['history'][1][$field]='EUR';dcReject($bad);}
 foreach(['currency'=>'USD','metric'=>'sessions','timezone'=>'UTC','history_typo'=>[],'ignored'=>null] as $field=>$value)dcReject($base+[$field=>$value]);
 foreach([null,0,[],false,'PROVIDER_VERIFIED','USER_SUPPLIED_DATA'] as $origin)dcReject($base+['_input_origin'=>$origin],'INVALID_INPUT_ORIGIN');
 foreach(['USER_IMPORTED'] as $origin){$r=E::run('decline_detection',$base+['_input_origin'=>$origin],7);dc($r['metrics']['alerts']===1,'supported origin marker remains compatible');}
 foreach(['2026-02-29','2024-02-30','2026-01-01T00:00:00Z','2026-01-01+03:00',"2026-01-01\n"] as $date)dcReject(['history'=>[['date'=>$date,'value'=>100],['date'=>'2026-03-01','value'=>50]]]);
 foreach(['en','ru','uk','ua'] as $lang){$r=E::run('decline_detection',$base+['_source_context'=>['complete'=>false]],7,$lang);dc($r['metrics']['alerts']===1&&$r['recommendations']===[],'quality declaration preserved '.$lang);}
}finally{date_default_timezone_set($old);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Host timezone independent Gregorian dates,DST,strict root/point keys,origin types,quality;no mutation']).PHP_EOL;
