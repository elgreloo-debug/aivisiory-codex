<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ImpactCalculator.php';
require_once __DIR__.'/../src/ImpactDashboard.php';
use AIVisiory\Impact\{ImpactDashboard,DailyMetricStore};
$ui=file_get_contents(__DIR__.'/../public/assets/js/vision.js');
foreach(['impact-days','impact-dates','impact-charts','renderTrend','days.value','before_start','before_end','row_count','organic_only'] as $needle)
    if(!str_contains($ui,$needle))throw new RuntimeException("Missing $needle");
$store=new class implements DailyMetricStore {
    public bool $gap=false;
    public function read(int $tenant,int $project,int $url,string $source,string $start,string $end,string $country,string $device,string $searchType,string $definition,string $version):array{
        $rows=[];
        for($day=$start;$day<=$end;$day=gmdate('Y-m-d',strtotime($day.' UTC +1 day'))){
            if($this->gap && $day===$end)continue;
            $rows[]=['source'=>$source,'metric_date'=>$day,'data_state'=>'OK','clicks'=>0,'organic_sessions'=>2];
        }
        return $rows;
    }
};
$api=new ImpactDashboard($store);
$auth=['tenant_id'=>1,'allowed_project_ids'=>[2],'owns_url'=>fn($t,$p,$u)=>$u===3];
$input=['project_id'=>2,'url_id'=>3,'before_start'=>'2025-01-01','before_end'=>'2025-01-07',
        'after_start'=>'2025-01-08','after_end'=>'2025-01-14','daily'=>'1'];
foreach(['gsc'=>'clicks','ga4'=>'organic_sessions'] as $source=>$metric){
    $args=compact('source','metric')+$input;
    $store->gap=false;
    $r=$api->report($auth,$args);
    if($r['status']!=='OBSERVED_CHANGE'||$r['daily'][1][6]['date']!=='2025-01-14'||
        $r['before']['value']!==($source==='gsc'?0.0:14.0)||$r['organic_only']!==($source==='ga4'))
        throw new RuntimeException('Incorrect daily data');
    $store->gap=true;
    $r=$api->report($auth,$args);
    if($r['row_count']!==[6,6]||$r['daily']!==[]||isset($r['comparison']['delta']))throw new RuntimeException('Gaps compared');
}
echo "PASS daily trends, date coverage, organic sessions, missing days and observed zeroes\n";
