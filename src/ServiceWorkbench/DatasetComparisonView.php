<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DatasetComparisonText.php';
require_once __DIR__.'/SavedMetricComparison.php';
final class DatasetComparisonView {
 public static function render(string $lang):string {
  $t=DatasetComparisonText::get($lang);$e=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $out='<section id="dataset-comparison" aria-labelledby="dataset-comparison-title"><h3 id="dataset-comparison-title">'.$e($t['title']).'</h3><p id="dataset-comparison-help">'.$e($t['help']).'</p><form id="dataset-comparison-form" aria-describedby="dataset-comparison-help">';
  foreach(['baseline','current'] as $side)$out.='<label>'.$e($t[$side]).'<input name="compare_'.$side.'" type="number" min="1" step="1" required></label>';
  $dimensions=match($lang){
   'ru'=>['query'=>'Запрос','url'=>'URL','device'=>'Устройство','country'=>'Страна','channel'=>'Канал'],
   'ua','uk'=>['query'=>'Запит','url'=>'URL','device'=>'Пристрій','country'=>'Країна','channel'=>'Канал'],
   default=>['query'=>'Query','url'=>'URL','device'=>'Device','country'=>'Country','channel'=>'Channel'],
  };
  // One URL option works for both providers. Keep the original default.
  $groups=['query'=>'GSC','url'=>'','device'=>'GSC','country'=>'GSC','channel'=>'GA4'];
  $keys=['query','url','device','country'];
  for($size=2;$size<=4;++$size) {
   for($mask=1;$mask<16;++$mask) {
    $fields=[];
    foreach($keys as $bit=>$field) if($mask & (1<<$bit)) $fields[]=$field;
    if(count($fields)===$size) $groups[implode(',',$fields)]='GSC';
   }
  }
  $groups['url,channel']='GA4';
  $out.='<label>'.$e($t['dimensions']).'<select name="group_by">';
  foreach($groups as $group=>$source){
   $label=implode(' + ',array_map(static fn(string $field):string=>$dimensions[$field],explode(',',$group)));
   if($source!=='')$label.=' ('.$source.')';
   $out.='<option value="'.$e($group).'">'.$e($label).'</option>';
  }
  $out.='<option value="__metrics">'.$e($t['scalar_mode']).'</option></select></label>';
  foreach($dimensions as $key=>$label)$out.='<label>'.$e($t['filter'].' · '.$label).'<input name="filter_'.$key.'" type="text" maxlength="'.($key==='url'?2048:500).'" autocomplete="off"></label>';
  $out.='<label id="dataset-metric-filter" hidden>'.$e($t['scalar_filter']).'<input name="filter_metric" type="text" maxlength="2048" autocomplete="off"></label><p>'.$e($t['scalar_mode']).'.</p>';
  return $out.'<button type="submit">'.$e($t['compare']).'</button></form><p id="dataset-comparison-message" role="status" aria-live="polite"></p><div id="dataset-comparison-result" tabindex="-1"></div><nav id="dataset-comparison-pages" aria-label="'.$e($t['title']).'"></nav><a id="dataset-comparison-pdf" hidden>'.$e($t['pdf']).'</a><script type="application/json" id="dataset-comparison-text">'.json_encode($t+['metricServices'=>SavedMetricComparison::SERVICES],JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE).'</script></section>';
 }
}
