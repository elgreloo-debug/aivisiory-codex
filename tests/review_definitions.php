<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/ObservationReview.php';
use AIVisiory\Seo\ObservationReview;
$names=array_column(json_decode(file_get_contents('config/factors.json'),true,512,JSON_THROW_ON_ERROR),'Factor','ID');
$expected=array_merge(array_keys(ObservationReview::FIELDS),['B27','C22','J07','J08','G30','H13','N04','N05','N06','N12']);
$process=proc_open([PHP_BINARY,'scripts/run_factor_pairs.php','--strict'],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
$report=json_decode(stream_get_contents($pipes[1]),true,512,JSON_THROW_ON_ERROR);
fclose($pipes[1]);
if(proc_close($process)!==0||$report['application']!==['PASS'=>324])throw new RuntimeException('Incomplete controls');
$seen=[];
foreach(file('docs/review/FACTOR_DEFINITIONS_RU.md') as $line){
    if(!preg_match('/^\| [A-Z]\d\d /',$line))continue;
    $fields=array_map('trim',explode('|',trim($line,"| \r\n")));
    if(count($fields)!==5)throw new RuntimeException('Definition columns');
    [$id,$name,$unit,$meaning,$limit]=$fields;
    if(isset($seen[$id])||!in_array($id,$expected,true)||$name!==$names[$id]||!$meaning||!$limit||$meaning===$limit)
        throw new RuntimeException($id);
    $seen[$id]=true;
    foreach(['A','B'] as $side){
        $case=$report['cases']["$id.$side"];
        $value=$case['application']['actual'];
        $reference=$case['expected'];
        if($id==='B27')$reference=count($reference);
        $value=match($id){
            'B27','J08'=>$value['gap_phrases'],
            'J07'=>$value['shared_gaps'],
            'C22'=>[$value['lab_p75_ms'],$value['field_single_ms']],
            'G30','N04','N05','N06','N12'=>$value['review_errors']===0,
            'H13'=>$value['review_errors'],
            default=>$value
        };
        $valid=$value===null||match($unit){
            'флаг'=>is_bool($value),
            'мс'=>is_array($value)&&count($value)===2,
            'группы','путь'=>is_array($value)&&array_is_list($value),
            'фразы'=>is_int($value),
            'товары','элементы','байты'=>is_int($value)||is_float($value),
            '%'=>is_numeric($value)&&$value>=0&&$value<=100,
            'сумма'=>is_numeric($value),
            default=>false
        };
        if(!$valid||!array_key_exists('actual',$case['application'])||($value!==$reference&&
            !(is_float($value)&&is_int($reference)&&$value===(float)$reference)))
            throw new RuntimeException("$id.$side ".json_encode($value));
    }
    echo "PASS $id A+B $unit\n";
}
if(count($seen)!==58||array_diff($expected,array_keys($seen)))throw new RuntimeException('Incomplete definitions');
echo "PASS 58 definitions, 116 cases and all 324 regression controls\n";
