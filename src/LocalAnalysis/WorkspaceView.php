<?php
declare(strict_types=1);
namespace AIVisiory\LocalAnalysis;
require_once __DIR__.'/WorkspaceText.php';
require_once __DIR__.'/../Audit/DiagnosticView.php';
final class WorkspaceView {
 public static function e(mixed $v):string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
 public static function link(int $project,string $lang,int $report=0):string {return '/aivisiory/analysis-workspace?'.http_build_query(['project_id'=>$project,'lang'=>$lang]+($report>0?['report_id'=>$report]:[]));}
 public static function rows(array $items,string $kind,array $t,int $project,string $lang):string {
  if(!$items)return '<li class="empty">'.self::e($t['empty']).'</li>';
  $out='';foreach($items as $row){$id=(int)$row['id'];$out.='<li data-row="'.$id.'"><strong>'.self::e($row['url']).'</strong>';
   if($kind==='urls'&&isset($row['has_check'])&&!$row['has_check'])$out.='<small class="av-pending">'.match($lang){'ru'=>'Ожидает анализа сайта','uk','ua'=>'Очікує аналізу сайту',default=>'Awaiting site analysis'}.'</small>';
   if($kind==='urls')$out.='<button type="button" class="secondary select-url" data-url-id="'.$id.'" data-url="'.self::e($row['url']).'">'.self::e($t['select']).'</button>';
   else $out.='<small>'.self::e($t['date']).': '.self::e($row['created_at']).' · '.self::e($t['issues']).': '.(int)$row['issues'].'</small><a href="'.self::e(self::link($project,$lang,$id)).'">'.self::e($t['open']).'</a>';
   $out.='</li>';
  }return $out;
 }
 public static function pagination(array $page,string $kind,array $t):string {
  $current=(int)$page['page'];$last=(int)$page['pages'];$out='<span>'.self::e($t['total']).': '.(int)$page['total'].'</span>';
  $numbers=array_unique(array_filter([1,$current-1,$current,$current+1,$last],static fn(int $p):bool=>$p>0&&$p<=$last));sort($numbers);
  foreach($numbers as $p)$out.='<button type="button" class="secondary" data-list="'.$kind.'" data-page="'.$p.'"'.($p===$current?' aria-current="page"':'').'>'.$p.'</button>';
  if($current<$last)$out.='<button type="button" class="secondary" data-list="'.$kind.'" data-page="'.($current+1).'" data-append="1">'.self::e($t['more']).'</button>';
  return $out;
 }
 /** Read-only priority overview on the SAME page as evidence and metrics. */
 public static function actionOverview(array $result,array $t,array $actions,string $lang='en'):string {
  $locale=in_array($lang,['en','ru','uk'],true)?$lang:'en';
  $labels=[
   'en'=>['heading'=>'Recommended next steps','total'=>'Findings','next'=>'Next action','priority'=>'Priority','note'=>'Based on this saved analysis. Fix status and SEO impact have not been independently verified.','none'=>'No recommendations in this report.'],
   'ru'=>['heading'=>'Рекомендуемые следующие действия','total'=>'Проблем','next'=>'Следующее действие','priority'=>'Приоритет','note'=>'На основе сохранённого анализа. Исправления и влияние на SEO не подтверждены независимой проверкой.','none'=>'В отчёте нет рекомендаций.'],
   'uk'=>['heading'=>'Рекомендовані наступні дії','total'=>'Проблем','next'=>'Наступна дія','priority'=>'Пріоритет','note'=>'На основі збереженого аналізу. Виправлення та вплив на SEO не підтверджено незалежною перевіркою.','none'=>'У звіті немає рекомендацій.'],
  ][$locale];
  $recs=$result['recommendations']??[];
  if(!is_array($recs))return '';
  $rank=['P0'=>0,'CRITICAL'=>0,'HIGH'=>1,'P1'=>1,'MEDIUM'=>2,'P2'=>2,'LOW'=>3,'P3'=>3];
  $items=[];
  foreach($recs as $rec){
   if(!is_array($rec))continue;
   $priority=strtoupper((string)($rec['priority']??$rec['severity']??'P2'));
   $code=$rec['action_code']??$rec['title']??$rec['problem']??null;
   $rule=$rec['evidence']['rule']??null;
   if(is_string($rule)&&in_array($rule,\AIVisiory\Audit\RuleBook::codes(),true)){
    $code=\AIVisiory\Audit\RuleBook::rule($rule,$locale)['title'];
   }
   if(!is_string($code)||$code==='')continue;
   $label=$actions[$code]??$code;
   if(!is_string($label))continue;
   $items[]=['priority'=>$priority,'rank'=>$rank[$priority]??2,'label'=>$label];
  }
  usort($items,static fn(array $a,array $b):int=>$a['rank']<=>$b['rank']);
  $out='<section class="panel" aria-label="'.self::e($labels['heading']).'"><h3>'.self::e($labels['heading']).'</h3>';
  $out.='<p>'.self::e($labels['total']).': '.count($items).'</p>';
  if($items){
   $first=$items[0];
   $out.='<p><strong>'.self::e($labels['next']).':</strong> '.self::e($first['label']).' ('.self::e($first['priority']).')</p>';
   $out.='<ol class="recommendation-overview">';
   foreach($items as $item)$out.='<li><strong>'.self::e($item['priority']).'</strong> — '.self::e($item['label']).'</li>';
   $out.='</ol>';
  }else $out.='<p>'.self::e($labels['none']).'</p>';
  return $out.'<p class="muted">'.self::e($labels['note']).'</p></section>';
 }
 public static function report(?array $saved,array $t,array $actions,array $metrics,string $lang='en',int $project=0):string {
  if(!$saved)return '<p>'.self::e($t['empty']).'</p>';
  if(!empty($saved['incomplete_capture'])){
   $notice=match(WorkspaceText::locale($lang)){
    'ru'=>'В сохранённом отчёте не хватает данных для показа результатов. Запустите проверку страницы ещё раз.',
    'uk'=>'У збереженому звіті бракує даних для показу результатів. Запустіть перевірку сторінки ще раз.',
    default=>'This saved report is incomplete. Run the page check again to see the results.',
   };
   return '<h2>'.self::e($t['report_prefix']).' #'.(int)$saved['id'].'</h2><p>'.self::e($saved['url']).'</p><p role="status" class="notice">'.self::e($notice).'</p>';
  }
  $r=$saved['result']??[];if(!is_array($r))$r=[];if(in_array($r['source']??null,['NETWORK_HTTP','CONTROLLED_HTTP_TEST'],true)){$nt=\AIVisiory\NetworkAnalysis\NetworkText::get($lang);$t=array_replace($t,$nt);if($r['source']==='CONTROLLED_HTTP_TEST')$t['limit']=$nt['controlled'].' '.$nt['limit'];}$out='<h2>'.self::e($t['report_prefix']).' #'.(int)$saved['id'].'</h2><p>'.self::e($saved['url']).'</p><p class="muted">'.self::e($t['date']).': '.self::e($saved['created_at']).' · '.self::e($t['version']).': '.self::e($saved['analyzer_version']).'</p><p class="notice">'.self::e($t['limit']).'</p><h3>'.self::e($t['summary']).'</h3><div class="counts">';
  if(isset($r['capture_summary'])){$out.='<p class="notice">HTTP: '.self::e($r['capture_summary']['html_state']).' · '.self::e($r['capture_summary']['page_state']).'</p><p>'.self::e($r['url']).'</p><pre>'.self::e(json_encode(['errors'=>$r['capture_summary']['errors'],'notes'=>$r['capture_summary']['notes']],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)).'</pre>';}
  foreach((is_array($r['summary']??null)?$r['summary']:[]) as $key=>$value)$out.='<span>'.self::e($key==='findings'?$t['issues']:strtoupper($key)).': '.(int)$value.'</span>';
  $out.='</div>';
  // Single-page action overview based exclusively on persisted report findings.
  // Do not infer completion state, business impact or fresh verification from old reports.
  $out.=self::actionOverview($r,$t,$actions,$lang);
  $out.='<h3>'.self::e($t['actions']).'</h3>';
  if(empty($r['recommendations'])||!is_array($r['recommendations']))$out.='<p>'.self::e($t['clear']).'</p>';
  foreach((isset($r['diagnostics'])?[]:(is_array($r['recommendations']??null)?$r['recommendations']:[])) as $rec){if(!is_array($rec))continue;$evidence=[];foreach((is_array($rec['evidence']??null)?$rec['evidence']:[]) as $key=>$v)$evidence[]=($metrics[$key]??$key).': '.(is_bool($v)?($v?$t['yes']:$t['no']):$v);$out.='<article class="recommendation"><strong>'.self::e($t['priority']).': '.self::e($rec['priority']).'</strong><h4>'.self::e($actions[$rec['action_code']]??$rec['action_code']).'</h4><pre>'.self::e($t['evidence']).': '.self::e(implode('; ',$evidence)).'</pre></article>';}
  $out.='<h3>'.self::e($t['metrics']).'</h3><dl class="metrics">';
  foreach((is_array($r['metrics']??null)?$r['metrics']:[]) as $key=>$v)$out.='<div><dt>'.self::e($metrics[$key]??$key).'</dt><dd>'.self::e(is_bool($v)?($v?$t['yes']:$t['no']):($v===''?'—':$v)).'</dd></div>';
  return $out.'</dl>'.(is_array($r['diagnostics']??null)?\AIVisiory\Audit\DiagnosticView::render($r['diagnostics']+['recommendations'=>(is_array($r['recommendations']??null)?$r['recommendations']:[])],$lang,$project,(int)($saved['url_id']??0)):'');
 }
}
