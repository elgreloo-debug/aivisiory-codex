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
  $profiles=json_decode(file_get_contents(__DIR__.'/../../config/service_p0_contracts_20261106.json'),true,64,JSON_THROW_ON_ERROR);
  foreach($profiles['services'] as $id=>$profile)$out[$id]=['branches'=>array_map(static fn(array $branch):array=>['properties'=>$branch['properties'],'required'=>$branch['required'],'label'=>$branch['branch_label']],$profile['branches']),'note'=>$profiles['transport_note'],'schema_state'=>$profiles['state']];
  return $out;
 }
}
