<?php
declare(strict_types=1);
use AIVisiory\Research\{Study,StudyFocus};
require_once __DIR__.'/../src/Research/Study.php';
require_once __DIR__.'/../src/Research/StudyFocus.php';

$study=new Study('example.org');
foreach([10=>0,11=>1,12=>1,13=>1,14=>1,15=>0,16=>2,17=>0,18=>2,19=>1,20=>1,21=>0] as $type=>$count){
    $rows=$study->run($type,$study->examples($type))['result'];
    [$focus,$help]=StudyFocus::select($type,$rows);
    if(count($focus)!==$count||($type!==21&&count(explode('|',$help))!==3))
        throw new RuntimeException("Invalid review selection $type");
}
$matrix=[
    10=>[['pages'=>2,'conflict'=>false],['pages'=>null,'conflict'=>false]],
    11=>[['conflict'=>true],['conflict'=>null]],
    15=>[['model'=>'net','amount'=>0],['model'=>'first','amount'=>0]],
    17=>[['effect'=>-2],['effect'=>0]],
    20=>[['own'=>false,'gap'=>1],['own'=>true,'gap'=>1]]
];
foreach($matrix as $id=>[$flag,$skip]){
    $rows=array_fill(0,500,$skip);
    $rows[]=$flag;
    if(StudyFocus::select($id,$rows)[0]!==[$flag])throw new RuntimeException("Issue on final page $id");
}
echo "PASS 12 study examples, five 501-row boundary cases\n";
