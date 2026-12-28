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
   // Project the current strict runtime contract instead of legacy draft row rules.
   $base['properties']['history']['minItems']=2;
   $base['properties']['history']['items']['additionalProperties']=false;
   unset($base['properties']['history']['items']['additionalPropertiesNote']);
   $genericHistory=[
    'en'=>'Supply 2–365 dated values in increasing order, using only date and value in each point.',
    'ru'=>'Передайте 2–365 значений по возрастанию дат; в каждой точке допустимы только date и value.',
    'uk'=>'Передайте 2–365 значень за зростанням дат; у кожній точці допустимі лише date і value.'
   ];
   $dailyHistory=[
    'en'=>'Supply 2–365 consecutive calendar days in the selected timezone in increasing date order. Use only date and value per point. Counts must be non-negative integers up to 9 007 199 254 740 991.',
    'ru'=>'Передайте данные за 2–365 календарных дней подряд в выбранном часовом поясе, по возрастанию дат. В каждой точке допустимы только date и value. Значения — неотрицательные целые числа до 9 007 199 254 740 991 включительно.',
    'uk'=>'Передайте дані за 2–365 календарних днів поспіль у вибраному часовому поясі, за зростанням дат. У кожній точці допустимі лише date і value. Значення — невід’ємні цілі числа до 9 007 199 254 740 991 включно.'
   ];
   $historyLimits=[
    'en'=>'Alerts describe a drop of at least 20% between adjacent supplied values. This does not establish a cause, a statistical trend or content quality. The absence of alerts does not rule out an overall decline or other problems. Source authenticity and freshness are not independently verified.',
    'ru'=>'Сигнал означает падение не менее 20% между соседними переданными значениями. Это не устанавливает причину, статистический тренд или качество контента. Отсутствие сигналов не исключает общего снижения или других проблем. Подлинность и актуальность источника независимо не проверены.',
    'uk'=>'Сигнал означає падіння щонайменше на 20% між сусідніми переданими значеннями. Це не встановлює причину, статистичний тренд або якість контенту. Відсутність сигналів не виключає загального зниження чи інших проблем. Справжність і актуальність джерела незалежно не перевірені.'
   ];
   foreach($historyLimits as $lang=>$limits)$base['properties']['history']['description'][$lang]=$genericHistory[$lang].' '.$limits;
   $context=['type'=>'object','example'=>['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'],'title'=>['en'=>'Content and metric context (JSON)','ru'=>'Контекст контента и метрики (JSON)','uk'=>'Контекст контенту й метрики (JSON)'],'description'=>['en'=>'Declare one page, metric, timezone and complete daily counts. The source remains unverified. Replace the example with your data.','ru'=>'Укажите одну страницу, метрику, часовой пояс и полные дневные счётчики. Источник не подтверждён. Замените пример своими данными.','uk'=>'Укажіть одну сторінку, метрику, часовий пояс і повні денні лічильники. Джерело не підтверджено. Замініть приклад власними даними.']];
   $content=$base;$content['label']=['en'=>'Page metric decline: complete daily counts','ru'=>'Снижение показателя страницы: полные дневные счётчики','uk'=>'Зниження показника сторінки: повні денні лічильники'];$content['properties']['content_context']=$context;$content['required'][]='content_context';
   $dailyRules=[
    'en'=>'With sampled=false, a strict daily decrease requires at least 3 days and a drop every day. The last 5 days are assessed separately: a drop of at least 20% from the first to the last value and at least 3 declines in 4 steps. The analysis date does not indicate when the data was collected.',
    'ru'=>'При sampled=false снижение день за днём требует минимум 3 дней и падения каждый день. Отдельно проверяются последние 5 дней ряда. Для длительного спада нужно падение минимум на 20% от первого значения к последнему и снижение хотя бы в 3 из 4 переходов. Дата анализа не показывает, когда собраны данные.',
    'uk'=>'За умови sampled=false зниження день за днем потребує щонайменше 3 днів і падіння щодня. Окремо перевіряються останні 5 днів ряду. Для тривалого спаду потрібне падіння щонайменше на 20% від першого значення до останнього і зниження принаймні у 3 з 4 переходів. Дата аналізу не показує, коли зібрано дані.'
   ];
   foreach($historyLimits as $lang=>$limits)$content['properties']['history']['description'][$lang]=$dailyHistory[$lang].' '.$limits.' '.$dailyRules[$lang];
   $content['properties']['history']['items']['properties']['value']['type']='integer';
   $content['properties']['history']['items']['properties']['value']['maximum']=9007199254740991;
   $content['properties']['_source_context']=['type'=>'object','example'=>(object)[],'title'=>['en'=>'Source metadata for report comparison (JSON, optional)','ru'=>'Метаданные источника для сравнения отчётов (JSON, необязательно)','uk'=>'Метадані джерела для порівняння звітів (JSON, необов’язково)'],'description'=>['en'=>'Enter the actual resource, the IANA timezone, filters, and explicit complete/sampled flags. Empty means unknown source scope; reports cannot be compared. Set complete=true and sampled=false only when supported by your export. Matching declarations do not authenticate a source.','ru'=>'Укажите фактический ресурс, часовой пояс IANA, фильтры и явные complete/sampled. Пустое поле означает неизвестный охват: отчёты нельзя сравнить. Указывайте complete=true и sampled=false только по данным выгрузки. Совпадение деклараций не подтверждает подлинность источника.','uk'=>'Укажіть фактичний ресурс, часовий пояс IANA, фільтри та явні complete/sampled. Порожнє поле означає невідоме охоплення: звіти не можна порівняти. Указуйте complete=true і sampled=false лише за даними вивантаження. Збіг декларацій не підтверджує справжність джерела.']];
   // Quality declarations apply to both runtime branches; never discard them on generic submit.
   $base['properties']['_source_context']=$content['properties']['_source_context'];
   $base['label']=['en'=>'Generic numeric observations','ru'=>'Произвольные числовые наблюдения','uk'=>'Довільні числові спостереження'];
   $out['decline_detection']['branches']=[$base,$content];
  }
  // Analytics::cannibalization consumes the same dated GSC rows as Analytics::gsc.
  $out['cannibalization']??=$out['gsc'];
  foreach($out['keyword_recommendations']['branches'] as $branch){
   if(isset($branch['properties']['rows'])){
    $out['keyword_research']??=['branches'=>[$branch]];
    break;
   }
  }
  // Explicit forms for the two modes previously exposed only as manual JSON.
  $out['seo_copilot']=['branches'=>[['properties'=>[
   'report_id'=>['type'=>'integer','minimum'=>1,'title'=>['en'=>'Saved report ID','ru'=>'ID сохранённого отчёта','uk'=>'ID збереженого звіту']],
   'intent'=>['type'=>'string','enum'=>['priorities','critical','summary'],'title'=>['en'=>'Review intent','ru'=>'Цель просмотра','uk'=>'Мета перегляду'],'enum_labels'=>[
    'priorities'=>['en'=>'Priorities','ru'=>'Приоритеты','uk'=>'Пріоритети'],'critical'=>['en'=>'Critical issues','ru'=>'Критические проблемы','uk'=>'Критичні проблеми'],'summary'=>['en'=>'Summary','ru'=>'Сводка','uk'=>'Підсумок']]]
  ],'required'=>['report_id'],'label'=>[]]]];
  $out['revenue_attribution']=['branches'=>[['properties'=>[
   'start'=>['type'=>'string','format'=>'date'],'end'=>['type'=>'string','format'=>'date'],
   'currency'=>['type'=>'string','maxLength'=>3],
   'model'=>['type'=>'string','enum'=>['last_touch','first_touch','linear'],'title'=>['en'=>'Attribution model','ru'=>'Модель атрибуции','uk'=>'Модель атрибуції'],'enum_labels'=>[
    'first_touch'=>['en'=>'First touch','ru'=>'Первое касание','uk'=>'Перший контакт'],'last_touch'=>['en'=>'Last touch','ru'=>'Последнее касание','uk'=>'Останній контакт'],'linear'=>['en'=>'Linear','ru'=>'Линейная','uk'=>'Лінійна']]],
   'orders'=>['type'=>'array','title'=>['en'=>'Orders and touchpoints (JSON)','ru'=>'Заказы и точки контакта (JSON)','uk'=>'Замовлення й точки контакту (JSON)'],
    'description'=>['en'=>'Use order ID, UTC time, revenue in minor currency units and the observed touchpoints. Replace the example with supplied data.','ru'=>'Укажите ID заказа, время UTC, выручку в минимальной единице валюты и наблюдаемые точки контакта. Замените пример своими данными.','uk'=>'Укажіть ID замовлення, час UTC, виторг у мінімальній одиниці валюти й спостережувані точки контакту. Замініть приклад власними даними.'],
    'example'=>[['id'=>'order1','occurred_at'=>'2026-10-26T10:00:00Z','revenue_cents'=>101,'touchpoints'=>[['id'=>'t1','occurred_at'=>'2026-10-26T09:00:00Z','url'=>'https://example.org/page','channel'=>'organic_search']]]]]
  ],'required'=>['start','end','currency','orders'],'label'=>[]]]];
  return $out;
 }
}
