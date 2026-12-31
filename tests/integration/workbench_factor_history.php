<?php
declare(strict_types=1);
// Require actual customer report rows for the factors previously checked via fixture_import.
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../../src/Seo/FactorGuide.php';
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../support/ContentReviewCases.php';
require_once __DIR__.'/../support/SourceFactorCases.php';
require_once __DIR__.'/../support/ObservationCases.php';
require_once __DIR__.'/../support/Eight33.php';
require_once __DIR__.'/../support/pairs/runner.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);

[, $inputs]=pairCatalog();
$required=array_diff_key($inputs,array_flip(['G30','M18'])); // also measured by page controls
$f=new LargeDatasetFixture();
$db=$f->db;
$t=$f->tenant;
$u=$f->user;
$p=$f->projects[0];
$url='https://example.org/page';
try{
    $db->prepare("UPDATE projects SET hostname='example.org' WHERE id=? AND tenant_id=?")->execute([$p,$t]);
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$t,$p,$url,hash('sha256',$url,true)]);
    $page=(int)$db->lastInsertId();
    $saved=[];
    foreach([0,1] as $side){
        $after=(bool)$side;
        $cases=['content'=>['page_seo',contentReviewCase($after)],'observations'=>['page_seo',observedCase($after)]];
        foreach(pageFactorCases($after) as $service=>$data)$cases[$service]=[$service,$data];
        foreach(sourceFactorCases($after) as $service=>$data)$cases['source_'.$service]=[$service,$data];
        foreach(PAIR_SERVICES as $id){
            [$service,$data]=probeInputs($id,$side,$inputs[$id][$side][0]);
            $cases[$id]=[$service,$data];
        }
        $shop=eight33($p)[$after?'reference_after':'reference_before'];
        foreach($shop['schema_review']['exports'] as &$export){
            $body=json_decode($export['json'],true,16,JSON_THROW_ON_ERROR);
            $export['manifest']['page_url']=$body['page_url']=$url;
            $export['json']=json_encode($body,JSON_THROW_ON_ERROR);
            $export['manifest']['sha256']=hash('sha256',$export['json']);
        }
        unset($export);
        $cases['store']=['schema',$shop];
        foreach($cases as $case=>[$service,$data]){
            $saved[$side][$case]=Store::save($db,$t,$u,$p,$service,$data,bin2hex(random_bytes(16)),'ru',$page)['report_id'];
        }
    }
    $results=[];
    $expected=[observedExpected(false),observedExpected(true)];
    foreach($saved as $side=>$reports)foreach($reports as $case=>$id){
        $report=Store::get($db,$t,$u,$p,$id);
        foreach($report['result']['checks'] as $row){
            $code=$row['code'];
            if(in_array($code,PAIR_SERVICES,true)&&$case!==$code)continue;
            if(in_array($code,PAIR_EXPORTS,true)&&$case!=="store")continue;
            if(!isset($required[$code])||(!empty($results[$code])&&$results[$code]['case']!==$case))continue;
            if(!isset($row['status'],$row['evidence'])||empty($row['recommendation']))throw new RuntimeException("Incomplete $code");
            if($case==='observations'&&(!array_key_exists($code,$expected[$side])||
                !array_key_exists('value',$row['evidence'])||$row['evidence']['value']!==$expected[$side][$code]))
                throw new RuntimeException("Incorrect observation $code");
            $results[$code]['service']=$report['service_id'];
            $results[$code]['case']=$case;
            $results[$code]['samples'][]=['status'=>$row['status'],'evidence'=>$row['evidence']];
        }
    }
    $missing=array_diff_key($required,$results);
    if(count($results)!==160||$missing)throw new RuntimeException('Missing '.implode(',',array_keys($missing)));
    $routes=\AIVisiory\Seo\FactorGuide::routes('ru');
    foreach($results as $code=>$entry){
        if($routes[$code]['service']!==$entry['service'])throw new RuntimeException("Incorrect service for $code");
        $rows=$entry['samples'];
        if(count($rows)!==2||!array_intersect(array_column($rows,'status'),['OBSERVED','NEEDS_REVIEW']))
            throw new RuntimeException("No measurement for $code");
    }
    ksort($results);
    echo json_encode(['scope'=>'LOCAL_SYNTHETIC','workbench'=>$results],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}finally{
    $db->prepare("DELETE FROM service_runs WHERE tenant_id=?")->execute([$t]);
    $db->prepare("DELETE FROM project_urls WHERE tenant_id=?")->execute([$t]);
    $f->cleanup();
}
