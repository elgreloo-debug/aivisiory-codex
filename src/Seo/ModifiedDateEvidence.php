<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Explicit supplied modification-date declarations, not actual content freshness. */
final class ModifiedDateEvidence {
 public const VERSION='modified-dates-20261110';
 public const PAGE_VERSION='page-seo-20261110-modified-dates';
 public static function inspect(\DOMXPath $xp):array {
  $values=[];$invalid=0;$normalized=[];$precisions=[];
  foreach($xp->query('//head/meta[@property or @name or @itemprop] | //time[@itemprop and @datetime and not(ancestor::template) and not(ancestor::noscript) and not(ancestor::svg)]') as $node){
   $keys=[];foreach(['property','name','itemprop'] as $attribute)$keys=array_merge($keys,preg_split('/\s+/',strtolower(trim($node->getAttribute($attribute))),-1,PREG_SPLIT_NO_EMPTY)?:[]);
   if(!array_intersect($keys,['article:modified_time','og:updated_time','datemodified','dcterms.modified','lastmod']))continue;
   if(count($values)>=100)throw new \InvalidArgumentException('DECLARATION_LIMIT');
   $raw=trim($node->getAttribute($node->nodeName==='time'?'datetime':'content'));if(strlen($raw)>64)throw new \InvalidArgumentException('MODIFICATION_DATE_LIMIT');$values[]=$raw;
   $date=self::normalize($raw);if($date===null){$invalid++;continue;}$normalized[]=$date['value'];$precisions[$date['precision']]=true;
  }
  $unique=array_values(array_unique($normalized));sort($unique,SORT_STRING);$mixed=count($precisions)>1;$conflict=!$mixed&&count($unique)>1;
  $e=['measurement_version'=>self::VERSION,'declarations'=>count($values),'valid_declarations'=>count($normalized),'invalid_declarations'=>$invalid,'unique_normalized_values'=>$unique,'mixed_precision'=>$mixed,'conflicting_values'=>$conflict,'actual_update_verified'=>false,'freshness_measured'=>false];
  return ['version'=>self::VERSION,'status'=>$invalid||$mixed||$conflict?'NEEDS_REVIEW':($values?'OBSERVED':'NOT_MEASURED'),'evidence'=>$e];
 }
 private static function normalize(string $value):?array {
  if(preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m))return (int)$m[1]>=1&&checkdate((int)$m[2],(int)$m[3],(int)$m[1])?['value'=>$value,'precision'=>'DATE']:null;
  if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d{1,6}))?(Z|[+-]\d{2}:\d{2})$/D',$value,$m))return null;
  if((int)$m[1]<1||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[4]>23||(int)$m[5]>59||(int)$m[6]>59)return null;
  $zone=$m[8];if($zone==='-00:00')return null;if($zone!=='Z'&&((int)substr($zone,1,2)>14||(int)substr($zone,4,2)>59||((int)substr($zone,1,2)===14&&(int)substr($zone,4,2)!==0)))return null;
  $fraction=str_pad($m[7]??'',6,'0');$text=substr($value,0,19).'.'.$fraction.($zone==='Z'?'+00:00':$zone);
  $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.uP',$text);if(!$date)return null;
  $date=$date->setTimezone(new \DateTimeZone('UTC'));if((int)$date->format('Y')<1||(int)$date->format('Y')>9999)return null;
  return ['value'=>$date->format('Y-m-d\TH:i:s.u\Z'),'precision'=>'INSTANT'];
 }
 public static function fromSignals(array $signals):array {
  $r=$signals['modified_date_evidence']??null;$valid=is_array($r)&&($r['version']??null)===self::VERSION&&in_array($r['status']??null,['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true)&&is_array($r['evidence']??null);
  return ['factor_id'=>'D18','source'=>'HTML_ONLY','status'=>$valid?$r['status']:'NOT_MEASURED','evidence'=>['measurement_version'=>self::VERSION]+($valid?$r['evidence']:[]),'limitation'=>'Explicit modification-date declarations in supplied static head metadata or time[itemprop=dateModified] only. Dates may be false or future-dated. Publication dates and arbitrary time elements are excluded. Actual content changes, recency, accuracy and freshness are not verified.'];
 }
}
