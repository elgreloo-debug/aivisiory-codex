<?php
declare(strict_types=1);
require_once 'src/ImpactEndpoint.php';
require_once 'src/PageCitations.php';
require_once 'src/ServiceWorkbench/Executor.php';
use AIVisiory\Impact\{ImpactDashboard,DailyMetricStore,PageCitations};
use AIVisiory\ServiceWorkbench\Executor;

$store=new class implements DailyMetricStore {
    public array $pairs;
    public function read(int $tenant,int $project,int $url,string $source,string $start,string $end,string $country,string $device,string $searchType,string $definition,string $version):array {
        [$clicks,$impressions]=$this->pairs[$start==='2025-01-01'?0:1];
        return [['source'=>$source,'metric_date'=>$start,'clicks'=>$clicks,'impressions'=>$impressions,'data_state'=>'OK']];
    }
};
$api=new ImpactDashboard($store);
$auth=['tenant_id'=>1,'allowed_project_ids'=>[2],'owns_url'=>fn($t,$p,$u)=>$u===3];
$query=['project_id'=>2,'url_id'=>3,'before_start'=>'2025-01-01','before_end'=>'2025-01-01',
        'after_start'=>'2025-01-02','after_end'=>'2025-01-02','daily'=>'1'];
foreach([[[10,100],[3,50],[-5,-2]],[[3,100],[6,200],[3,0]],[[0,0],[6,200],null],[[1,null],[3,20],null],[[10,1],[3,20],null]] as [$a,$b,$expected]){
    $store->pairs=[$a,$b];
    $data=$api->report($auth,$query);
    $parts=$data['click_components']??null;
    if($expected!==null&&$parts['recoverable_at_previous_ctr']!==round(max(0,-$expected[1]),2))throw new RuntimeException('hypothetical CTR gap');
    if($expected===null?$parts!==null:([$parts['impressions'],$parts['ctr']]!=$expected))throw new RuntimeException('click components');
}
$input=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true)['inputs']['ai_mentions'];
$input['responses']=[$input['responses'][0]];
$build=fn($d)=>Executor::run('ai_mentions',$d,2,'ru',[]);
$page='https://example.org/page';
$input['responses'][0]['observed_at']='2025-01-01T10:00:00Z';
$a=$build($input);
$input['responses'][0]['observed_at']='2025-01-02T10:00:00Z';
$input['responses'][0]['citations']=[$page.'2'];
$b=$build($input);
$compare=fn($row)=>PageCitations::compare($a,$row,2,$page,['2025-01-01','2025-01-01'],['2025-01-02','2025-01-02']);
if($compare($b)!==['sample'=>1,'mentions'=>[1,1],'links'=>[1,0]])throw new RuntimeException('mentions confused with citations');
foreach(['model','provider','prompt_sha256','observed_at','entity','duplicate','suppressed','project','version','origin'] as $field){
    $changed=$b;
    switch($field){
        case 'entity':$changed['detail']['entity']='Different';break;
        case 'duplicate':$changed['detail']['observations'][]=$b['detail']['observations'][0];break;
        case 'suppressed':$changed['detail']['data_quality']['recommendations_suppressed']=true;break;
        case 'project':$changed['project_id']=3;break;
        case 'version':$changed['version']='different';break;
        case 'origin':$changed['source']='DEMO';break;
        default:$changed['detail']['observations'][0][$field]='different';
    }
    if($compare($changed)!==null)throw new RuntimeException($field);
}
echo "PASS clicks decomposition, exact-page citations, 10 incompatible GEO samples rejected\n";
