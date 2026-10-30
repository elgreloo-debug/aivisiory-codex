<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Compare the same deterministic check IDs in two immutable reports. */
final class PageCheckDiff {
 public static function compare(array $older,array $newer):array {
  foreach([$older,$newer] as $report){
   if(($report['source']??null)!=='LIVE_HTML'||!isset($report['checks'])||!is_array($report['checks']))throw new \InvalidArgumentException('INVALID_REPORT');
  }
  // Direct diff callers must not compare two unrelated URLs as if they were
  // successive snapshots. Legacy snapshots may omit the URL in both reports.
  $oldUrl=$older['url']??null;$newUrl=$newer['url']??null;
  if($oldUrl!==null||$newUrl!==null){
   if(!is_string($oldUrl)||!is_string($newUrl)||$oldUrl===''||$oldUrl!==$newUrl)throw new \InvalidArgumentException('REPORT_URL_MISMATCH');
  }
  $index=static function(array $checks):array {
   $out=[];
   foreach($checks as $check){
    $id=$check['id']??null;$status=$check['status']??null;
    if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$id)||!in_array($status,['PASS','ISSUE'],true)||isset($out[$id]))throw new \InvalidArgumentException('INVALID_CHECK');
    $evidence=$check['evidence']??'';$recommendation=$check['recommendation']??null;
    if(!is_string($evidence)||($recommendation!==null&&!is_string($recommendation)))throw new \InvalidArgumentException('INVALID_CHECK_EVIDENCE');
    $out[$id]=['id'=>$id,'status'=>$status,'evidence'=>$evidence,'recommendation'=>$recommendation];
   }
   return $out;
  };
  $a=$index($older['checks']);$b=$index($newer['checks']);
  $result=['fixed'=>[],'new_issues'=>[],'remaining'=>[],'still_passed'=>[],'added_checks'=>[],'removed_checks'=>[]];
  foreach($b as $id=>$current){
   if(!isset($a[$id])){$result['added_checks'][]=$current;continue;}
   $before=$a[$id];$entry=['id'=>$id,'before'=>$before,'after'=>$current];
   if($before['status']==='ISSUE'&&$current['status']==='PASS')$result['fixed'][]=$entry;
   elseif($before['status']==='PASS'&&$current['status']==='ISSUE')$result['new_issues'][]=$entry;
   elseif($current['status']==='ISSUE')$result['remaining'][]=$entry;
   else $result['still_passed'][]=$entry;
  }
  foreach($a as $id=>$check)if(!isset($b[$id]))$result['removed_checks'][]=$check;
  $result['summary']=[];
  foreach(['fixed','new_issues','remaining','still_passed','added_checks','removed_checks'] as $key)$result['summary'][$key]=count($result[$key]);
  return $result;
 }
}
