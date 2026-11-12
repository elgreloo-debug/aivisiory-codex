<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DatasetComparisonText.php';
final class DatasetComparisonView {
 public static function render(string $lang):string {
  $t=DatasetComparisonText::get($lang);$e=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $out='<section id="dataset-comparison" aria-labelledby="dataset-comparison-title"><h3 id="dataset-comparison-title">'.$e($t['title']).'</h3><p id="dataset-comparison-help">'.$e($t['help']).'</p><form id="dataset-comparison-form" aria-describedby="dataset-comparison-help">';
  foreach(['baseline','current'] as $side)$out.='<label>'.$e($t[$side]).'<input name="compare_'.$side.'" type="number" min="1" step="1" required></label>';
  $out.='<label>'.$e($t['dimensions']).'<select name="group_by"><option value="query">query (GSC)</option><option value="url">url</option><option value="device">device (GSC)</option><option value="country">country (GSC)</option><option value="channel">channel (GA4)</option><option value="query,url,device,country">query + url + device + country (GSC)</option><option value="url,channel">url + channel (GA4)</option><option value="__metrics">'.$e($t['scalar_mode']).'</option></select></label>';
  foreach(['query','url','device','country','channel'] as $key)$out.='<label>'.$e($t['filter'].' · '.$key).'<input name="filter_'.$key.'" type="text" maxlength="'.($key==='url'?2048:500).'" autocomplete="off"></label>';
  $out.='<label id="dataset-metric-filter" hidden>'.$e($t['scalar_filter']).'<input name="filter_metric" type="text" maxlength="2048" autocomplete="off"></label><p>'.$e($t['scalar_mode']).'.</p>';
  return $out.'<button type="submit">'.$e($t['compare']).'</button></form><p id="dataset-comparison-message" role="status" aria-live="polite"></p><div id="dataset-comparison-result" tabindex="-1"></div><nav id="dataset-comparison-pages" aria-label="'.$e($t['title']).'"></nav><a id="dataset-comparison-pdf" hidden>'.$e($t['pdf']).'</a><script type="application/json" id="dataset-comparison-text">'.json_encode($t,JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE).'</script></section>';
 }
}
