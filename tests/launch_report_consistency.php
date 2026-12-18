<?php
declare(strict_types=1);
// php tests/launch_report_consistency.php < kpi.json [previous report via argv[1]]
function auditRows(string $text):array{
    $rows=[];
    foreach(explode("\n",$text) as $line){
        $cells=array_map('trim',explode('|',$line));
        if(count($cells)!==9||!preg_match('/^\d+ %$/D',$cells[4]))continue;
        $id=$cells[1];
        if(isset($rows[$id]))throw new RuntimeException("Duplicate report ID $id");
        foreach([3,4,6] as $n)if(!preg_match('/^\d+ %$/D',$cells[$n])||(int)$cells[$n]>100)
            throw new RuntimeException("Invalid percentage $id");
        if(!preg_match('/^[+-]?\d+$/D',$cells[5])||(int)$cells[5]!==((int)$cells[4]-(int)$cells[3])
            ||(int)$cells[6]!==100-(int)$cells[4])throw new RuntimeException("Incorrect change or remainder $id");
        $rows[$id]=[(int)$cells[3],(int)$cells[4]];
    }
    if(count($rows)!==31+33+35+349)throw new RuntimeException('Incomplete launch report inventory');
    return $rows;
}
$kpi=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if(($kpi['errors']??null)!==[])throw new RuntimeException('Stale or missing KPI proof');
$current=auditRows(file_get_contents(__DIR__.'/../docs/LAUNCH_REPORT_RU.md'));
// A local backup pass must stay tied to the exact scheduler and restore drill.
$root=dirname(__DIR__);
$overlay=json_decode(file_get_contents($root.'/config/local_acceptance_overlay_20261116.json'),true,512,JSON_THROW_ON_ERROR);
$local=$overlay['overrides']['backup:local']??[];
$complete=($local['status']??null)==='COMPLETE_LOCAL';
if($current['backup:local'][1]!==($complete?100:0))throw new RuntimeException('Local backup status mismatch');
if($complete){
    $path=$local['evidence']??'';
    if(!preg_match('~^verification/backup-local-[0-9]+/review\.json$~D',$path))throw new RuntimeException('Missing local backup review');
    $proof=json_decode(file_get_contents("$root/$path"),true,512,JSON_THROW_ON_ERROR);
    if(($proof['ci']['conclusion']??null)!=='success'||!preg_match('/^[a-f0-9]{40}$/D',$proof['ci']['headSha']??'')
        ||($proof['restore']['fixture_rows']??0)!==1000000||($proof['restore']['local_drill']['within_rto']??null)!==true)
        throw new RuntimeException('Missing backup drill');
    foreach(['src/Operations/LocalSchedule.php','src/Operations/ScheduleHealth.php','src/Operations/StreamSnapshot.php',
        'src/Operations/StreamBackupRotation.php','src/Operations/BackupAlert.php','tests/integration/backup_local.php',
        'tests/integration/stream_snapshot_restore_20261106.php','tests/integration/stream_backup_rotation_20261106.php',
        'scripts/operations_schedule.php','scripts/operations_health.php'] as $file){
        if(!isset($proof['sources'][$file]))throw new RuntimeException("Missing backup source $file");
    }
    foreach($proof['sources'] as $file=>$digest){
        if(!preg_match('~^(?:config|scripts|src|tests)/[a-zA-Z0-9_/]+\.(?:php|json)$~D',$file)
            ||!hash_equals($digest,hash_file('sha256',"$root/$file")))throw new RuntimeException("Stale backup evidence $file");
    }
    echo "PASS local backup evidence and source hashes\n";
}
foreach(['imports:million-json'=>['import'],'resilience:faults'=>['worker','wallet'],'resilience:observability'=>['alerts'],'resilience:soak'=>['worker','services']] as $id=>$suites){
    $entry=$overlay['overrides'][$id]??[];
    $accepted=($entry['status']??null)==='COMPLETE_LOCAL';
    if($current[$id][1]!==($accepted?100:0))throw new RuntimeException("Report mismatch $id");
    if(!$accepted)continue;
    $proof=json_decode(file_get_contents($root.'/'.$entry['evidence']),true,512,JSON_THROW_ON_ERROR);
    foreach($suites as $suite){
        if(($proof['ci'][$suite]['conclusion']??null)!=='success'||empty($proof['checks'][$suite]))
            throw new RuntimeException("Missing CI results $suite");
    }
    if(empty($proof['general'][$id]))throw new RuntimeException("No source hashes $id");
    if($id==='resilience:soak'){
        $run=$proof['soak']??[];
        $samples=$run['samples_bytes']??[];
        if(($run['seconds']??0)<300||($run['cases']??0)!==51||($run['cycles']??0)<30
            ||($run['executions']??0)!==51*$run['cycles']||($run['peak_bytes']??INF)>128*1048576
            ||($run['slowest_seconds']??INF)>60||count($samples)<11||end($samples)-$samples[1]>8*1048576)
            throw new RuntimeException('Missing or failed 300 second local load profile');
    }
    foreach($proof['general'][$id] as $file=>$digest){
        if(!is_file("$root/$file")||!hash_equals($digest,hash_file('sha256',"$root/$file")))
            throw new RuntimeException("Stale evidence $id $file");
    }
    echo "PASS $id CI and source hashes\n";
}
if(isset($argv[1])){
    $old=auditRows(file_get_contents($argv[1]));
    foreach($current as $id=>[$previous])if(($old[$id][1]??null)!==$previous)
        throw new RuntimeException("Incorrect previous percentage $id");
}
foreach(['service'=>10,'factor'=>4] as $group=>$total){
    $expected=0;
    foreach($kpi[$group]['ids'] as $key){
        if(!str_starts_with($key,$group.'/'))throw new RuntimeException("Wrong group $key");
        $id=explode('/',$key,2)[1];
        if(($current[$id][1]??null)!==100)throw new RuntimeException("Accepted ID missing $key");
        $expected++;
    }
    foreach($kpi['missing'] as $key=>$missing){
        if(!str_starts_with($key,$group.'/'))continue;
        $id=explode('/',$key,2)[1];
        $percent=(int)round(100*($total-count($missing))/$total);
        if(($current[$id][1]??null)!==$percent)throw new RuntimeException("Unproven percentage $key");
        $expected++;
    }
    if($expected!==$kpi[$group]['total'])throw new RuntimeException("Incomplete $group inventory");
}
echo "PASS 448 report rows, changes, remaining percentages and service/factor KPI agreement\n";

// The detailed registry and the priority queue must enumerate the same work once.
foreach(['LAUNCH_PRIORITY_PLAN_RU.md','LAUNCH_REPORT_RU.md'] as $document){
    $body=file_get_contents(__DIR__.'/../docs/'.$document);
    preg_match_all('/^\| *(\d+) *\| *№([0-9,]+) +—/m',$body,$rows);
    $ids=array_map('intval',explode(',',implode(',',$rows[2])));
    sort($ids);
    if(array_map('intval',$rows[1])!==range(1,34)||$ids!==range(1,45))
        throw new RuntimeException("Missing, duplicated or misnumbered tasks in $document");
    if(isset($groups)&&$groups!==$rows[2])throw new RuntimeException('Plan and report priorities diverged');
    $groups=$rows[2];
}
echo "PASS 45 tasks in 34 matching priority groups\n";
