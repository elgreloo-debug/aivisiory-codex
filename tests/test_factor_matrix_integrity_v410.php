<?php
declare(strict_types=1);
$path=__DIR__.'/../verification/v409/factor_acceptance_matrix.csv';
$f=fopen($path,'rb');if(!$f)throw new RuntimeException('Matrix missing');
$head=fgetcsv($f,0,',','"','\\');if(!$head)throw new RuntimeException('Missing header');
$head[0]=preg_replace('/^\xEF\xBB\xBF/','',$head[0]);
$needed=['factor_id','associated_services','required_evidence','acceptance_criteria','factor_end_to_end_certified'];
foreach($needed as $name)if(!in_array($name,$head,true))throw new RuntimeException('Missing column '.$name);
$ids=[];$count=0;$uncertified=0;
while(($fields=fgetcsv($f,0,',','"','\\'))!==false){
 if(count($fields)!==count($head))throw new RuntimeException('Malformed CSV row '.($count+2));
 $row=array_combine($head,$fields);$id=$row['factor_id'];
 if(!preg_match('/^[A-Z][0-9]{2,3}$/',$id)||isset($ids[$id]))throw new RuntimeException('Duplicate or invalid factor '.$id);
 $ids[$id]=true;$count++;
 foreach($needed as $name)if(trim($row[$name])==='')throw new RuntimeException('Missing '.$name.' for '.$id);
 if($row['factor_end_to_end_certified']==='NO')$uncertified++;
 elseif($row['factor_end_to_end_certified']!=='YES')throw new RuntimeException('Unknown certification state '.$id);
}
fclose($f);
if($count!==349)throw new RuntimeException('Expected 349, found '.$count);
if($uncertified!==349)throw new RuntimeException('Unexpected certification change; require independently audited evidence');
echo "PASS: 349 unique factor rows, evidence/acceptance fields, no unearned certification v410\n";
