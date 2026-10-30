<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$n=0;
$run=static function(string $id,array $input)use($gateway,&$n):array{
 $r=$gateway->executeLocal($id,$input);
 if(($r['service']??null)!==$id||($r['source']??null)!=='USER_SUPPLIED_DATA'||($r['status']??null)!=='LOCAL_ANALYSIS_NOT_LIVE'||!isset($r['output_contract']))throw new RuntimeException('BAD_RESULT '.$id);
 $n++;return $r;
};
$reject=static function(string $id,array $input)use($gateway,&$n):void{
 try{$gateway->executeLocal($id,$input);}catch(InvalidArgumentException $e){$n++;return;}
 throw new RuntimeException('ACCEPTED_INVALID '.$id);
};
$r=$run('action_plan',['findings'=>[['code'=>'MISSING_TITLE','severity'=>'low'],['code'=>'NOINDEX','severity'=>'critical']]]);
if($r['result']['actions'][0]['finding_code']!=='NOINDEX')throw new RuntimeException('ORDER');$n++;
$reject('action_plan',['findings'=>[['code'=>'x','severity'=>'critical']]]);
$reject('action_plan',['findings'=>[['code'=>'GOOD','severity'=>'urgent']]]);
$r=$run('decline_detection',['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>70]]]);
if(count($r['result']['alerts'])!==1)throw new RuntimeException('DECLINE');$n++;
$reject('decline_detection',['history'=>[['date'=>'2026-02-30','value'=>100],['date'=>'2026-03-01','value'=>70]]]);
$reject('decline_detection',['history'=>[['date'=>'2026-01-02','value'=>100],['date'=>'2026-01-01','value'=>70]]]);
$r=$run('post_fix_impact',['baseline'=>['gsc'=>['clicks'=>10,'impressions'=>100],'ga4'=>['sessions'=>20,'conversions'=>2]],'gsc'=>['clicks'=>15,'impressions'=>110],'ga4'=>['sessions'=>25,'conversions'=>3]]);
if($r['result']['attribution']!=='NOT_ESTABLISHED')throw new RuntimeException('ATTRIBUTION');$n++;
$reject('post_fix_impact',['baseline'=>['gsc'=>['clicks'=>10,'impressions'=>100],'ga4'=>['sessions'=>20,'conversions'=>2]],'gsc'=>['clicks'=>-1,'impressions'=>110],'ga4'=>['sessions'=>25,'conversions'=>3]]);
$rows=[['query'=>'blue widgets','clicks'=>1,'impressions'=>200,'position'=>6]];
foreach(['ctr_opportunities','ranking_opportunities'] as $id){$r=$run($id,['gsc_metrics'=>$rows]);if(count($r['result']['opportunities'])!==1)throw new RuntimeException('OPPORTUNITY '.$id);$n++;$reject($id,['gsc_metrics'=>[['query'=>'bad','clicks'=>20,'impressions'=>10,'position'=>5]]]);}
$r=$run('growth_opportunities',['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>90]],'keywords'=>['widget','widget']]);
if($r['result']['keyword_count']!==1)throw new RuntimeException('DEDUP');$n++;
$reject('growth_opportunities',['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>90]],'keywords'=>[123]]);
$r=$run('conversion_opportunities',['gsc'=>['clicks'=>20,'impressions'=>200],'ga4'=>['sessions'=>200,'conversions'=>0]]);
if(count($r['result']['flags'])<1)throw new RuntimeException('FLAGS');$n++;
$reject('conversion_opportunities',['gsc'=>['clicks'=>20,'impressions'=>10],'ga4'=>['sessions'=>200,'conversions'=>0]]);
$r=$run('keyword_recommendations',['url'=>'https://example.org/','topic'=>'  blue   widgets ']);
if($r['result']['topic']!=='blue widgets')throw new RuntimeException('TOPIC');$n++;
$reject('keyword_recommendations',['url'=>'https://user:pass@example.org/','topic'=>'widgets']);
$reject('keyword_recommendations',['url'=>'https://example.org/','topic'=>"a\x00b"]);
echo "PASS $n offline data matrix assertions\n";
