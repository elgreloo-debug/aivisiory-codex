<?php
declare(strict_types=1);
// Validate the reviewed scope against authoritative IDs and separately authored cases.
// This command never writes the acceptance registry.
chdir(dirname(__DIR__));
function validateDefinition(array $fields,array $names,array $seen,string $group):void {
    if(count($fields)!==5)throw new RuntimeException('Invalid column count');
    [$id,$name,$unit,$meaning,$limit]=$fields;
    if(!preg_match('/^[A-Z][0-9]{2}$/D',$id)||$id[0]!==$group||isset($seen[$id])||($names[$id]??null)!==$name)
        throw new RuntimeException("Invalid identity $id");
    if(!in_array($unit,['да/нет','%','п. п.','список фраз','список тем','число оформлений','категория',
        'число сущностей','мс','сеансы','ответы и %','число ответов и %','число потерь','да/нет и число потерь',
        'число стартов','число заказов','денег на заказ','денежная сумма','CSS-пиксели','визиты',
        'число отказов','число элементов','число хостов','позиция','число H1 и H2','позиции','поиски за год',
        'баллы 0–100','число регистраций','число событий','число строк','значение исходной метрики'],true)
        ||$meaning===''||$limit===''||$meaning===$limit)throw new RuntimeException("Incomplete definition $id ($unit)");
}
$names=array_column(json_decode(file_get_contents('config/factors.json'),true,512,JSON_THROW_ON_ERROR),'Factor','ID');
$spec=[];
foreach(glob('docs/factor-specs/*.md') as $file){
    foreach(file($file,FILE_IGNORE_NEW_LINES) as $line){
        if(!preg_match('/^\| [A-Z]\d\d /',$line))continue;
        $fields=array_map('trim',explode('|',trim($line,'|')));
        validateDefinition($fields,$names,$spec,basename($file,'.md'));
        $spec[$fields[0]]=$fields;
    }
}
if(count($spec)!==101)throw new RuntimeException('Review scope changed');
foreach([[1=>'Other'],[2=>''],[3=>''],[4=>''],[0=>'H99']] as $bad){
    try{validateDefinition($bad+$spec['H30'],$names,[],'H');}
    catch(RuntimeException){continue;}
    throw new RuntimeException('Malformed definition accepted');
}
$process=proc_open([PHP_BINARY,'scripts/run_factor_pairs.php'],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
$result=json_decode(stream_get_contents($pipes[1]),true,512,JSON_THROW_ON_ERROR);
fclose($pipes[1]);
if(proc_close($process)!==0||$result['required_failures']||$result['accepted']||$result['ci_verified'])
    throw new RuntimeException('Control execution failed');
foreach($spec as $id=>$fields){
    foreach(['A','B'] as $side){
        $case=$result['cases']["$id.$side"];
        $app=$case['application'];
        $same=array_key_exists("actual",$app)&&($app["actual"]===$case["expected"]||
            (is_float($app["actual"])&&is_int($case["expected"])&&$app["actual"]===(float)$case["expected"]));
        if($case["status"]!=="PASS"||$app["status"]!=="PASS"||!$same)
            throw new RuntimeException("Missing application proof $id.$side");
        $v=$app['actual'];
        if($v!==null&&match($fields[2]){
            'да/нет','да/нет и число потерь'=>!is_bool($v),
            'категория'=>!is_string($v),
            'список фраз','список тем','число H1 и H2','число ответов и %'=>!is_array($v),
            '%','баллы 0–100'=>!is_numeric($v)||$v<0||$v>100,
            default=>!is_int($v)&&!is_float($v)
        })throw new RuntimeException("Unit mismatch $id.$side");
    }
    echo "PASS $id ",json_encode([$result['cases']["$id.A"]['application']['actual'],$result['cases']["$id.B"]['application']['actual']],JSON_THROW_ON_ERROR),"\n";
}
echo "PASS 101 definitions, 202 application cases, 5 validation failures rejected\n";
