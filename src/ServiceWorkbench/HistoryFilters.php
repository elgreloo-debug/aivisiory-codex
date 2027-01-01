<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Text.php';
require_once __DIR__.'/Catalog.php';

/** Shared MySQL clauses for service_runs r. Callers enforce membership and ownership. */
final class HistoryFilters {
 /** The exposed report number stays an exact lookup. Text matches localized labels, never report JSON. */
 private static function historyFilter(string $q,array $services,array $states,array &$params):string {
  if($q==='')return '';
  if(preg_match('/^#?([0-9]+)$/D',$q,$m)){
   if(strlen($m[1])>18)return ' AND 1=0';
   $params[]=$m[1];
   return ' AND r.id=?';
  }
  $matches=[];
  foreach(['service_id'=>$services,'state'=>$states] as $column=>$labels){
   $found=[];
   foreach($labels as $key=>$text)if(mb_stripos($text,$q,0,'UTF-8')!==false)$found[]=$key;
   if(!$found)continue;
   $matches[]='r.'.$column.' IN ('.implode(',',array_fill(0,count($found),'?')).')';
   array_push($params,...$found);
  }
  if(preg_match('/^[0-9][0-9 :\-]*[-:][0-9 :\-]*$/D',$q)){
   $matches[]='LOCATE(?,CAST(r.created_at AS CHAR))>0';
   $params[]=$q;
  }
  return $matches?' AND ('.implode(' OR ',$matches).')':' AND 1=0';
 }

 public static function compile(string $lang,string $q,string $sort):array {
  $labels=Text::history($lang);
  if(!isset($labels['sorts'][$sort])||strlen($q)>800||!mb_check_encoding($q,'UTF-8')
   ||mb_strlen($q,'UTF-8')>200||preg_match('/[\x00-\x1f\x7f]/',$q))
   throw new \InvalidArgumentException('INVALID_FILTER');
  $titles=[];
  if($q!==''||str_starts_with($sort,'service_')){
   $catalog=Catalog::all();
   foreach($catalog as $id=>$_)$titles[$id]=Catalog::title($id,$lang,$catalog);
  }
  $params=[];
  $where=self::historyFilter(trim($q),$titles,$labels['states'],$params);
  $orderParams=[];
  $order=match($sort){
   'newest'=>'r.created_at DESC,r.id DESC','oldest'=>'r.created_at ASC,r.id ASC',
   'id_asc'=>'r.id ASC','id_desc'=>'r.id DESC',
   'most_issues'=>'r.issues DESC,r.id DESC','fewest_issues'=>'r.issues ASC,r.id DESC',
   default=>null
  };
  if($order===null){
   $byService=str_starts_with($sort,'service_');
   $column=$byService?'service_id':'state';
   $values=$byService?$titles:$labels['states'];
   if(class_exists(\Collator::class)){
    $collator=new \Collator($lang==='ua'?'uk':$lang);
    $collator->asort($values,\Collator::SORT_STRING);
   }else{
    uasort($values,static fn($a,$b)=>strcmp(mb_strtolower($a,'UTF-8'),mb_strtolower($b,'UTF-8')));
   }
   $direction=str_ends_with($sort,'_asc')?'ASC':'DESC';
   $order='FIELD(r.'.$column.','.implode(',',array_fill(0,count($values),'?')).') '.$direction.',r.id DESC';
   $orderParams=array_keys($values);
  }
  return compact('where','params','order','orderParams');
 }
}
