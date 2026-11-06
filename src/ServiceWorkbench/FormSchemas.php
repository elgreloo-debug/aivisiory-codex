<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Client form metadata derived from the current static workbench input contract. */
final class FormSchemas {
 public static function all():array {
  $rows=json_decode((string)file_get_contents(__DIR__.'/../../config/service_io_contracts_v511.json'),true,64,JSON_THROW_ON_ERROR);
  $out=[];
  foreach($rows as $row){
   $id=$row['service_id']??null;$schema=$row['workspace_data_schema']??null;
   if(!is_string($id)||!is_array($schema))continue;
   $branches=$schema['oneOf']??[$schema];
   $out[$id]=['branches'=>array_map(static fn(array $branch):array=>['properties'=>$branch['properties']??[],'required'=>$branch['required']??[],'label'=>$branch['branch_label']??[]],$branches),'note'=>$schema['note']??null,'schema_state'=>$schema['schema_state']??'STATIC_NOT_RUNTIME_VERIFIED'];
  }
  $out['technical_seo']['branches'][]=['properties'=>['url_inventory'=>['type'=>'object','description'=>'root, observed_at UTC, inventory_complete boolean, records[{url}]. Up to5000 same-origin records. Repeated request references only; no duplicate-content or indexing conclusion.']],'required'=>['url_inventory'],'label'=>['en'=>'Supplied URL inventory','ru'=>'Предоставленный список URL','uk'=>'Наданий список URL']];
  $out['technical_seo']['branches'][]=['properties'=>['site_graph'=>['type'=>'object','description'=>'Supplied same-origin graph: root, observed_at, inventory_complete, pages[{url,content_sha256?}], edges[{from,to}]. At most5000pages/50000edges and the shared1MiB input cap. No network verification.']],'required'=>['site_graph'],'label'=>['en'=>'Supplied site graph','ru'=>'Предоставленный граф сайта','uk'=>'Наданий граф сайту']];
  return $out;
 }
}
