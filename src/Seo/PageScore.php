<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Versioned, deterministic score of eight HTML checks; not a Google ranking metric. */
final class PageScore {
 public const VERSION='html8-v2-metadata';
 public const WEIGHTS=['http_status'=>20,'title'=>15,'meta_description'=>10,'h1'=>15,'canonical'=>10,'image_alt'=>10,'html_lang'=>10,'viewport'=>10];
 public static function calculate(array $report):array {
  if(($report['source']??null)!=='LIVE_HTML'||!isset($report['checks'])||!is_array($report['checks']))throw new \InvalidArgumentException('INVALID_REPORT');
  $found=[];
  foreach($report['checks'] as $check){
   $id=$check['id']??null;$status=$check['status']??null;
   if(!is_string($id)||!array_key_exists($id,self::WEIGHTS)||isset($found[$id])||!in_array($status,['PASS','ISSUE'],true))throw new \InvalidArgumentException('INVALID_CHECK');
   $found[$id]=$status;
  }
  $details=[];$earned=0;$possible=0;
  foreach(self::WEIGHTS as $id=>$weight){
   $status=$found[$id]??'NOT_CHECKED';
   if($status!=='NOT_CHECKED'){$possible+=$weight;if($status==='PASS')$earned+=$weight;}
   $details[]=['id'=>$id,'weight'=>$weight,'status'=>$status,'earned'=>$status==='PASS'?$weight:0];
  }
  // A missing check is not silently counted as a pass or a failure.
  $complete=$possible===100;
  return ['score'=>$complete?$earned:null,'score_status'=>$complete?'CALCULATED':'INCOMPLETE',
   'score_version'=>self::VERSION,'earned_points'=>$earned,'possible_points'=>$possible,
   'criteria'=>$details,'scope'=>'HTML_ON_PAGE_ONLY',
   'disclaimer'=>'Оценка восьми HTML-проверок; не отражает позиции, индексацию, трафик и не гарантирует рост в Google.'];
 }
}
