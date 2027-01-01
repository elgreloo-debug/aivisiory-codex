<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
final class MetricText {
 public static function labels(string $lang):array {
  $keys=['count','percent','ratio','milliseconds','CSS_pixels','minor_currency_units','boolean','average_position','missing','true','false','period_missing','clicks','impressions','sessions','conversions','converted_sessions','revenue_cents','conversion_rate','conversion_rate_percent','position','before','after','absolute_change','percent_change','checks','issues','orders','backlinks','referring_domains','query_terms','body_coverage_percent','title_coverage_percent','description_coverage_percent','h1_coverage_percent','follow_links','nofollow_links','unknown_relation_links','empty_anchor_links','unknown_anchor_links','observations','ranked_urls','rows_checked','opportunities','keywords','clusters','pages','competitor_pages','missing_terms','allocation_breakdown','attribution_model','first_touch','last_touch','linear','url','channel','attributed_revenue','entity_matches','listed_citations','responses_with_citations','entity_match_rate_percent','points_checked','keyword_count','findings_count','actions_count','alerts','rules_configured','rules_evaluated','ai_observations','provider','model','observed_at','literal_match','supplied_citations','partial_evidence','trend_summary','first_observation_value','last_observation_value','entity'];
  $labels=array_combine($keys,match($lang){
   'ru'=>['шт.','%','доля','мс','CSS px','мин. ден. ед.','','средняя позиция','Не измерено','Да','Нет','Период источника не предоставлен','Клики','Показы','Сеансы','События конверсии','Сеансы с конверсией','Выручка','Доля сеансов с конверсией','События конверсии / сеансы × 100','Позиция','До','После','Изменение','Изменение, %','Проверки','Проблемы','Заказы','Обратные ссылки','Уникальные hostname источников','Слова запроса','Покрытие текста страницы','Покрытие title','Покрытие description','Покрытие H1','Ссылки с явным nofollow=false','Ссылки с явным nofollow=true','Ссылки с неизвестным типом','Ссылки с явно пустым анкором','Ссылки с неизвестным анкором','Наблюдения','Уникальные URL в снимке','Проверенные строки','Кандидаты для проверки','Ключевые фразы','Лексические группы','Страницы','Страницы для сравнения','Отсутствующие фразы в предоставленных наборах','Распределение предоставленной выручки','Модель распределения','Первое касание','Последнее касание','Линейная','URL','Канал','Распределённая выручка','Буквальные совпадения названия','Перечисленные ссылки','Ответы со ссылками','Доля буквальных совпадений названия','Проверенные наблюдения','Уникальные предоставленные фразы','Предоставленные замечания','Действия для проверки','Предупреждения','Настроенные правила','Проверенные правила','Предоставленные ответы ИИ','Подпись провайдера','Подпись модели','Время наблюдения','Буквальное совпадение названия','Перечисленные предоставленные ссылки','Показана часть свидетельств; полные данные остаются в сохранённом отчёте и CSV.','Динамика предоставленных значений','Первое предоставленное значение','Последнее предоставленное значение','Предоставленное название'],
   'uk','ua'=>['шт.','%','частка','мс','CSS px','мін. грош. од.','','середня позиція','Не виміряно','Так','Ні','Період джерела не надано','Кліки','Покази','Сеанси','Події конверсії','Сеанси з конверсією','Дохід','Частка сеансів з конверсією','Події конверсії / сеанси × 100','Позиція','До','Після','Зміна','Зміна, %','Перевірки','Проблеми','Замовлення','Зворотні посилання','Унікальні hostname джерел','Слова запиту','Покриття тексту сторінки','Покриття title','Покриття description','Покриття H1','Посилання з явним nofollow=false','Посилання з явним nofollow=true','Посилання з невідомим типом','Посилання з явно порожнім анкором','Посилання з невідомим анкором','Спостереження','Унікальні URL у знімку','Перевірені рядки','Кандидати для перевірки','Ключові фрази','Лексичні групи','Сторінки','Сторінки для порівняння','Відсутні фрази в наданих наборах','Розподіл наданого доходу','Модель розподілу','Перше торкання','Останнє торкання','Лінійна','URL','Канал','Розподілений дохід','Буквальні збіги назви','Перелічені посилання','Відповіді з посиланнями','Частка буквальних збігів назви','Перевірені спостереження','Унікальні надані фрази','Надані зауваження','Дії для перевірки','Попередження','Налаштовані правила','Перевірені правила','Надані відповіді ШІ','Мітка провайдера','Мітка моделі','Час спостереження','Буквальний збіг назви','Перелічені надані посилання','Показано частину свідчень; повні дані залишаються у збереженому звіті та CSV.','Динаміка наданих значень','Перше надане значення','Останнє надане значення','Надана назва'],
   default=>['count','%','ratio','ms','CSS px','minor currency units','','average position','Not measured','Yes','No','Source period not supplied','Clicks','Impressions','Sessions','Conversion events','Converted sessions','Revenue','Session conversion rate','Conversion events / sessions × 100','Position','Before','After','Change','Change, %','Checks','Issues','Orders','Backlinks','Unique referring hostnames','Query terms','Page text coverage','Title coverage','Description coverage','H1 coverage','Explicit nofollow=false links','Explicit nofollow=true links','Unknown relation links','Explicitly empty anchor links','Unknown anchor links','Observations','Unique URLs in snapshot','Rows checked','Candidates for review','Keywords','Lexical groups','Pages','Comparison pages','Missing terms in supplied sets','Supplied revenue allocation','Attribution model','First touch','Last touch','Linear','URL','Channel','Allocated revenue','Literal entity matches','Listed citations','Responses with citations','Literal entity match rate','Observations checked','Distinct supplied keywords','Supplied findings','Review actions','Alerts','Configured rules','Evaluated rules','Supplied AI observations','Provider label','Model label','Observation time','Literal entity match','Listed supplied citations','Only part of the evidence is shown; complete data remains in the saved report and CSV.','Supplied series summary','First supplied value','Last supplied value','Supplied entity']});
  $labels+=array_combine(['views','event_count','key_events','title_count'],match($lang){
   'ru'=>['Просмотры','События','Ключевые события','Заголовки страниц'],
   'uk','ua'=>['Перегляди','Події','Ключові події','Заголовки сторінок'],
   default=>['Views','Events','Key events','Page titles']});
  $labels+=array_combine(['source_pages','source_hosts','shared_sources','dated_sources','source_rows'],match($lang){
   'ru'=>['Страницы-источники','Хосты источников','В обоих файлах','С датой сканирования','Строк до объединения'],
   'uk','ua'=>['Сторінки-джерела','Хости джерел','В обох файлах','З датою сканування','Рядків до об’єднання'],
   default=>['Linking pages','Source hosts','In both files','With crawl dates','Rows before merging']});
  $conversionKeys=['gsc_clicks','gsc_impressions','ga4_sessions','ga4_conversions','converted_session_rate_percent','converted_session_rate_interval'];
  $labels+=array_combine($conversionKeys,match($lang){
   'ru'=>['Клики GSC','Показы GSC','Сеансы GA4','События конверсии GA4','Доля сеансов с конверсией','Интервал доли сеансов с конверсией'],
   'uk','ua'=>['Кліки GSC','Покази GSC','Сеанси GA4','Події конверсії GA4','Частка сеансів з конверсією','Інтервал частки сеансів з конверсією'],
   default=>['GSC clicks','GSC impressions','GA4 sessions','GA4 conversion events','Converted-session rate','Converted-session rate interval']});
  $labels+=array_combine(['publication_pages','brand_pages','linked_mentions','unknown_mentions','classified_mentions','editorial_mentions','competitor_checked','competitor_links','checked_mentions','unlinked_mentions','attributed_pages','attributed_hosts'],match($lang){
   'ru'=>['Страниц в выборке','Страниц с названием','Со ссылкой','Ссылка не проверена','С известным типом','Редакционных упоминаний','Проверено для конкурента','Страниц со ссылкой на конкурента','Проверено на ссылку','Упоминаний без ссылки','Редакционных ссылок с автором','Хостов публикаций с автором'],
   'ua','uk'=>['Сторінок у вибірці','Сторінок із назвою','З посиланням','Посилання не перевірено','З відомим типом','Редакційних згадок','Перевірено для конкурента','Сторінок із посиланням на конкурента','Перевірено на посилання','Згадок без посилання','Редакційних посилань з автором','Хостів публікацій з автором'],
   default=>['Sample pages','Pages naming brand','With target link','Link unchecked','Known publication type','Editorial mentions','Checked for competitor','Pages linking to competitor','Target link checked','Unlinked mentions','Bylined editorial links','Bylined source hosts']});
  $labels+=array_combine(['eligible_pairs','eligible_hosts','within_host_pairs','cross_host_pairs'],match($lang){
   'ru'=>['Пар для сравнения','Хостов для сравнения','Пар с повтором внутри хоста','Пар с повтором на разных хостах'],
   'ua','uk'=>['Пар для порівняння','Хостів для порівняння','Пар із повтором у межах хоста','Пар із повтором на різних хостах'],
   default=>['Eligible pairs','Eligible hosts','Pairs repeating within a host','Pairs repeating across hosts']});
  $labels+=array_combine(['review_pairs','same_host_links','blank_anchor','missing_anchor','missing_relation'],match($lang){
   'ru'=>['Пар для проверки','Совпадает хост источника и цели','Пустой анкор','Анкор не указан','Не указан nofollow'],
   'uk','ua'=>['Пар для перевірки','Збігається хост джерела та цілі','Порожній анкор','Анкор не вказано','Не вказано nofollow'],
   default=>['Pairs to review','Same source and target host','Blank anchor','Unspecified anchor','Unspecified nofollow']});
  $labels+=array_combine(['lost_links','added_links','previous_added','added_delta','interval_seconds','previous_at','baseline_at','snapshot_scope'],match($lang){
   'ru'=>['Исчезло из выгрузки','Появилось в выгрузке','Появилось за прошлый интервал','Изменение числа появлений','Интервал в секундах','Прошлый снимок','Начальный снимок','Охват'],
   'ua','uk'=>['Зникло з вибірки','З’явилося у вибірці','З’явилося за минулий інтервал','Зміна кількості появ','Інтервал у секундах','Попередній знімок','Початковий знімок','Охоплення'],
   default=>['Missing from export','Added to export','Added in prior interval','Change in additions','Interval in seconds','Previous snapshot','Initial snapshot','Scope']});
  $labels+=array_combine(["target_url","topic_matches","topic_differences","topic_unknown"],match($lang){
   "ru"=>["Целевая страница","Темы совпадают","Темы различаются","Недостаточно данных о темах"],
   "uk","ua"=>["Цільова сторінка","Теми збігаються","Теми різняться","Недостатньо даних про теми"],
   default=>["Target page","Matching topics","Different topics","Missing topic information"]});
  $labels+=array_combine(['queries_with_same_context_overlap','reviewable_suggestions','referenced_actions'],match($lang){
   'ru'=>['Запросы с пересечением в одинаковых условиях','Предложения для проверки','Действия, на которые ссылается отчёт'],
   'uk','ua'=>['Запити з перетином за однакових умов','Пропозиції для перевірки','Дії, на які посилається звіт'],
   default=>['Queries overlapping in the same context','Suggestions for review','Referenced actions']
  });
  $labels["elements_to_review"]=match($lang){"ru"=>"Факторы для ручной проверки","uk","ua"=>"Фактори для ручної перевірки",default=>"Factors for manual review"};
  return $labels+match($lang){
   'ru'=>['linked_targets'=>'Уникальные адреса','provided_link_responses'=>'Загружено ответов HTTP','available_link_observations'=>'Доступные адреса','broken_observations'=>'Не найдено (404 и 410)','unresolved_link_responses'=>'Неподтверждённые HTTP-ответы','unmeasured_links'=>'Адреса без ответа HTTP'],
   'uk','ua'=>['linked_targets'=>'Унікальні адреси','provided_link_responses'=>'Завантажено відповідей HTTP','available_link_observations'=>'Доступні адреси','broken_observations'=>'Не знайдено (404 і 410)','unresolved_link_responses'=>'Непідтверджені HTTP-відповіді','unmeasured_links'=>'Адреси без відповіді HTTP'],
   default=>['linked_targets'=>'Unique URLs','provided_link_responses'=>'Imported HTTP responses','available_link_observations'=>'Available URLs','broken_observations'=>'Not found (404 and 410)','unresolved_link_responses'=>'Unresolved HTTP responses','unmeasured_links'=>'URLs without HTTP responses']} + match($lang){
   'ru'=>['provided_pages'=>'Предоставленные страницы','unique_edges'=>'Уникальные направленные ссылки','reachable_pages'=>'Достижимые страницы','unreachable_pages'=>'Недостижимые страницы','zero_inlink_pages'=>'Страницы без входящих ссылок','equal_hash_groups'=>'Группы одинаковых хешей'],
   'uk','ua'=>['provided_pages'=>'Надані сторінки','unique_edges'=>'Унікальні спрямовані посилання','reachable_pages'=>'Досяжні сторінки','unreachable_pages'=>'Недосяжні сторінки','zero_inlink_pages'=>'Сторінки без вхідних посилань','equal_hash_groups'=>'Групи однакових хешів'],
   default=>['provided_pages'=>'Supplied pages','unique_edges'=>'Unique directed links','reachable_pages'=>'Reachable pages','unreachable_pages'=>'Unreachable pages','zero_inlink_pages'=>'Pages without incoming links','equal_hash_groups'=>'Equal hash groups']};

 }
 public static function name(string $key,array $t):string {return implode(' · ',array_map(static fn($p)=>$t[$p]??$p,explode('.',$key)));}
 public static function value(array $m,array $t):string {$v=$m['value'];if(is_float($v)&&($m['unit']??null)==='count')$v=rtrim(rtrim(number_format($v,6,'.',''),'0'),'.');return ($v===null?$t['missing']:(is_bool($v)?$t[$v?'true':'false']:(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR):(string)$v))).' '.($t[$m['unit']]??$m['unit']).(!empty($m['currency'])?' '.$m['currency']:'');}
 /** Only convert known two-decimal currencies. Other ISO codes keep the declared minor unit. */
 public static function displayCents(?string $currency):bool {
  return in_array($currency,['UAH','USD','EUR','PLN','GBP','RON','CAD','AUD','RUB','KZT','CHF','CZK'],true);
 }
 public static function percentage(float $value,string $decimal):string {
  if($value>0 && $value<0.005)return '<0'.$decimal.'01%';
  return number_format($value,2,$decimal,'').'%';
 }
 /** Human-readable summaries only. Calculations, evidence and raw JSON retain their precision. */
 public static function googleSummary(array $r,string $lang):array {
  if(!in_array($r['service']??null,['gsc','gsc_queries','ga4'],true))return [];
  $labels=self::labels($lang);
  $local=in_array($lang,['ru','uk','ua'],true);
  $decimal=$local?',':'.';
  $out=[];
  foreach($r['metric_provenance']??[] as $key=>$m){
   $v=$m['value']??null;
   $unit=$m['unit']??'';
   if($v===null){$out[$key]=$labels['missing'];continue;}
   if(!is_int($v)&&!is_float($v))continue;
   if($unit==='ratio'&&in_array($key,['ctr','conversion_rate'],true)){
    $out[$key]=self::percentage($v*100,$decimal);
   }elseif($unit==='minor_currency_units'&&is_int($v)&&abs($v)<=9007199254740991&&self::displayCents($m['currency']??null)){
    $out[$key]=($v<0?'-':'').intdiv(abs($v),100).$decimal.sprintf('%02d',abs($v)%100).' '.$m['currency'];
   }elseif($unit==='average_position'&&$key==='position'){
    $out[$key]=number_format($v,2,$decimal,'');
   }elseif($unit==='count'){
    $value=number_format($v,6,$decimal,$local?"\u{202F}":',');
    $out[$key]=rtrim(rtrim($value,'0'),$decimal);
   }
  }
  return $out;
 }
 public static function reliability(string $value,array $labels,string $lang):string {
  return match($value){
   'NOT_MEASURED'=>$labels['missing'],
   'SOURCE_PERIOD_NOT_PROVIDED'=>$labels['period_missing'],
   'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED'=>match($lang){
    'ru'=>'Предоставленные данные не проверены независимо',
    'uk','ua'=>'Надані дані не перевірено незалежно',
    default=>'Supplied data not independently verified',
   },
   'SERVER_RECORD_WITH_ORIGINAL_SOURCE_LIMITS'=>match($lang){
    'ru'=>'Сохранённая запись с ограничениями исходного источника',
    'uk','ua'=>'Збережений запис з обмеженнями початкового джерела',
    default=>'Saved record subject to original source limitations',
   },
   default=>$value,
  };
 }
 public static function linkPeriod(array $m,array $t):string {
  $plain=self::period($m,$t);
  $stamp='(\\d{4}-\\d{2}-\\d{2})T(\\d{2}:\\d{2}:\\d{2})Z';
  if(!preg_match('/^'.$stamp.' - '.$stamp.'$/D',$plain,$parts))return $plain;
  [, $date,$time,$endDay,$endTime]=$parts;
  $end=$date===$endDay?($time===$endTime?'':' – '.$endTime):' – '.$endDay.' '.$endTime;
  return $date.' '.$time.$end.' UTC';
 }
 public static function period(array $m,array $t):string {return ($m['period']['kind']??null)==='ANALYSIS_SNAPSHOT_NOT_SOURCE_PERIOD'?$t['period_missing']:$m['period']['start'].' - '.$m['period']['end'];}
}
