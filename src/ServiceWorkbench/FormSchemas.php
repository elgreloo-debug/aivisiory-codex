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
  if(isset($out['decline_detection'])){
   $base=$out['decline_detection']['branches'][0];
   $context=['type'=>'object','example'=>['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],'title'=>['en'=>'Content and metric context (JSON)','ru'=>'Контекст контента и метрики (JSON)','uk'=>'Контекст контенту й метрики (JSON)'],'description'=>['en'=>'Declare one page, metric, timezone and complete daily counts. The source remains unverified. Replace the example with your data.','ru'=>'Укажите одну страницу, метрику, часовой пояс и полные дневные счётчики. Источник не подтверждён. Замените пример своими данными.','uk'=>'Укажіть одну сторінку, метрику, часовий пояс і повні денні лічильники. Джерело не підтверджено. Замініть приклад власними даними.']];
   $content=$base;$content['label']=['en'=>'Content decline: complete daily counts','ru'=>'Снижение контента: полные дневные счётчики','uk'=>'Зниження контенту: повні денні лічильники'];$content['properties']['content_context']=$context;$content['required'][]='content_context';
   $content['properties']['_source_context']=['type'=>'object','example'=>['property'=>'','timezone'=>'','filters'=>(object)[],'complete'=>false,'sampled'=>true],'title'=>['en'=>'Source metadata for report comparison (JSON, optional)','ru'=>'Метаданные источника для сравнения отчётов (JSON, необязательно)','uk'=>'Метадані джерела для порівняння звітів (JSON, необов’язково)'],'description'=>['en'=>'Enter the actual resource, the same IANA timezone, filters, and explicit complete/sampled flags. Empty means unknown source scope; reports cannot be compared. Set complete=true and sampled=false only when supported by your export. Matching declarations do not authenticate a source.','ru'=>'Укажите фактический ресурс, тот же часовой пояс IANA, фильтры и явные complete/sampled. Пустое поле означает неизвестный охват: отчёты нельзя сравнить. Указывайте complete=true и sampled=false только по данным выгрузки. Совпадение деклараций не подтверждает подлинность источника.','uk'=>'Укажіть фактичний ресурс, той самий часовий пояс IANA, фільтри та явні complete/sampled. Порожнє поле означає невідоме охоплення: звіти не можна порівняти. Указуйте complete=true і sampled=false лише за даними вивантаження. Збіг декларацій не підтверджує справжність джерела.']];
   $base['label']=['en'=>'Generic numeric observations','ru'=>'Произвольные числовые наблюдения','uk'=>'Довільні числові спостереження'];
   $out['decline_detection']['branches']=[$base,$content];
  }
  return $out;
 }
}
