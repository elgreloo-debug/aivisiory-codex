<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_ENV')!=='test'
    ||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);

if(($argv[1]??'')==='worker'){
    $f=new LargeDatasetFixture();
    try{
        $db=$f->db;
        $url='https://large.example/client-'.$f->tenant;
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
           ->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
        $uid=(int)$db->lastInsertId();
        echo "READY\n";
        if(trim((string)fgets(STDIN))!=='GO')throw new RuntimeException('Start aborted');
        $times=[];$ids=[];
        foreach(['ru','uk','en'] as $lang)for($i=0;$i<4;$i++){
            $data=['html'=>'<html><body><h1>Client '.$f->tenant.'</h1><!--'.str_repeat('x',400000).'--></body></html>'];
            $start=hrtime(true);
            $key=bin2hex(random_bytes(16));
            $saved=Store::save($db,$f->tenant,$f->user,$f->projects[0],'metadata',$data,$key,$lang,$uid);
            $id=$saved['report_id'];
            $row=Store::get($db,$f->tenant,$f->user,$f->projects[0],$id);
            $times[]=(hrtime(true)-$start)/1e6;
            if($row['result']['detail']['metadata_input_sha256']!==hash('sha256',$data['html'])
                ||$row['result']['billing_status']!=='NOT_BILLABLE')throw new RuntimeException('Result mismatch');
            $retry=Store::save($db,$f->tenant,$f->user,$f->projects[0],'metadata',$data,$key,$lang,$uid);
            if(!$retry['replayed']||$retry['report_id']!==$id)throw new RuntimeException('Duplicate report');
            $ids[]=$id;
        }
        echo json_encode([$f->tenant,$ids,$times],JSON_THROW_ON_ERROR)."\n";
    }finally{
        foreach(['service_alerts','service_runs','project_urls'] as $table)
            $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
        $f->cleanup();
    }
    exit;
}
$jobs=[];
try{
    for($i=0;$i<4;$i++){
        $proc=proc_open([PHP_BINARY,'-d','display_errors=stderr',__FILE__,'worker'],[['pipe','r'],['pipe','w'],STDERR],$pipes);
        if(!is_resource($proc))throw new RuntimeException('Cannot start worker');
        $jobs[]=[$proc,$pipes];
    }
    foreach($jobs as [,$io])if(fgets($io[1])!=="READY\n")throw new RuntimeException('Worker setup');
    $start=hrtime(true);
    foreach($jobs as [,$io])fwrite($io[0],"GO\n");
    $times=$reports=$clients=[];
    foreach($jobs as [$proc,$io]){
        [$tenant,$ids,$ms]=json_decode((string)fgets($io[1]),true,8,JSON_THROW_ON_ERROR);
        $clients[]=$tenant;
        array_push($reports,...$ids);
        array_push($times,...$ms);
        if(proc_close($proc)!==0)throw new RuntimeException('Worker failed');
    }
    if(count(array_unique($reports))!==48||count(array_unique($clients))!==4)throw new RuntimeException('Invalid scope');
    sort($times);
    printf("PASS 4 tenants, 48 save/read cycles, %.3f s, p50 %.2f ms, p95 %.2f ms\n",(hrtime(true)-$start)/1e9,$times[23],$times[45]);
}finally{
    foreach($jobs as [$proc,$io]){
        foreach($io as $pipe)if(is_resource($pipe))fclose($pipe);
        if(is_resource($proc))proc_close($proc);
    }
}
