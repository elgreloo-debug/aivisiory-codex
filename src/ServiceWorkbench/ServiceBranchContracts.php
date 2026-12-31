<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Branch discrimination only; scalar/row validators remain the existing independent processors. */
final class ServiceBranchContracts {
 public static function profiles():array{static $p=null;return $p??=json_decode(file_get_contents(__DIR__.'/../../config/service_p0_contracts_20261106.json'),true,64,JSON_THROW_ON_ERROR);}
 public static function validate(string $service,array $data):void {
  if($data===[])return;
  if($service==='technical_seo'){
   if(array_key_exists('url_inventory',$data)){if(array_diff(array_keys($data),['url_inventory','_input_origin']))throw new \InvalidArgumentException('URL_INVENTORY_BRANCH_CONFLICT');}
   elseif(array_key_exists('site_graph',$data)){if(array_diff(array_keys($data),['site_graph','_input_origin']))throw new \InvalidArgumentException('GRAPH_BRANCH_CONFLICT');}
   elseif(!array_key_exists('html',$data))throw new \InvalidArgumentException('INVALID_TECHNICAL_BRANCH');
   elseif(array_intersect(array_keys($data),['rows','topic']))throw new \InvalidArgumentException('GRAPH_BRANCH_CONFLICT');
  }
  if($service==='keyword_recommendations'&&array_key_exists('heading_phrases',$data)){
   if($data['heading_phrases']!==true||!is_string($data['html']??null)||array_diff(array_keys($data),['html','url','heading_phrases']))
    throw new \InvalidArgumentException('KEYWORD_BRANCH_CONFLICT');
   return;
  }
  if($service==='keyword_recommendations'){
   $rows=array_key_exists('rows',$data);$allowed=$rows?['start','end','rows','_source_context','_input_origin']:['url','topic','_input_origin'];
   if(array_diff(array_keys($data),$allowed))throw new \InvalidArgumentException('KEYWORD_BRANCH_CONFLICT');
   if($rows&&is_array($data['rows']))foreach($data['rows'] as $row)if(is_array($row)&&array_diff(array_keys($row),['keyword','volume','difficulty','intent','target_url']))throw new \InvalidArgumentException('UNKNOWN_KEYWORD_FIELD');
  }
  if($service==='fix_verification'&&array_key_exists('report_id',$data))Input::integer($data['report_id'],1);
 }
}
