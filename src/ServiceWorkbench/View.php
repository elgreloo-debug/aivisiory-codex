<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Seo/IssueLinks.php';
require_once __DIR__.'/GrowthPresentation.php';
require_once __DIR__.'/DeclinePdfSections.php';
require_once __DIR__.'/ComparisonPresentation.php';
require_once __DIR__.'/DeclineContentContext.php';
require_once __DIR__.'/DeclineObservations.php';
require_once __DIR__.'/SupplementalEvidence.php';require_once __DIR__.'/RecommendationValueText.php';
require_once __DIR__.'/../Seo/FactorPresentation.php';require_once __DIR__.'/Text.php';require_once __DIR__.'/MetricText.php';require_once __DIR__.'/ReportComparison.php';require_once __DIR__.'/../LocalAnalysis/WorkspaceView.php';
use AIVisiory\LocalAnalysis\WorkspaceView as V;
require_once __DIR__.'/../Research/Help.php';
use AIVisiory\Research\Help;
require_once __DIR__.'/ServicePageCopy.php';require_once __DIR__.'/ReportLocale.php';
final class View {
 private static function verification(array $r,string $lang):string {
  $summary=VerificationSummary::build($r,$lang);
  if(!$summary)return '';
  $out='<section id="saved-verification"><h4>'.V::e($summary['title']).'</h4>';
  if(isset($summary['baseline'])&&($r['project_id']??0)>0){
   $href=Text::link((int)$r['project_id'],$lang,$summary['baseline']).'#service-content';
   $out.='<a class="verification-source" href="'.V::e($href).'">'.V::e($summary['source']).'</a>';
  }
  if(isset($summary['scope']))$out.='<p class="verification-scope">'.V::e($summary['scope']).'</p>';
  if($summary['notice']!=='')$out.='<p>'.V::e($summary['notice']).'</p>';
  $out.='<div class="verification-groups">';
  foreach($summary['groups'] as $group){
   $count=count($group['items']);
   $out.='<section data-delta="'.V::e($group['key']).'" data-delta-count="'.$count.'"><h5>'.V::e($group['label']).' · '.$count.'</h5>';
   if($group['hint']!=='')$out.='<small>'.V::e($group['hint']).'</small>';
   if($count){
    $out.='<ul>';
    foreach($group['items'] as $item){
     $name=V::e($item['name']);
     $out.='<li>'.($item['target']===null?$name:'<a href="#verification-task-'.$item['target'].'">'.$name.'</a>').'</li>';
    }
    $out.='</ul>';
   }
   $out.='</section>';
  }
  return $out.'</div></section>';
 }
 private static function rawDetail(array $r,int $project,int $id,string $lang,bool $grid,bool $trimmed=false):string {
  $detail=$r['detail']??[];
  $link='';
  if($grid && $project>0 && $id>0){
   require_once __DIR__.'/ReportDetailGrid.php';
   $key=ReportDetailGrid::rowKey($r['service']);
   if($key!==null && ($trimmed || (is_array($detail[$key]??null) && count($detail[$key])>20))){
    unset($detail[$key]);
    $text=match($lang){
      'ru'=>'Скачать полный отчёт (JSON)','uk','ua'=>'Завантажити повний звіт (JSON)',default=>'Download full report (JSON)'
    };
    $href='/aivisiory/api/local-reports?'.http_build_query(['project_id'=>$project,'report_kind'=>'service','report_id'=>$id,'lang'=>$lang]);
    $link='<p><a data-full-report download="AIVisiory-report-'.$id.'.json" href="'.V::e($href).'">'.V::e($text).'</a></p>';
   }
  }
  return $link.'<pre>'.V::e(json_encode($detail,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
 }
 public static function recommendationBody(array $rec,string $lang,bool $inGrid=false):string {
  $note='<p>'.V::e((string)($rec['recommended_fix']??'')).'</p>';
  $evidence=self::recommendationContract($rec,$lang).'<pre>'.V::e(json_encode($rec['evidence']??[],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
  $steps='<ol>';
  foreach(($rec['implementation_steps']??[]) as $step)$steps.='<li>'.V::e((string)$step).'</li>';
  $steps.='</ol>';
  if(($rec['suggested_code_or_content']??null)!==null)$steps.='<pre>'.V::e((string)$rec['suggested_code_or_content']).'</pre>';
  if(!$inGrid)return $note.$evidence.$steps;
  $label=match($lang){'ru'=>'Расчёт и источник','uk','ua'=>'Розрахунок і джерело',default=>'Calculation and source'};
  if(in_array($rec['recommended_fix']??null,$rec['implementation_steps']??[],true))$note='';
  return $note.$steps.'<details class="advice-source"><summary>'.$label.'</summary>'.$evidence.'</details>';
 }
 public static function render(?array $saved,string $lang,?string $detailGrid=null):string {$t=Text::get($lang);$mt=MetricText::labels($lang);if(!$saved)return '<p>'.V::e($t['empty']).'</p>';
  $group=$detailGrid!==null?($saved['detail_grid']??null):null;
  if($detailGrid!==null&&in_array($saved['result']['service']??'', ['keyword_research','keyword_recommendations','backlinks','content_gaps','competitor_analysis','cannibalization','broken_links','action_plan','technical_seo'],true)){
   require_once __DIR__.'/CompactServiceResponse.php';
   // The inline SQL table is already rendered, including for a single page of results.
   if(trim($detailGrid)!==''&&($saved['id']??0)>0&&($saved['result']['project_id']??0)>0){
    $saved=CompactServiceResponse::prepare($saved,'compact',inlineGrid:true);
    $group=$saved['detail_grid']??null;
   }
   if(!$group)$detailGrid=null;
  }
  if($detailGrid!==null&&(isset($saved['result']['detail']['ga_table'])||isset($saved['result']['detail']['gsc_table']))){
   require_once __DIR__.'/CompactServiceResponse.php';
   $saved=CompactServiceResponse::prepare($saved,'compact');
   $group=$saved['detail_grid']??null;
  }
  if($detailGrid!==null&&($saved['service_id']??null)==='decline_detection'
     &&str_contains($detailGrid,'data-decline-advice="1"')){
   require_once __DIR__.'/CompactServiceResponse.php';
   $saved=CompactServiceResponse::prepare($saved,'compact');
   $group=$saved['detail_grid']??null;
  }
  if($detailGrid!==null&&($saved['service_id']??null)==='ai_mentions'){
   // The grid replaces the five-observation preview. The original JSON remains available.
   unset($saved['result']['detail']['observations']);
   $group=['key'=>'observations'];
  }
  if(($detailGrid!==null||!empty($saved['result']['detail']['data_quality']['recommendations_suppressed']))&&in_array($saved['service_id']??'', ['ctr_opportunities','ranking_opportunities'],true)){
   require_once __DIR__.'/CompactServiceResponse.php';
   $saved=CompactServiceResponse::prepare($saved,'compact');
   $group=$saved['detail_grid']??null;
  }
  $total=$group['recommendations_count']??null;
  $overlapGrid=($group['key']??null)==='query_page_summaries';
  if($overlapGrid&&(!$total||!$group['overlap_count']))$total=null;
  $r=GroqExecutionPresentation::limits(ReportLocale::result($saved['result'],$lang),$lang);$pageLabels=ServicePageCopy::labels($lang);$r=DeclinePdfSections::localized($r,$lang);$r=GrowthPresentation::localize($r,$lang);$out='<h3>'.V::e($t['report']).' #'.(int)$saved['id'].' · '.V::e(Catalog::title($r['service'],$lang)).'</h3><p>'.V::e(Text::state($r['status'],$t)).'</p><p>'.V::e($t['source'].': '.Text::source($r['source'],$lang).' · '.($r['observed_at']??'—')).'</p>';$out.=self::verification($r,$lang);if(isset($r['detail']['pagespeed_lab']['summary']))$out.='<p>'.V::e($r['detail']['pagespeed_lab']['summary']).'</p>';if(($r['service']??null)==='decline_detection'&&isset($r['detail']['content_context'])){foreach(DeclineContentContext::lines($r['detail']['content_context'],$lang) as $line)$out.='<p>'.V::e($line).'</p>';}[$about,$fix]=Help::labels($lang);$out.='<details class="service-about"><summary>'.V::e($about).'</summary><p>'.V::e(Help::about($lang,$r['service'])).'</p></details>';$billing=$r['billing']??null;if(is_array($billing)&&!GroqExecutionPresentation::has($r)){$label=match($lang){'ru'=>'Оплата: ','uk','ua'=>'Оплата: ',default=>'Billing: '};$billingLang=$lang==='ua'?'uk':$lang;$reason=match([$billingLang,$billing['state']??'']){['ru','QUOTE_REQUIRED']=>'Есть подтверждённая фиксированная цена, но этот локальный отчёт не является заданием: нужна отдельная котировка и подтверждение перед резервированием.',['uk','QUOTE_REQUIRED']=>'Є підтверджена фіксована ціна, але цей локальний звіт не є завданням: потрібні окрема пропозиція та підтвердження перед резервуванням.',['ru','DISABLED_UNPRICED']=>'Для сервиса нет подтверждённой цены. Платный запуск закрыт; локальный отчёт не создаёт списание.',['uk','DISABLED_UNPRICED']=>'Для сервісу немає підтвердженої ціни. Платний запуск закрито; локальний звіт не створює списання.',default=>($billing['state']??'')==='QUOTE_REQUIRED'?'A verified fixed price exists, but this local report is not a job. A separate quote and confirmation are required before reservation.':match($billingLang){'ru'=>'Платный запуск отключён, пока цена и настройки оплаты не проверены. Этот локальный отчёт не списывает средства.','uk'=>'Платний запуск вимкнено, доки ціну й налаштування оплати не перевірено. Цей локальний звіт не списує кошти.',default=>'Paid dispatch is disabled until price and billing configuration are verified. This local report does not charge funds.'}};$out.='<p class="billing-state" role="status"><strong>'.V::e($label).'</strong> '.V::e($reason).'</p>';}$out.='<p class="muted report-original">'.V::e($pageLabels['original']).'</p><h4>'.V::e($pageLabels['results']).'</h4><h5>'.V::e($t['metrics']).'</h5>';if(empty($r['metric_provenance']))$out.='<p>'.V::e($pageLabels['no_metrics']).'</p>';$summaryValues=MetricText::googleSummary($r,$lang);$out.='<dl class="metrics"'.($summaryValues?' data-google-metrics':'').'>';foreach(($r['metric_provenance']??[]) as $name=>$m)$out.='<div><dt>'.V::e(MetricText::name($name,$mt)).'</dt><dd>'.V::e($summaryValues[$name]??MetricText::value($m,$mt)).'<small>'.V::e($r['service']==='broken_links'?MetricText::linkPeriod($m,$mt):MetricText::period($m,$mt)).' · '.V::e(Text::source((string)($m['source']??$r['source']),$lang)).' · '.V::e(MetricText::reliability((string)($m['reliability']??''),$mt,$lang)).'</small></dd></div>';$out.='</dl>'.(in_array($r['service']??null,['gsc','gsc_queries','ga4','ctr_opportunities','ranking_opportunities','ai_mentions','keyword_research','keyword_recommendations','backlinks','content_gaps','competitor_analysis','cannibalization','broken_links','action_plan','technical_seo'],true)?($detailGrid??''):'').(($r['service']??null)==='decline_detection'?($detailGrid??DeclineObservations::render($r,$lang)):'').self::queryEvidence($r['detail']['query_alignment']??null,$t).(($r['service']??null)==='rank_tracking'?($detailGrid??self::rankEvidence($r['detail']??[],$lang)):'').(in_array($group['key']??null,['source_inventory','ga_table','gsc_table'],true)?'':self::supplementalEvidence($r,$lang)).(($r['service']??null)==='revenue_attribution'?($detailGrid??self::allocationEvidence($r['detail']??[],$lang)):'').self::comparison($r['detail']['metric_comparison']??null,$lang).self::evidence($r,$t,$lang,(int)($saved['url_id']??0),$group['checks_count']??null);$out.=ServicePageCopy::conclusion($r,$lang,$total);$project=(int)($r['project_id']??0);if($project>0)$out.='<p><a class="button secondary" href="'.V::e(Text::link($project,$lang,(int)$saved['id']).'#service-workbench').'">'.V::e($t['recheck']).'</a> <small>'.V::e($t['recheck_scope']).'</small></p>';
  if($r['service']==='ga4'&&($r['detail']['method']??null)==='PROJECT_TITLE_TOTALS'&&!isset($r['detail']['ga_table'])&&!$group){
   $out.='<p class="av-help-note"><a href="#ga4-table">'.match($lang){
    'ru'=>'В этой сводке нет названий. Для поиска по заголовкам загрузите CSV как таблицу GA4.',
    'uk','ua'=>'У підсумках немає назв. Для пошуку за заголовками завантажте CSV як таблицю GA4.',
    default=>'Titles were not saved. To search them, upload the CSV as a GA4 table.'
   }.'</a></p>';
  }
  if($r['service']==='backlinks'&&($r['detail']['method']??null)==='GSC_LINKING_PAGES'
     &&!isset($r['detail']['source_inventory'])&&!$group){
   $out.='<p class="av-help-note">'.match($lang){
    'ru'=>'В этой сводке адреса страниц не сохранялись. Для поиска по URL повторите импорт и выберите «Сохранить все URL и открыть отчёт».',
    'uk','ua'=>'У цих підсумках адреси сторінок не зберігалися. Для пошуку за URL повторіть імпорт і виберіть «Зберегти всі URL і відкрити звіт».',
    default=>'Page URLs were not saved in this summary. To search them, import the files again and choose “Save all URLs and open report”.'
   }.'</p>';
  }
  $inventory=$r['detail']['inventory']??null;
  if($r['service']==='technical_seo'&&is_array($inventory)&&!isset($r['detail']['duplicate_addresses'])&&!$group
     &&(!empty($inventory['examples_truncated'])||array_filter($inventory['examples']??[],static fn($item)=>!empty($item['record_numbers_truncated'])))){
   $out.='<p class="av-help-note">'.match($lang){
    'ru'=>'В этом отчёте сохранены только примеры. Для поиска по всем повторам загрузите исходный список и повторите анализ.',
    'uk','ua'=>'У цьому звіті збережено лише приклади. Щоб шукати серед усіх повторів, завантажте початковий список і повторіть аналіз.',
    default=>'This report contains examples only. Upload the original list and rerun the analysis to search all repeated addresses.'
   }.'</p>';
  }
  if($total!==null){
   $anchor=$overlapGrid?'#overlap_rows':'#detail_rows';
   $out.='<h4><a class="service-opportunity-link" href="'.$anchor.'">'.V::e($t['recommendations']).' · '.$total.' →</a></h4>';
  }else{
   $out.='<h4>'.V::e($t['recommendations'].' · '.$pageLabels['recommendations']).'</h4>';
  }
  if($total===null&&empty($r['recommendations']))$out.='<p>'.V::e($pageLabels['no_recs']).'</p>';foreach(($r['recommendations']??[]) as $i=>$rec){$anchor=$r['service']==='fix_verification'?' id="verification-task-'.(int)$i.'"':'';$out.='<details class="recommendation"'.$anchor.'><summary>'.V::e(($rec['priority']??'').' · '.($rec['problem']??'')).'</summary>'.self::recommendationBody($rec,$lang);if($project>0)$out.='<p><a class="button secondary" href="'.V::e(Text::link($project,$lang,(int)$saved['id']).'#service-workbench').'">'.V::e($pageLabels['recheck']).'</a></p>';$out.='</details>';}$out.='<details><summary>'.V::e($t['input']).'</summary>'.self::rawDetail($r,$project,(int)$saved['id'],$lang,$detailGrid!==null||isset($saved['suppressed_count']),$group!==null||isset($saved['suppressed_count'])).'</details>';foreach(($r['limits']??[]) as $limit)$out.='<p class="muted">'.V::e((string)$limit).'</p>';if(!empty($saved['journey']))$out.=ServicePageCopy::journey($saved['journey'],$project,$lang,(int)$saved['id']);elseif($project>0&&($total||!empty($r['recommendations'])))$out.='<p><a class="button" href="'.V::e(ServicePageCopy::planUrl($project,$lang,(int)$saved['id'])).'">'.V::e($pageLabels['plan']).'</a></p>';$out.=ServicePageCopy::related($r['service'],$project,$lang,(int)($saved['url_id']??0),!empty($saved['journey']));return $out;}
 private static function rankEvidence(array $detail,string $lang):string {if(!isset($detail['observations'])||!is_array($detail['observations']))return '';[$title,$source,$position,$snippet,$features,$unverified,$methodFallback]=match($lang){'ru'=>['Снимок SERP из импорта','Подпись источника','Позиция','Фрагмент','Особенности результата','Импортировано пользователем; не проверено','Импортировано пользователем; независимая проверка не проводилась'],'uk','ua'=>['Імпортований знімок SERP','Мітка джерела','Позиція','Фрагмент','Особливості результату','Імпортовано користувачем; не перевірено','Імпортовано користувачем; незалежна перевірка не проводилася'],default=>['Imported SERP snapshot','Source label','Position','Snippet','Result features','USER_IMPORTED; unverified','USER_IMPORTED; not independently verified']};$out='<section class="service-evidence"><h4>'.V::e($title).'</h4><p>'.V::e($source.': '.(($detail['source_label']??'')!==''?$detail['source_label']:$unverified)).'</p><ol>';foreach($detail['observations'] as $row){if(!is_array($row))continue;$out.='<li><strong>'.V::e((string)($row['position']??'—')).'.</strong> <a rel="nofollow" href="'.V::e((string)($row['url']??'' )).'">'.V::e((string)($row['title']??$row['url']??'—')).'</a>';if(!empty($row['snippet']))$out.='<p>'.V::e($snippet.': '.$row['snippet']).'</p>';if(!empty($row['features'])&&is_array($row['features']))$out.='<small>'.V::e($features.': '.implode(', ',$row['features'])).'</small>';$out.='</li>';}$out.='</ol><small class="muted">'.V::e((string)($detail['method']??$methodFallback)).'</small></section>';return $out; }
 private static function comparison(mixed $comparison,string $lang):string {if(!is_array($comparison))return '';[$title,$status,$change,$missing]=match($lang){'ru'=>['Сравнение с базовым отчётом','Статус','Изменение','Не измерено'],'uk','ua'=>['Порівняння з базовим звітом','Стан','Зміна','Не виміряно'],default=>['Baseline comparison','Status','Change','Not measured']};$out='<section class="service-evidence"><h4>'.V::e($title).'</h4><p>'.V::e($status).': '.V::e(ComparisonPresentation::state((string)($comparison['status']??'INCOMPARABLE'),$lang)).'</p>';if(is_string($comparison['reason']??null)&&$comparison['reason']!=='')$out.='<p class="comparison-reason">'.V::e(ReportComparison::reasonText($comparison['reason'],$lang)).'</p>';foreach(($comparison['changes']??[]) as $row){if(!is_array($row))continue;$out.='<p>'.V::e($change.': '.ComparisonPresentation::measurement($row,$lang)).'</p>';}$reasons=[];foreach(($comparison['not_measured']??[]) as $row)if(is_array($row)){$reasons[]=ComparisonPresentation::missing($row,$lang);}if($reasons)$out.='<p>'.V::e($missing.': '.implode('; ',$reasons)).'</p>';if(!empty($comparison['limitations']))$out.='<small class="muted">'.V::e(implode(' ',array_map(static fn($limit)=>ComparisonPresentation::limitation((string)$limit,$lang),$comparison['limitations']))).'</small>';return $out.'</section>';}
 private static function recommendationContract(array $rec,string $lang):string {$labels=Text::recommendationLabels($lang);$rows=['impact'=>$rec['business_impact']??$rec['expected_outcome']??null,'effort'=>$rec['estimated_effort']??null,'confidence'=>$rec['confidence']??null,'dependencies'=>$rec['priority_inputs']['dependencies']??null,'cost'=>$rec['priority_inputs']['estimated_cost']??$rec['cost_basis']??null,'verification'=>$rec['verification_method']??null,'status'=>$rec['current_status']??null,'created'=>$rec['created_at']??null,'updated'=>$rec['updated_at']??null,'version'=>$rec['analysis_version']??null,'source'=>$rec['data_source']??null];$out='<dl class="recommendation-contract">';foreach($rows as $key=>$value)if($value!==null)$out.='<div><dt>'.V::e($labels[$key]).'</dt><dd>'.V::e(RecommendationValueText::value($rec,$key,$value,$lang)).'</dd></div>';$out.='</dl>';return $out;}
 private static function evidence(array $r,array $t,string $lang,int $urlId,?int $count=null):string {$checks=$r['checks']??[];if(!is_array($checks))$checks=[];$out='<section class="service-evidence"><h4>'.V::e($t['evidence']).($count===null?'':' · '.$count).'</h4>';if(!$checks&&$count===null)$out.='<p class="muted">'.V::e($t['no_findings']).'</p>';$flagged=static fn($item)=>in_array($item['status']??null,['ISSUE','NEEDS_REVIEW'],true);
 usort($checks,static fn($a,$b)=>$flagged($b)<=>$flagged($a));
 foreach($checks as $c){if(!is_array($c))continue;$c=\AIVisiory\Seo\FactorPresentation::check($c,$lang);$out.='<article class="evidence-item"><h5>'.V::e((string)($c['code']??$c['id']??$t['finding'])).(isset($c['evidence']['capture_sha256'])?' · '.V::e(\AIVisiory\Seo\PageElements::texts($lang)['name_'.$c['code']]):'').'</h5><p><strong>'.V::e($t['status_label']).':</strong> '.V::e((string)($c['display_status']??ServicePageCopy::code((string)($c['status']??'NOT_MEASURED'),$lang))).' · <strong>'.V::e($t['severity']).':</strong> '.V::e(ServicePageCopy::code((string)($c['severity']??'—'),$lang)).'</p>';if(isset($c['source'])||isset($c['observed_at']))$out.='<p class="muted">'.V::e($t['source']).': '.V::e(Text::source((string)($c['source']??$r['source']??'—'),$lang)).' · '.V::e((string)($c['observed_at']??$r['observed_at']??'—')).'</p>';
  if($flagged($c))$out.=\AIVisiory\Seo\IssueLinks::html((string)($c['code']??''),(int)($r['project_id']??0),$urlId,$lang,(string)($r['service']??''));
 if(($c['evidence']['measurement_version']??null)===\AIVisiory\Seo\PageElements::VERSION){
   $summary=[];
   foreach(\AIVisiory\Seo\PageElements::labels($lang) as $key=>$label)
    if(isset($c['evidence'][$key]))$summary[]=$label.': '.$c['evidence'][$key];
   $out.='<p class="element-counts">'.V::e(implode(' · ',$summary)).'</p>';
  }
  if(($r['service']??'')==='backlinks'&&in_array($c['code']??'',['F03','F04','F06','F07','F08','F09','F10','F11','F12','F13','F14','F15'],true)){
   $labels=MetricText::labels($lang);
   foreach(['topic_matches','topic_differences','topic_unknown','review_pairs','same_host_links','blank_anchor','missing_anchor','missing_relation','lost_links','added_links','previous_added','added_delta','interval_seconds','eligible_pairs','eligible_hosts','within_host_pairs','cross_host_pairs','publication_pages','brand_pages','linked_mentions','unknown_mentions','classified_mentions','editorial_mentions','competitor_checked','competitor_links','checked_mentions','unlinked_mentions','attributed_pages','attributed_hosts'] as $key){
    if(is_int($c['evidence'][$key]??null))$out.='<p>'.V::e($labels[$key]).': '.$c['evidence'][$key].'</p>';
   }
  }
  if(isset($c['evidence']))$out.='<details><summary>'.V::e($t['finding']).'</summary><pre>'.V::e(json_encode($c['evidence'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></details>';if(isset($c['recommended_fix'])||isset($c['recommendation']))$out.='<p><strong>'.V::e($t['recommendation_label']).':</strong> '.V::e((string)($c['recommended_fix']??$c['recommendation'])).'</p>';if(is_string($c['limitation']??null)&&$c['limitation']!=='')$out.='<p class="factor-limitation"><strong>'.V::e($t['limitation']).':</strong> '.V::e($c['limitation']).'</p>';$out.='</article>';}$out.='</section>';return $out;}
 private static function queryEvidence(mixed $alignment,array $t):string {if(!is_array($alignment)||!is_array($alignment['fields']??null))return '';$out='<section class="query-evidence"><h4>'.V::e($t['query_evidence']).'</h4><p><strong>'.V::e($t['query_terms_label']).':</strong> '.V::e(implode(', ',array_filter($alignment['terms']??[],'is_string'))).'</p><p class="muted">'.V::e($t['exact_token_limit']).'</p><dl class="metrics">';$labels=['title'=>'title_field','description'=>'description_field','h1'=>'h1_field','body'=>'body_field'];foreach($labels as $field=>$label){$row=$alignment['fields'][$field]??null;if(!is_array($row))continue;$percent=is_numeric($row['coverage_percent']??null)?max(0,min(100,(int)$row['coverage_percent'])):null;$matched=implode(', ',array_filter($row['matched_terms']??[],'is_string'));$missing=implode(', ',array_filter($row['missing_terms']??[],'is_string'));$out.='<div><dt>'.V::e($t[$label]).'</dt><dd>'.V::e($t['coverage']).': '.($percent===null?'—':$percent.'%').'<small>'.V::e($t['matched_terms']).': '.V::e($matched!==''?$matched:'—').'<br>'.V::e($t['missing_terms']).': '.V::e($missing!==''?$missing:'—').'</small></dd></div>';}$out.='</dl></section>';return $out;}
 public static function rows(array $items,int $project,string $lang):string {$t=Text::get($lang);if(!$items)return '<li class="empty">'.V::e($t['empty']).'</li>';$out='';$catalog=Catalog::all();foreach($items as $r)$out.='<li data-row="'.(int)$r['id'].'" data-service="'.V::e($r['service_id']).'"><strong>'.V::e(Catalog::title($r['service_id'],$lang,$catalog)).' #'.(int)$r['id'].'</strong><small>'.V::e($r['created_at'].' · '.Text::state($r['state'],$t) .' · '.$t['recommendations'].' '.(int)($r['issues']??0)).'</small><a href="'.V::e(Text::link($project,$lang,(int)$r['id'])).'">'.V::e($t['open']).'</a></li>';return $out;}
 private static function allocationEvidence(array $detail,string $lang):string {
  if(empty($detail['allocations'])||!is_array($detail['allocations']))return '';
  $t=MetricText::labels($lang);$model=$detail['model']??'';
  $out='<section class="allocation-evidence"><h4>'.V::e($t['allocation_breakdown']).'</h4><div class="table-responsive"><table><caption>'.V::e($t['attribution_model'].': '.($t[$model]??$model)).'</caption><thead><tr>';
  foreach(['url','channel','attributed_revenue'] as $key)$out.='<th scope="col">'.V::e($t[$key]).'</th>';
  $out.='</tr></thead><tbody>';
  foreach($detail['allocations'] as $row)$out.='<tr><td>'.V::e((string)$row['url']).'</td><td>'.V::e((string)$row['channel']).'</td><td>'.V::e((string)$row['revenue_cents'].' '.$t['minor_currency_units'].' '.($detail['currency']??'')).'</td></tr>';
  return $out.'</tbody></table></div></section>';
 }

 private static function supplementalEvidence(array $result,string $lang):string {
  $out='';foreach(SupplementalEvidence::sections($result['service']??'',$result['detail']??[],$lang) as $section){$out.='<section class="supplemental-evidence"><h4>'.V::e($section['title']).'</h4>';foreach($section['lines'] as $line)$out.='<p>'.V::e($line).'</p>';$out.='</section>';}return $out;
 }

}
