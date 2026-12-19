<?php
declare(strict_types=1);
function flattenLabels(array $labels,string $prefix=''):array {
    $out=[];
    foreach($labels as $k=>$v){
        $key=$prefix.'/'.$k;
        if(is_array($v))$out+=flattenLabels($v,$key);
        elseif(is_string($v))$out[$key]=$v;
    }
    ksort($out);
    return $out;
}
$issues=[];$inventory=[];
foreach(glob(__DIR__.'/../src/*/*Text.php') as $file){
    $class='AIVisiory\\'.basename(dirname($file)).'\\'.basename($file,'.php');
    require_once $file;
    if(!class_exists($class))throw new RuntimeException($class);
    foreach((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $m){
        if((string)$m->getReturnType()!=="array"||!$m->isStatic()||$m->getNumberOfParameters()!==1||!in_array($m->getParameters()[0]->name,['lang','locale'],true))continue;
        $id=basename($file,'.php').'::'.$m->name;
        $maps=[];
        foreach(['en','ru','uk'] as $lang)$maps[$lang]=flattenLabels($m->invoke(null,$lang));
        if(flattenLabels($m->invoke(null,"ua"))!==$maps["uk"])$issues[]="$id ua differs from uk";
        $keys=array_unique(array_merge(...array_values(array_map('array_keys',$maps))));
        $inventory[$id]=count($keys);
        foreach($keys as $key)foreach($maps as $lang=>$labels){
            $v=$labels[$key]??null;
            // A boolean has no unit suffix. Its actual value must still be localized.
            if($id==="MetricText::labels"&&$key==="/boolean"&&$v===""){
                $units=$m->invoke(null,$lang);
                foreach([true,false] as $flag){
                    $value=trim(AIVisiory\ServiceWorkbench\MetricText::value(["value"=>$flag,"unit"=>"boolean"],$units));
                    if($value!==["en"=>["No","Yes"],"ru"=>["Нет","Да"],"uk"=>["Ні","Так"]][$lang][(int)$flag])$issues[]="bad boolean $lang";
                }
                continue;
            }
            if($v===null||!trim($v)||!preg_match('//u',$v))$issues[]="$id$key $lang missing";
            elseif(preg_match(['en'=>'/[а-яёіїєґ]/iu','ru'=>'/[іїєґ]/iu','uk'=>'/[ыэъё]/iu'][$lang],$v))$issues[]="$id$key $lang ".mb_substr($v,0,50);
        }
    }
}
echo count($inventory)." dictionaries, ".array_sum($inventory)." keys, ".count($issues)." issues\n";
foreach($issues as $s)echo $s,"\n";
if($issues)exit(1);
echo "PASS locale inventory\n";
