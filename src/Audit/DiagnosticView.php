<?php
declare(strict_types=1);
namespace AIVisiory\Audit;
require_once __DIR__.'/../Seo/IssueLinks.php';
require_once __DIR__.'/../NetworkAnalysis/NetworkText.php';require_once __DIR__.'/RuleBook.php';require_once __DIR__.'/SchemaAudit.php';
final class DiagnosticView {
 private static function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
 public static function render(array $r,string $lang='en',int $project=0,int $urlId=0):string {
  $t=RuleBook::text($lang);$labels=RuleBook::labels($lang);$e=static fn(mixed $v):string=>self::e($v);
  $network=in_array($r['source']??null,['NETWORK_HTTP','CONTROLLED_HTTP_TEST'],true);$nt=\AIVisiory\NetworkAnalysis\NetworkText::get($lang);if($network){$t['scope']=$nt['limit'];$t['confidence_note']=$r['source']==='CONTROLLED_HTTP_TEST'?$nt['controlled']:$nt['limit'];}
  $provenance=$network?$r['source']:('USER_SUPPLIED_HTML'.(!empty($r['http_evidence'])?' + USER_SUPPLIED_HTTP_CAPTURE':'').(!empty($r['technical_evidence'])?' + USER_SUPPLIED_CRAWL_CAPTURE':''));
  $states=array_count_values(array_column($r['checks']??[],'status'));
  $out='<section class="diagnostics" data-pass="'.($states['PASS']??0).'" data-issues="'.($states['ISSUE']??0).'"><h3>'.$e($t['heading']).'</h3><p class="notice">'.$e($t['scope']).' '.$e($t['review']).'</p><p>'.$e($t['provenance']).': '.$e($provenance).' · '.$e($r['version']).'</p>';
  if(!empty($r['http_metric_provenance'])){$out.='<details><summary>'.$e($t['provenance']).': HTTP</summary><dl class="metrics">';foreach($r['http_metric_provenance'] as $name=>$metric)$out.='<div><dt>'.$e($name).'</dt><dd>'.$e($metric['value']).' '.$e($metric['unit']).' · '.$e($metric['period']['start']).' · '.$e($metric['source']).'</dd></div>';$out.='</dl></details>';}
  $out.='<details><summary>'.$e($t['dimensions']).'</summary><dl class="metrics">';
  foreach($r['dimensions'] as $dim)$out.='<div><dt>'.$e($labels[$dim['dimension']]??$dim['dimension']).'</dt><dd>'.$e($labels[$dim['status']]??$dim['status']).' · '.(int)$dim['checks'].' / '.(int)$dim['issues'].'</dd></div>';
  $out.='</dl></details><details><summary>'.$e($t['checks']).' ('.count($r['checks']).')</summary>';
  foreach($r['checks'] as $check){$rule=RuleBook::rule($check['code'],$lang);$out.='<details><summary>'.$e($rule['title']).': '.$e($labels[$check['status']]??$check['status']).' <small>'.$e(implode(', ',$check['factors'])).'</small></summary><pre>'.$e(json_encode($check['evidence'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)).'</pre></details>';}
  $out.='</details>';
  foreach($r['recommendations'] as $rec){$rule=RuleBook::rule($rec['evidence']['rule'],$lang);$out.='<details class="recommendation"><summary>'.$e($rec['priority'].' · '.$rule['title']).'</summary><p>'.$e($rule['fix']).'</p><pre>'.$e(json_encode($rec['evidence']['observations'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)).'</pre><h4>'.$e($t['steps']).'</h4><ol>';
   foreach($rule['steps'] as $step)$out.='<li>'.$e($step).'</li>';
   $out.='</ol>'.\AIVisiory\Seo\IssueLinks::html($rec['evidence']['rule'],$project,$urlId,$lang);if($rec['suggested_code_or_content']!==null)$out.='<h4>'.$e($t['draft']).'</h4><pre>'.$e($rec['suggested_code_or_content']).'</pre>';
   $out.='<p>'.$e($t['verification']).': '.$e($rule['verification']).'</p><p>'.$e($t['confidence']).': '.$e($t['confidence_note']).'</p><p>'.$e($t['expected']).': '.$e($t['outcome_note']).'</p></details>';
  }
  $comparison=$r['comparison']??['status'=>'NO_BASELINE'];$out.='<details><summary>'.$e($t['history']).'</summary><p>'.$e($labels[$comparison['status']]??$comparison['status']).'</p>';
  if($comparison['status']==='COMPARABLE')foreach(['new_issues','resolved_issues','persistent_issues','newly_measured','not_measured_now','no_longer_applicable'] as $key){$names=array_map(static fn(string $c):string=>RuleBook::rule($c,$lang)['title'],$comparison[$key]??[]);$out.='<p>'.$e($labels[$key]).': '.count($names).($names?' · '.$e(implode('; ',$names)):'').'</p>';}
  return $out.'</details></section>';
 }
 public static function plan(array $r,string $lang):string {
  $lines=[];foreach($r['recommendations'] as $rec){$rule=RuleBook::rule($rec['evidence']['rule'],$lang);$lines[]=$rec['priority'].' — '.$rule['title']."\n".$rule['fix']."\n".implode("\n",$rule['steps']).($rec['suggested_code_or_content']!==null?"\n".$rec['suggested_code_or_content']:'');}return implode("\n\n",$lines);
 }
}
