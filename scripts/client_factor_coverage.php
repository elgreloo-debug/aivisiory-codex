<?php
declare(strict_types=1);
// CLI-only, local controls. Never count stored registry entries as measured results.
if(PHP_SAPI!=='cli')exit(77);
chdir(dirname(__DIR__));
function controlOutput(array $command):string{
 $process=proc_open([PHP_BINARY,...$command],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>STDERR],$pipes);
 if(!is_resource($process))throw new RuntimeException('Unable to start controls');
 $out=stream_get_contents($pipes[1]);
 fclose($pipes[1]);
 if(proc_close($process)!==0)throw new RuntimeException('Failed '.implode(' ',$command));
 return trim($out);
}
$registry=json_decode(file_get_contents('config/factors.json'),true,32,JSON_THROW_ON_ERROR);
$matrix=array_fill_keys(array_column($registry,'ID'),[]);
if(count($matrix)!==349||count($registry)!==349)throw new RuntimeException('Invalid registry');
$report=json_decode(controlOutput(['scripts/run_factor_pairs.php','--strict']),true,64,JSON_THROW_ON_ERROR);
$paired=[];
foreach($report['cases'] as $label=>$row){
 if(!preg_match('/^([A-Z][0-9]{2})\.([AB])$/D',$label,$m)||!isset($matrix[$m[1]])||
    $row['status']!=='PASS'||$row['application']['status']!=='PASS'||$row['catalog']!=='PASS')
  throw new RuntimeException('Unconfirmed pair '.$label);
 $paired[$m[1]][$m[2]]=true;
}
if(count($paired)<162)throw new RuntimeException('Missing original controls');
foreach($paired as $id=>$sides){
 if(!isset($sides['A'],$sides['B']))throw new RuntimeException('Incomplete pair '.$id);
 $matrix[$id][]='reference';
}
foreach(['page_factor_controls'=>'page','import_factor_controls'=>'import','client_capture_controls'=>'capture'] as $file=>$label){
 $out=controlOutput(["tests/$file.php"]);
 if(!preg_match('/^PASS ([0-9]+) (?:factor|imported|capture) pairs ([A-Z0-9,]+)$/D',$out,$m))
  throw new RuntimeException('Unexpected output from '.$file);
 $ids=explode(',',$m[2]);
 if(count(array_unique($ids))!==(int)$m[1]||count($ids)!==(int)$m[1])throw new RuntimeException('Repeated or missing ID');
 foreach($ids as $id){
  if(!isset($matrix[$id]))throw new RuntimeException('Unknown factor '.$id);
  $matrix[$id][]=$label;
 }
}
require_once 'src/Seo/FactorGuide.php';
foreach(['ru','uk','en'] as $lang){
 $routes=\AIVisiory\Seo\FactorGuide::routes($lang);
 if(count($routes)!==349||array_diff_key($matrix,$routes))throw new RuntimeException("Missing input route $lang");
 foreach($routes as $id=>$route){
  if(trim($route['title'])===''||trim($route['input'])==='')throw new RuntimeException("Missing guidance $id");
 }
}
$covered=count(array_filter($matrix));
if($covered!==count($matrix))throw new RuntimeException('Coverage regression');
echo json_encode(['scope'=>'LOCAL_SYNTHETIC','commercial_acceptance'=>false,'covered'=>$covered,'total'=>count($matrix),
 'uncovered'=>array_keys(array_filter($matrix,static fn($v)=>!$v)),'sources'=>$matrix],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
