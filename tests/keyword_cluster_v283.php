<?php
declare(strict_types=1);
if(!function_exists("mb_strtolower")){function mb_strtolower(string $s, ?string $encoding=null):string{return strtolower($s);}}
require_once __DIR__.'/../src/ServiceWorkbench/Analytics.php';
use AIVisiory\ServiceWorkbench\Analytics;
$base=['period_start'=>'2026-01-01','period_end'=>'2026-01-31','rows'=>[['keyword'=>'car parts'],['keyword'=>'parts car'],['keyword'=>'car parts online'],['keyword'=>'garden soil']]];
// Adapt to the input period contract used by the project.
$base=['start'=>'2026-01-01','end'=>'2026-01-31','rows'=>$base['rows']];
try{$a=Analytics::keywords($base);$b=Analytics::keywords(array_replace($base,['rows'=>array_reverse($base['rows'])]));
 if($a['clusters']!==$b['clusters']||$a['keywords']!==$b['keywords'])throw new RuntimeException('Input order changed clusters');
 if($a['metrics']['clusters']!==2)throw new RuntimeException('Expected two lexical groups');
 echo "PASS keyword deterministic clustering\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
