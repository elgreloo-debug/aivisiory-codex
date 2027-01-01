<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** Keep imported severity and factor-specific semantics through the shared report factory. */
final class RecommendationPolicy {
 private const SERVICES=[
  'cannibalization'=>['B26','E12','P07'],'content_gaps'=>['B27','J07'],'competitor_analysis'=>['J08'],
  'pagespeed'=>['C01','C02','C03'],'mobile'=>['I01','I16'],'broken_links'=>['A21'],
  'action_plan'=>['P11'],'decline_detection'=>['P05'],'ctr_opportunities'=>['P01'],
  'ranking_opportunities'=>['P02'],'conversion_opportunities'=>['P03'],'monitoring'=>['O15'],
  'ai_page_analysis'=>['B23'],'search_intent'=>['B07'],'growth_opportunities'=>['P20']
 ];
 private const CODES=['NOINDEX_META'=>['A03'],'ROBOTS_ACCESS'=>['A05'],'HTTP_ROBOTS'=>['A04'],'CANONICAL_CONFLICT'=>['A07'],'MISSING_TITLE'=>['B01'],'MISSING_DESCRIPTION'=>['B02'],'H1_COUNT'=>['B03']];
 // Imported findings reference rules, but do not measure these factors again.
 // tests/action_plan_rules.php compares this projection with the actual HTML pipeline.
 private const PAGE_CODES=[
  'CANONICAL_CONFLICT'=>['A07','A31'],'CANONICAL_TARGET'=>['A07','A31'],'ROBOTS_CONFLICT'=>['A03','A35'],
  'DUPLICATE_TITLE'=>['B01'],'DUPLICATE_DESCRIPTION'=>['B02'],'HEADING_STRUCTURE'=>['B04','B18'],
  'HTML_LANGUAGE'=>['N11'],'MIXED_CONTENT'=>['A11'],'MISSING_ALT_ATTRIBUTE'=>['B14'],
  'IMAGE_DIMENSIONS'=>['C03'],'IMAGE_FORMAT'=>['C11'],'FORM_LABELS'=>['H05','H16','I05','I06'],
  'FORM_SECURITY'=>['A29','H05'],'INTERACTIVE_NAMES'=>['H16','I05'],'LINK_TARGET_REL'=>['A29'],
  'EMPTY_ANCHORS'=>['E08'],'HREFLANG_SYNTAX'=>['A22','N10'],'VIEWPORT_ZOOM'=>['I05','I16'],
  'DUPLICATE_IDS'=>['I05'],'MISSING_VIEWPORT'=>['I01']
 ];
 public static function planLabels(string $lang):array {
  require_once __DIR__.'/../Audit/RuleBook.php';
  $labels=[];
  foreach(self::PAGE_CODES+self::CODES as $code=>$factors)$labels[$code]=\AIVisiory\Audit\RuleBook::rule($code,$lang)['title'];
  return $labels;
 }
 public static function signal(string $service,string $code,array $evidence,string $source,string $at,bool $pageRules=false):array {
  $original=$evidence['finding_code']??$evidence['code']??null;$severity=$evidence['severity']??null;
  if(!in_array($severity,['critical','high','medium','low'],true))$severity=match($evidence['priority']??null){'P0'=>'critical','P1','high'=>'high','P3','low'=>'low',default=>'medium'};
  $rules=$pageRules&&$service==='action_plan'?self::PAGE_CODES+self::CODES:self::CODES;
  if(is_string($original)&&isset($rules[$original]))$code=$original;
  $factors=$rules[$code]??self::SERVICES[$service]??['O16'];
  if($code==='BROKEN_LINK_TARGET')$factors=($evidence['internal']??false)===true?['A21','E08']:['A21'];
  if($code==='POOR_CWV')$factors=[match($evidence['metric']??null){'lcp_ms'=>'C01','inp_ms'=>'C02','cls'=>'C03','ttfb_ms'=>'C04','fcp_ms'=>'C05','lighthouse_performance'=>'C06',default=>throw new \InvalidArgumentException('INVALID_PERFORMANCE_METRIC')}];
  // A change in an aggregate series is not a page-level P05 observation.
  if($service==='decline_detection'&&!isset($evidence['content_context']))$factors=[];
  $category=match($factors[0][0]??null){'A'=>'TECHNICAL_SEO','B'=>'ON_PAGE_SEO','C'=>'PERFORMANCE','E'=>'INTERNAL_LINKING','G'=>'AI_VISIBILITY','H','I'=>'UX_CRO','O'=>'ANALYTICS',default=>'GROWTH_OPPORTUNITY'};
  return ['code'=>$code,'factors'=>$factors,'category'=>$category,'status'=>'ISSUE','severity'=>$severity,'source'=>$source,'observed_at'=>$at,'evidence'=>$evidence];
 }
 public static function apply(array $rec,array $check,string $lang):array {
  $severity=$check['severity'];$rec['severity']=$severity;$rec['priority']=$severity==='critical'?'P0':($severity==='low'?'P3':($severity==='high'?'P1':$rec['priority']));
  if($rec['priority']==='P0')$rec['group']='CRITICAL_FIXES';
  elseif($check['category']==='UX_CRO')$rec['group']='CONVERSION_OPPORTUNITIES';
  elseif($check['category']==='AI_VISIBILITY')$rec['group']='AI_VISIBILITY_OPPORTUNITIES';
  $rec['priority_inputs']['severity']=$severity;
  $namedPlan=isset($check['evidence']['finding_code'],self::PAGE_CODES[$check['code']]);
  if($check['category']!=='TECHNICAL_SEO'&&!$namedPlan&&!isset(self::CODES[$check['code']])){
   [$steps,$verify]=match($lang){
    'ru'=>[['Проверьте указанные наблюдения, источник, единицы и период.','Внесите изменение для указанного фактора на тестовой копии; сохраните исходные наблюдения.','Соберите новые данные того же источника и сопоставимого периода; сравните показатель и ограничения.'],'Повторите эту проверку с новыми данными того же источника и сопоставимого периода. Отсутствие данных не означает исправление.'],
    'uk','ua'=>[['Перевірте наведені спостереження, джерело, одиниці й період.','Внесіть зміну для зазначеного фактора на тестовій копії; збережіть початкові спостереження.','Зберіть нові дані того самого джерела та порівнюваного періоду; порівняйте показник й обмеження.'],'Повторіть перевірку з новими даними того самого джерела та порівнюваного періоду. Відсутність даних не означає виправлення.'],
    default=>[['Review the named observations, source, units and period.','Test the factor-specific change while retaining the baseline evidence.','Collect new evidence from the same source and comparable period; compare the metric and limitations.'],'Repeat this check using the same source and a comparable period. Missing data does not mean resolved.']};
   $rec['implementation_steps']=$steps;$rec['verification_method']=$verify;
  }
  // Imported evidence cannot establish a defect in a live page or a causal effect.
  if($check['source']!=='USER_SUPPLIED_HTML'){
   $locale=match($lang){'ru'=>1,'uk','ua'=>2,default=>0};
   $rec['expected_outcome']['text']=[
    'Recheck the supplied observations after the change. They do not establish a cause or guarantee improvement.',
    'После изменения повторите проверку по тем же показателям. Наблюдения не доказывают причину и не гарантируют улучшения.',
    'Після зміни повторіть перевірку за тими самими показниками. Спостереження не доводять причину й не гарантують поліпшення.'
   ][$locale];
   if($check['code']==='BROKEN_LINK_TARGET'&&isset($check['evidence']['first_link_position'])){
    $link=$check['evidence'];
    $locate=[
     'Find link %d among a[href] elements in the source HTML. Number of links to this destination in the HTML is %d.',
     'Найдите ссылку №%d среди элементов a[href] в исходном HTML. Число ссылок на этот адрес в HTML — %d.',
     'Знайдіть посилання №%d серед елементів a[href] у вихідному HTML. Кількість посилань на цю адресу в HTML — %d.',
    ][$locale];
    $reason=[
     'The supplied HTTP response was %d. Verify the destination and update href if necessary.',
     'В полученном ответе зафиксирован HTTP %d. Проверьте адрес назначения и при необходимости измените href.',
     'У наданій відповіді зафіксовано HTTP %d. Перевірте адресу призначення та за потреби змініть href.',
    ][$locale];
    $relative=[
     'The first link uses a relative path. Check the document base URL. For a path from the site root, start with /.',
     'Указанная ссылка использует относительный путь. Проверьте базовый URL документа. Путь от корня сайта начинается с /.',
     'Вказане посилання використовує відносний шлях. Перевірте базову URL-адресу документа. Шлях від кореня сайту починається з /.',
    ][$locale];
    $verify=[
     'Follow the link from the original page, confirm the intended content and repeat the check with fresh HTTP responses.',
     'Перейдите по ссылке с исходной страницы, проверьте содержимое и повторите анализ со свежими HTTP-ответами.',
     'Перейдіть за посиланням із вихідної сторінки, перевірте вміст і повторіть аналіз із новими HTTP-відповідями.',
    ][$locale];
    $find=sprintf($locate,$link['first_link_position'],$link['link_occurrences']);
    $action=sprintf($reason,$link['status']).($link['first_path_relative']?' '.$relative:'');
    $rec['recommended_fix']=$find.' '.$action;
    $rec['implementation_steps']=[$find,$action,$verify];
    $rec['verification_method']=$verify;
   }
   if($check['code']==='SERVICE_OPPORTUNITY'){
    $action=match($check['factors'][0]??null){
     'P01'=>[
      'Compare the title and snippet with the query. Test one change and compare CTR at similar positions for the same segment.',
      'Сопоставьте заголовок и сниппет с запросом. Измените один элемент и сравните CTR при близких позициях в том же сегменте.',
      'Зіставте заголовок і сніпет із запитом. Змініть один елемент і порівняйте CTR за близьких позицій у тому самому сегменті.'
     ],
     'P02'=>[
      'Check which page ranks for the query and whether it meets the search intent. Compare position and impressions in the same segment.',
      'Проверьте, какая страница показывается по запросу и отвечает ли она намерению пользователя. Сравните позицию и показы в том же сегменте.',
      'Перевірте, яка сторінка показується за запитом і чи відповідає вона наміру користувача. Порівняйте позицію й покази в тому самому сегменті.'
     ],
     'P03'=>[
      'Verify GA4 event collection with a test conversion before changing the landing page. Separate event counts from sessions with a conversion.',
      'До изменения страницы проверьте регистрацию события тестовой конверсией в GA4. Считайте отдельно события и сеансы с конверсией.',
      'До зміни сторінки перевірте реєстрацію події тестовою конверсією в GA4. Рахуйте окремо події та сеанси з конверсією.'
     ],
     default=>null
    };
    if($action!==null){
     $rec['recommended_fix']=$action[$locale];
     $rec['implementation_steps'][1]=$action[$locale];
    }
   }
  }
  // Normalize the producer output to the shared evidence-first contract.
  // Unknown impact, effort, confidence or cost stays explicitly unassessed.
  $rec['business_impact']??=['traffic'=>null,'conversion'=>null,'revenue'=>null,'status'=>'NOT_ESTIMATED'];
  if(is_array($rec['business_impact'])&&!isset($rec['business_impact']['status']))$rec['business_impact']['status']='NOT_ESTIMATED';
  $rec['estimated_effort']??=['level'=>'NOT_ASSESSED','cost'=>null];
  $rec['confidence']??=null;
  $rec['confidence_status']=$rec['confidence']===null?'NOT_ASSESSED':'PRODUCER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED';
  $rec['priority_inputs']??=[];
  $rec['priority_inputs']['dependencies']??=[];
  $rec['priority_inputs']['estimated_cost']??=null;
  $rec['priority_inputs']['estimated_cost_status']??='NOT_ASSESSED';
  $rec['priority_inputs']['dependencies_status']??='NOT_ASSESSED';
  $rec['cost_basis']??=['status'=>'UNKNOWN_NOT_ZERO','currency'=>null,'amount'=>null,'source'=>null];
  $rec['current_status']??='OPEN';
  $rec['created_at']??=$check['observed_at']??null;
  $rec['updated_at']??=$rec['created_at'];
  $rec['analysis_version']??='service-workbench-v281';
  $rec['data_source']??=$check['source']??null;
  $rec['evidence_source']??=['source'=>$check['source']??null,'observed_at'=>$check['observed_at']??null,'scope'=>'SERVICE_WORKBENCH_CHECK'];
  $rec['recommendation_id']??=$rec['id']??null;
  $rec['recommendation_contract_version']='recommendation-contract-v505-static';
  return $rec;
 }
}
