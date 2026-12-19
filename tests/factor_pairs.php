<?php
declare(strict_types=1);
// Validate inventory first, then run isolated examples and failure controls.
$known=array_column(json_decode(file_get_contents(__DIR__.'/../config/factors.json'),true,512,JSON_THROW_ON_ERROR),'Factor','ID');
$rows=[];$examples=[];
foreach(file(__DIR__.'/fixtures/local/factor_pairs.tsv',FILE_IGNORE_NEW_LINES) as $line){
    $cells=explode("\t",$line);
    if(count($cells)!==3)throw new RuntimeException('Expected ID and two cases');
    [$id,$positive,$negative]=$cells;
    if(!isset($known[$id])||isset($rows[$id]))throw new RuntimeException("Unexpected $id");
    foreach([$positive,$negative] as $case){
        if(trim($case)===''||isset($examples[$case]))throw new RuntimeException("Empty or duplicate example $id");
        $examples[$case]=true;
    }
    $rows[$id]=true;
}
$open=0;
foreach($known as $id=>$name){
    $file=__DIR__."/../verification/full-acceptance/factor/$id.json";
    if(is_file($file)&&count(json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR)['gates'])===4)continue;
    if(!isset($rows[$id]))throw new RuntimeException("Missing pair $id");
    $open++;
}
echo "PASS $open open IDs, ".count($examples)." independent case descriptions, inventory only\n";
require __DIR__.'/pair_execution.php';
