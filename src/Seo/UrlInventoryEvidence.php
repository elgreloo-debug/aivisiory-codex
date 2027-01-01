<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/CanonicalFactorCatalog.php';require_once __DIR__.'/../ServiceWorkbench/Input.php';
use AIVisiory\ServiceWorkbench\Input;use AIVisiory\Crawl\UrlReference as U;
/** Repeated normalized request addresses in a supplied inventory; not duplicate page content. */
final class UrlInventoryEvidence {
 public const REPORT_VERSION='technical-inventory-rows-v1';
 public const VERSION='url-inventory-20261106';public const MAX_RECORDS=5000;
 public static function analyze(array $data):array {
  if(array_diff(array_keys($data),['root','observed_at','inventory_complete','records']))throw new \InvalidArgumentException('UNKNOWN_URL_INVENTORY_FIELD');
  $root=Input::url($data['root']??null);$at=Input::stamp($data['observed_at']??null);$complete=$data['inventory_complete']??null;if(!is_bool($complete))throw new \InvalidArgumentException('INVALID_INVENTORY_COMPLETENESS');$rows=Input::rows($data['records']??null,self::MAX_RECORDS,true);$groups=[];
  foreach($rows as $i=>$row){if(array_keys($row)!==['url'])throw new \InvalidArgumentException('INVALID_URL_INVENTORY_RECORD');$url=Input::url($row['url']);if(U::origin($url)!==U::origin($root))throw new \InvalidArgumentException('INVENTORY_ORIGIN_MISMATCH');$groups[$url][]=$i+1;}
  ksort($groups,SORT_STRING);$duplicates=[];$extra=0;foreach($groups as $url=>$positions)if(count($positions)>1){$duplicates[]=['normalized_url'=>$url,'record_numbers'=>$positions,'occurrences'=>count($positions)];$extra+=count($positions)-1;}
  // Keep a bounded preview in the A14 check and a single complete list of repeated addresses in detail.
  $shown=array_slice($duplicates,0,25);foreach($shown as &$g){$g['record_numbers_truncated']=count($g['record_numbers'])>25;$g['record_numbers']=array_slice($g['record_numbers'],0,25);}unset($g);
  $digest=hash('sha256',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$e=['measurement_version'=>self::VERSION,'root'=>$root,'observed_at'=>$at,'input_sha256'=>$digest,'inventory_declared_complete'=>$complete,'provided_records'=>count($rows),'unique_normalized_urls'=>count($groups),'duplicate_url_groups'=>count($duplicates),'duplicate_occurrences'=>$extra,'examples'=>$shown,'examples_truncated'=>count($duplicates)>25,'source_authenticity_verified'=>false];
  $status=$extra>0?'NEEDS_REVIEW':($rows&&$complete?'OBSERVED':'NOT_MEASURED');$observation=['factor_id'=>'A14','source'=>'USER_IMPORTED_DATA','status'=>$status,'evidence'=>$e,'limitation'=>'Repeated normalized same-origin request addresses in the supplied inventory only. Fragment, host/scheme case, default port and dot-segment equivalence do not prove separate duplicate indexed pages. Query order, parameter values, path case, percent encoding and trailing slash remain distinct. No content, redirects, canonical choice, actual crawl coverage or SEO harm verified. Inventory completeness is declared, not verified.'];
  $report=CanonicalFactorCatalog::report(CanonicalFactorCatalog::load(dirname(__DIR__,2).'/config/factors.json'),['factors'=>['A14'=>$observation]]);
  return ['method'=>self::VERSION,'scope'=>'SUPPLIED_URL_INVENTORY_ONLY','duplicate_addresses'=>$duplicates,'observed_at'=>$at,'inventory'=>$e,'metrics'=>['provided_records'=>count($rows),'unique_normalized_urls'=>count($groups),'observed_duplicate_occurrences'=>$extra,'observed_duplicate_url_groups'=>count($duplicates)],'url_inventory_factor_observations'=>['A14'=>$report['factors']['A14']]];
 }
}
