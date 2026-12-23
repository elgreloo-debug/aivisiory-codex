<?php
declare(strict_types=1);
use AIVisiory\Impact\{DailyMetricStore,ImpactDashboard,ImpactCalculator};
use AIVisiory\Seo\SeoOutcomeReport;
require_once __DIR__.'/../src/ImpactDashboard.php';
require_once __DIR__.'/../src/Seo/SeoOutcomeReport.php';
function verifyImpact(bool $valid,string $name):void{
    if(!$valid)throw new RuntimeException($name);
}
$store=new class implements DailyMetricStore{
    public array $money=[0,12];
    public array $codes=['USD','USD'];
    public function read(int $tenant,int $project,int $url,string $source,string $start,string $end,string $country,string $device,string $searchType,string $definition,string $version):array{
        $i=$start==='2025-01-01'?0:1;
        return [['source'=>$source,'metric_date'=>$start,'data_state'=>'OK','currency'=>$this->codes[$i],'revenue'=>$this->money[$i]]];
    }
};
$dashboard=new ImpactDashboard($store);
$run=fn()=>$dashboard->report(['tenant_id'=>1,'allowed_project_ids'=>[2],'owns_url'=>fn($t,$p,$u)=>[$t,$p,$u]===[1,2,3]],
    ['project_id'=>2,'url_id'=>3,'source'=>'ga4','metric'=>'revenue','before_start'=>'2025-01-01','before_end'=>'2025-01-01',
     'after_start'=>'2025-01-02','after_end'=>'2025-01-02']);
$r=$run();
verifyImpact($r['currency']==='USD'&&$r['comparison']['delta']===12.0&&$r['comparison']['relative_pct']===null,'zero base');
$store->money[0]=null;
verifyImpact($run()['status']==='INSUFFICIENT_DATA','missing revenue');
$store->money[0]=8;
foreach(['EUR',null,''] as $code){
    $store->codes[0]=$code;
    $out=$run();
    verifyImpact($out['status']==='NOT_COMPARABLE'&&!isset($out['comparison']['delta']),'currency mismatch');
}
foreach(['ctr','average_position'] as $metric){
    verifyImpact(ImpactCalculator::summarize([['source'=>'gsc','impressions'=>1]],'gsc',$metric)['value']===null,'missing numerator');
}
$html=['source'=>'LIVE_HTML','checks'=>[['id'=>'title','status'=>'PASS']]];
$report=SeoOutcomeReport::build($html,$html,[['source'=>'GSC','metric'=>'average_position','comparison'=>[
    'status'=>'OBSERVED_CHANGE','before'=>10,'after'=>8,'direction'=>'WORSENED','delta'=>123,'relative_pct'=>999]]]);
$row=$report['business_metrics'][0];
verifyImpact($row['delta']===-2.0&&$row['direction']==='IMPROVED'&&$row['relative_pct']===-20.0,'position arithmetic');
echo "PASS missing values, currencies, zero baseline and rank direction\n";
