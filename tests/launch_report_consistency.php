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
