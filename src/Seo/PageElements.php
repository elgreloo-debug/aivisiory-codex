<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Crawl\UrlReference as Url;
use AIVisiory\ServiceWorkbench\Input;

require_once __DIR__.'/PageBrief.php';
require_once __DIR__.'/../Audit/SchemaAudit.php';
require_once __DIR__.'/LocaleCluster.php';
require_once __DIR__.'/NavigationEvidence.php';
require_once __DIR__.'/TopicMap.php';
final class PageElements {
 public const VERSION='page-elements-20261218';
 private static function words(string $s):array {
  preg_match_all('/[\p{L}\p{M}\p{N}]+/u',mb_strtolower($s,'UTF-8'),$matches);
  return $matches[0];
 }
 private static function linkText(\DOMNode $node):string {
  if($node instanceof \DOMText)return $node->textContent;
  if(!$node instanceof \DOMElement||$node->hasAttribute('hidden')||in_array($node->tagName,['script','style','template'],true))return '';
  if($node->tagName==='img')return $node->getAttribute('alt');
  $text='';
  foreach($node->childNodes as $child)$text.=' '.self::linkText($child);
  return $text;
 }
 public static function checks(string $service,string $url,array $data,string $lang):array {
  $doc=new \DOMDocument();
  $prior=libxml_use_internal_errors(true);
  try{$doc->loadHTML('<?xml encoding="UTF-8">'.$data['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
  finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
  $xp=new \DOMXPath($doc);
  $base=$url;
  $element=$xp->query('//base[@href]')->item(0);
  if($element&&trim($element->getAttribute('href'))!=='')$base=Url::resolve($url,trim($element->getAttribute('href')));
  $basis=['measurement_version'=>self::VERSION,'page_url'=>$url,'html_sha256'=>hash('sha256',$data['html'])];
  $texts=self::texts($lang);
  $out=[];
  $add=static function(string $id,?bool $flag,array $facts)use(&$out,$basis,$texts){
   $status=$flag===null?'NOT_MEASURED':($flag?'NEEDS_REVIEW':'OBSERVED');
   $out[]=['code'=>$id,'status'=>$status,'source'=>isset($facts['topic_map_sha256'])?'USER_IMPORTED_DATA':'HTML_ONLY','severity'=>'low','evidence'=>$basis+$facts,
    'recommendation'=>$texts[$id],'limitation'=>$texts['limit']];
  };
  if($service==='images'){
   $images=$xp->query('//img[not(ancestor::template)]');
   $missing=$empty=$names=$generic=0;
   foreach($images as $img){
    if(!$img->hasAttribute('alt'))$missing++;
    elseif(!preg_match('/[^\s\p{Z}]/u',$img->getAttribute('alt')))$empty++;
    $src=trim($img->getAttribute('src'));
    if($src===''||$src[0]==='#'||$src[0]==='?')continue;
    try{$path=parse_url(Url::resolve($base,$src),PHP_URL_PATH);}catch(\InvalidArgumentException){continue;}
    if(!$path||str_ends_with($path,'/'))continue;
    $stem=pathinfo(rawurldecode(basename($path)),PATHINFO_FILENAME);
    if($stem==='')continue;
    $names++;
    if(preg_match('/^(?:image|img|photo|picture|banner|download|untitled|(?:img|image|photo)[-_]?\d+|[a-f0-9]{16,})$/iD',$stem))$generic++;
   }
   $add('B14',$images->length?$missing>0:null,['image_count'=>$images->length,'missing_alt_attribute'=>$missing,'empty_alt_count'=>$empty]);
   $add('B15',$names?$generic>0:null,['image_count'=>$images->length,'names_checked'=>$names,'opaque_names'=>$generic]);
   return $out;
  }
  $approved=[];$titles=[];$origin=Url::origin($url);
  $rows=array_key_exists('target_titles',$data)?Input::rows($data['target_titles'],200,true):[];
  foreach($rows as $row){
   $target=Input::url($row['url']??null);
   $title=Input::text($row['title']??null,300);
   if(array_diff(array_keys($row),['url','title','approved_labels'])||Url::origin($target)!==$origin||isset($titles[$target])||!self::words($title))
    throw new \InvalidArgumentException('INVALID_HTML_INPUT');
   $titles[$target]=$title;
   if(array_key_exists('approved_labels',$row)){
    $labels=$row['approved_labels'];
    if(!is_array($labels)||!array_is_list($labels)||!$labels||count($labels)>10)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
    foreach($labels as $label){
     $key=Input::key(Input::text($label,120));
     if(!self::words($key)||isset($approved[$target][$key]))throw new \InvalidArgumentException('INVALID_HTML_INPUT');
     $approved[$target][$key]=true;
    }
   }
  }
  $limit=array_key_exists('internal_link_limit',$data)?Input::integer($data['internal_link_limit'],1,10000):null;
  $stop=explode(' ','a an the and in on of at to for with or by is в и на о а с по для из от к у или за до про та й з із у від чи');
  $review=$confirmed=0;
  $inside=$outside=$empty=$generic=$matched=$compared=$context=$invalid=0;
  $seen=[];$visible=[];
  foreach($xp->query('//a[@href and not(ancestor::template)]') as $link){
   $ref=trim($link->getAttribute('href'));
   if($ref===''||$ref[0]==='#'||preg_match('~^(?!https?:)[a-z][a-z0-9+.\-]*:~i',$ref))continue;
   try{$target=Url::resolve($base,$ref);}catch(\InvalidArgumentException){$invalid++;continue;}
   if(Url::origin($target)!==$origin){$outside++;continue;}
   $inside++;$seen[$target]=true;
   if((isset($data["page_review"])||isset($data["topic_map"]))&&!$xp->evaluate("boolean(ancestor-or-self::*[@hidden or @aria-hidden='true' or self::noscript])",$link))$visible[$target]=true;
   $label=self::linkText($link);$words=self::words($label);
   if(!$words)$empty++;
   elseif(in_array(implode(' ',$words),['click here','read more','learn more','here','more','подробнее','читать далее','здесь','детальніше','читати далі'],true))$generic++;
   if(isset($titles[$target])&&$words){
    $compared++;
    $titleWords=self::words($titles[$target]);
    if(array_intersect($words,$titleWords))$matched++;
    $allowed=isset($approved[$target][Input::key($label)]);
    if(TopicMap::review($words,$titleWords,$stop,$allowed,isset($approved[$target])))$review++;
    elseif($allowed)$confirmed++;
   }
   if($xp->evaluate('boolean(ancestor::p and (ancestor::article or ancestor::main) and not(ancestor::nav or ancestor::footer or ancestor::header or ancestor::aside))',$link))$context++;
  }
  if(array_diff_key($titles,$seen))throw new \InvalidArgumentException('INVALID_HTML_INPUT');
  $common=['internal_count'=>$inside,'unresolved_hrefs'=>$invalid];
  $add('B16',$inside?($empty+$generic)>0:null,$common+['blank_anchors'=>$empty,'generic_count'=>$generic]);
  $add('B17',$invalid&&!$outside?null:false,['external_count'=>$outside,'unresolved_hrefs'=>$invalid]);
  if(array_key_exists("topic_map",$data))TopicMap::analyze($url,$data["topic_map"],$visible,$add);
  $extra=$compared?['approved_matches'=>$confirmed,'review_anchors'=>$review]:[];
  $add('E09',$compared?$review>0:null,$common+$extra+['compared_anchors'=>$compared,'common_word_count'=>$matched,'title_input_sha256'=>hash('sha256',json_encode($approved?[$titles,$approved]:$titles,JSON_THROW_ON_ERROR))]);
  $add('E14',$inside?false:null,$common+['in_body_paragraphs'=>$context]);
  $add('E16',$limit===null||($invalid&&$inside<=$limit)?null:$inside>$limit,$common+['declared_link_limit'=>$limit,'unique_link_count'=>count($seen)]);
  if(array_key_exists('page_review',$data))PageBrief::analyze($xp,$url,$data["page_review"],$visible,$invalid,$add);
  if(array_key_exists("locale_cluster",$data["page_review"]??[]))LocaleCluster::check($url,$data["html"],$data["page_review"]["locale_cluster"],$add);
  NavigationEvidence::analyze($xp,$url,$base,self::linkText(...),$add);
  return $out;
 }
 public static function labels(string $lang):array {
  require_once __DIR__.'/../ServiceWorkbench/PdfEvidenceLabels.php';
  $all=\AIVisiory\ServiceWorkbench\PdfEvidenceLabels::labels($lang);
  return array_intersect_key($all,array_flip([
   'modern_srcset_count','webp_src_references','avif_src_references','bmp_or_tiff_references','modern_picture_type_declarations','lazy_loading_attribute_count','unresolved_script_count','third_party_script_references','net_html_bytes','net_css_bytes','net_js_bytes','net_code_bytes','net_requests','net_failures','contact_link_candidates','privacy_link_count','terms_link_count',
   'organizations','named_organizations','contact_barriers','keyword_matches','keyword_titles','keyword_h1','keyword_descriptions','keyword_paragraphs','focus_head_css','focus_sync_js','focus_css','focus_css_repeats','focus_css_bad','focus_js','focus_js_repeats','focus_js_bad','focus_async',
   'secondary_total','secondary_found','secondary_missing','phrase_paragraphs','phrase_hits','phrase_repeats','review_interval_days','date_review_errors','declared_age_days','future_change','cache_fields','cache_no_store','cache_revalidate','cache_invalid','cache_ttl_seconds','font_preloads','font_cors_review','font_duplicates','font_bad_urls','citation_refs','citation_targets','citation_unlinked','menu_links_checked','menu_missing_names','menu_vague','menu_conflicts','bot_unknown','deny_oaisearchbot','deny_gptbot','deny_claudebot','deny_perplexitybot',
   'required_unlabelled','discovery_unlabelled','lead_forms','lead_issues','inactive_ctas','cta_label_candidates','form_control_count','unlabelled_form_controls','required_control_count','search_control_candidates','filter_control_candidates','declared_typed_entities','declared_unnamed_entities','duplicate_heading_texts','empty_headings','checked_title_declarations','matching_title_declarations',
   'timeline_issues','invalid_citations','visible_word_count_estimate','sentences_with_4plus_words','longest_sentence_words','nav_targets','nav_faults','images_missing_alt_attribute','unnamed_links_or_buttons','automated_issue_count','publication_date_declarations','modification_date_declarations','citation_markup_count','explicit_reference_links','heading_level_jumps','h1_count',
   'request_samples','request_timeouts','http_failures','last_http_status','status_changes','server_failures',
   'snapshots','capture_issues','response_code','robots_denial','meta_denial','header_denial','canonical_difference','mixed_resources','insecure_forms','unparsed_resources','changed_title','changed_h','changed_text','changed_links','changed_canonical','changed_noindex','script_text_change','script_links','empty_render','script_metadata','viewport_missing','mobile_overflow','mobile_links_lost','mobile_content_change','mobile_metadata',
   'trail_candidates','trail_levels','trail_issues','menu_entries','menu_depth','menu_issues','pager_directions','pager_issues',
   'locale_pages','missing_snapshots','flagged_languages','alternate_errors','outside_cluster','return_errors','canonical_errors','translation_canonical_errors','nodes','invalid_values','missing_advisory_fields','profile_issues',
   'reference_rows','seller_conflicts','unknown_pairs','model_conflicts','topic_count','hub_errors','unreachable_pages','missing_hub_links',
   'journey_records','rejection_errors','delivery_errors','retry_errors','binding_errors','payload_errors','path_errors',
   'product_name_errors','product_description_errors','product_image_errors','syntax_faults','profile_faults','value_faults','single_response_ms','lab_samples','field_samples','lab_single_ms','field_single_ms','lab_p75_ms','field_p75_ms','own_phrases','rival_pages','gap_phrases','matched_phrases','pages_with_gaps','shared_gaps','universal_gaps',
   'checked_items','review_errors','absent_types','unprofiled_types','bad_profiles','label_conflicts','cart_loss','checkout_loss','order_loss',
   'image_count','missing_alt_attribute','empty_alt_count','names_checked','opaque_names',
   'internal_count','external_count','unresolved_hrefs','blank_anchors','generic_count',
   'compared_anchors','common_word_count','in_body_paragraphs','declared_link_limit','unique_link_count',
   'landing_total','missing_landings','landing_rows','ordered_trails','expected_levels','observed_levels','first_difference','candidate_links','candidate_rows','faq_questions','faq_answers','sentence_total','prose_words','longest_sentence','sentence_budget','over_budget','section_total','missing_sections','section_rows','approved_matches','review_anchors'
  ]));
 }
 public static function texts(string $lang):array {
  $i=match($lang){'ru'=>1,'ua','uk'=>2,default=>0};
  $profiles=[];
  foreach(\AIVisiory\Audit\SchemaAudit::PROFILES as $type=>$fields){
   $id='L'.sprintf('%02d',count($profiles)+1);
   $list=implode(', ',$fields);
   if($type==='AggregateRating')$list.=' / reviewCount';
   $profiles[$id]=[
    "$type. Check $list against the page. Correct missing or invalid values and retest.",
    "$type. Сверьте поля $list со страницей. Исправьте пропуски и ошибки, повторите проверку.",
    "$type. Звірте поля $list зі сторінкою. Виправте пропуски й помилки, повторіть перевірку."
   ][$i];
  }
  $gapLimit=['Only imported phrases. Confirm matching language, region and intent. Demand and page contents are unverified.','Только импортированные фразы. Сверьте язык, регион и намерение. Спрос и текст страниц не проверены.','Лише імпортовані фрази. Звірте мову, регіон і намір. Попит і текст сторінок не перевірено.'][$i];
  return $profiles+[
   'limit_B27'=>$gapLimit,'limit_J07'=>$gapLimit,'limit_J08'=>$gapLimit,
   'N12'=>["Check the offer currency code against the target market.","Сверьте код валюты предложения с целевым рынком.","Звірте код валюти пропозиції з цільовим ринком."][$i],
   'N04'=>["Check the street or locality against the contact page.","Сверьте улицу или населённый пункт с контактами.","Звірте вулицю або населений пункт із контактами."][$i],
   'N06'=>["Verify the business category or its URL in additionalType.","Проверьте категорию компании или её URL в additionalType.","Перевірте категорію компанії або її URL в additionalType."][$i],
   'N05'=>["Verify days and local opening and closing times.","Сверьте дни работы и местное время открытия и закрытия.","Звірте дні роботи та місцевий час відкриття й закриття."][$i],
   'H13'=>["Check the name, description and image for each product.","Проверьте название, описание и изображение каждого товара.","Перевірте назву, опис і зображення кожного товару."][$i],
   'G30'=>["Check JSON syntax, entity types and flagged fields separately.","Проверьте синтаксис JSON, типы объектов и отмеченные поля по отдельности.","Перевірте синтаксис JSON, типи об’єктів і позначені поля окремо."][$i],
   'C22'=>["Compare response times for the same URL under similar conditions.","Сравнивайте время ответа одного URL в сходных условиях.","Порівнюйте час відповіді однієї URL-адреси за подібних умов."][$i],
   'name_C22'=>["Response time","Время ответа","Час відповіді"][$i],
   'limit_C22'=>["Imported durations in ms. Separate lab and field p75 from two samples onward. Neither TTFB nor server CPU time.","Импорт в мс. p75 отдельно для лабораторных и полевых данных от двух замеров. Время до первого байта и работа процессора не оцениваются.","Імпорт у мс. p75 окремо для лабораторних і польових даних від двох вимірів. Час до першого байта й робота процесора не оцінюються."][$i],
   'limit_N12'=>["Local currency list only. Market fit is unverified.","Сверка с локальным справочником. Соответствие рынку не подтверждено.","Звірка з локальним довідником. Відповідність ринку не підтверджена."][$i],
   'B27'=>["Compare missing phrases with your page before editing.","Сверьте отсутствующие фразы с текстом страницы перед правкой.","Звірте відсутні фрази з текстом сторінки перед змінами."][$i],
   'J07'=>["Check topics shared by several competing pages first.","Сначала проверьте темы, общие для нескольких страниц конкурентов.","Спочатку перевірте теми, спільні для кількох сторінок конкурентів."][$i],
   'J08'=>["Compare missing queries by the number of distinct competing pages.","Сравните пропущенные запросы по числу разных страниц конкурентов.","Порівняйте пропущені запити за кількістю різних сторінок конкурентів."][$i],
   'name_B06'=>["Secondary phrases","Дополнительные фразы","Додаткові фрази"][$i],
   'name_B13'=>["Consecutive repeats","Повторы фразы подряд","Повтори фрази поспіль"][$i],
   'name_B11'=>["Editorial review period","Срок проверки материала","Строк перевірки матеріалу"][$i],
   'name_C13'=>["Browser cache policy","Кеш браузера","Кеш браузера"][$i],
   'name_C15'=>["Font preloads","Предзагрузка шрифтов","Попереднє завантаження шрифтів"][$i],
   'name_D12'=>["Citation links","Адреса источников","Адреси джерел"][$i],
   'name_H11'=>["Navigation labels","Названия пунктов меню","Назви пунктів меню"][$i],
   'name_G01'=>["AI crawler rules","Правила для ИИ-ботов","Правила для ШІ-ботів"][$i],
   'B06'=>["Review missing phrases by their positions in your list. Add only relevant terms.","Сверьте пропуски по номерам в вашем списке. Добавляйте фразы только по смыслу.","Звірте пропуски за номерами у списку. Додавайте фрази лише за змістом."][$i],
   'B13'=>["Read consecutive repeats in context. They do not prove spam.","Перечитайте повторы подряд в контексте. Сами по себе они не доказывают спам.","Перечитайте повтори поспіль у контексті. Самі по собі вони не доводять спам."][$i],
   'B11'=>["Compare the stated date with the HTTP snapshot and review period. Verify the facts before changing the date.","Сверьте дату с HTTP-снимком и сроком проверки. До изменения даты проверьте факты.","Звірте дату зі знімком HTTP та строком перевірки. Перед зміною дати перевірте факти."][$i],
   'C13'=>["Check max-age against the page update cycle. Keep private content protected.","Сверьте max-age с частотой обновления страницы. Сохраните защиту личных данных.","Звірте max-age із частотою оновлення сторінки. Збережіть захист особистих даних."][$i],
   'C15'=>["Preload critical fonts only. Check duplicate URLs and anonymous crossorigin in a browser.","Предзагружайте только важные шрифты. Проверьте повторы и анонимный режим crossorigin в браузере.","Завантажуйте завчасно лише важливі шрифти. Перевірте повтори й анонімний режим crossorigin у браузері."][$i],
   'D12'=>["Check each cited URL and whether its content supports the claim.","Проверьте адреса источников и подтверждение каждого утверждения в их тексте.","Перевірте адреси джерел і підтвердження кожного твердження в їхньому тексті."][$i],
   'H11'=>["Name each menu link by its destination. Distinguish identical labels that open different pages.","Укажите цель каждого пункта меню. Различайте подписи ссылок на разные страницы.","Укажіть мету кожного пункту меню. Розрізняйте підписи посилань на різні сторінки."][$i],
   'G01'=>["1 means blocked and 0 means no matching ban. Check search and training policies separately. Verify actual access in logs.","1 означает запрет, 0 означает отсутствие запрета. Разделяйте поиск и обучение. Проверьте фактический доступ по журналам.","1 означає заборону, 0 означає відсутність заборони. Розділяйте пошук і навчання. Перевірте фактичний доступ за журналами."][$i],
   'name_B05'=>["Primary phrase","Целевая фраза","Цільова фраза"][$i],
   'name_B12'=>["Phrase placement","Размещение фразы","Розміщення фрази"][$i],
   'name_C07'=>["Potential render blockers","Возможные задержки отрисовки","Можливі затримки відтворення"][$i],
   'name_C08'=>["CSS references","Подключение CSS","Підключення CSS"][$i],
   'name_C09'=>["Script loading","Загрузка скриптов","Завантаження скриптів"][$i],
   'D06'=>["Check the organization name in JSON-LD against the company details.","Сверьте название организации в JSON-LD с реквизитами.","Звірте назву організації в JSON-LD з реквізитами."][$i],
   'H02'=>["Check the main action is visible and works.","Проверьте видимость и работу основной кнопки.","Перевірте видимість і роботу основної кнопки."][$i],
   'H05'=>["Label required fields and test errors.","Подпишите обязательные поля и проверьте ошибки.","Підпишіть обов’язкові поля й перевірте помилки."][$i],
   'I06'=>["Link each label to its field.","Свяжите каждую подпись с полем.","Пов’яжіть кожен підпис з полем."][$i],
   'I07'=>["Label search and filters. Test empty results.","Подпишите поиск и фильтры. Проверьте пустую выдачу.","Підпишіть пошук і фільтри. Перевірте порожню видачу."][$i],
   'H18'=>["Check contact labels, field names and delivery.","Проверьте подписи и имена полей и доставку заявки.","Перевірте підписи й імена полів та доставку заявки."][$i],
   'G09'=>["Verify entity names in JSON-LD.","Сверьте названия сущностей в JSON-LD.","Звірте назви сутностей у JSON-LD."][$i],
   'G14'=>["Fill blank headings and clarify repeats.","Заполните пустые заголовки и уточните повторы.","Заповніть порожні заголовки й уточніть повтори."][$i],
   'G15'=>["Check the brand in page and social titles.","Сверьте бренд в заголовках страницы и соцсетей.","Звірте бренд у заголовках сторінки та соцмереж."][$i],
   'I02'=>["Split complex sentences if clarity improves.","Разбейте сложные предложения для ясности.","Розділіть складні речення для ясності."][$i],
   'I03'=>["Check heading order and visual emphasis.","Проверьте порядок и выделение заголовков.","Перевірте порядок і виділення заголовків."][$i],
   'I04'=>["Name menu links and test targets.","Подпишите ссылки меню и проверьте переходы.","Підпишіть посилання меню й перевірте переходи."][$i],
   'B10'=>["Check topic depth beyond word count.","Проверьте полноту ответа независимо от объёма.","Перевірте повноту відповіді незалежно від обсягу."][$i],
   'G16'=>["Check cited titles and source links.","Проверьте названия и ссылки на источники.","Перевірте назви й посилання на джерела."][$i],
   'G18'=>["Verify dates and the order of edits.","Сверьте даты и порядок правок.","Звірте дати й порядок змін."][$i],
   'G27'=>["Give images text alternatives and label controls.","Добавьте описания изображений и подписи полей.","Додайте описи зображень і підписи полів."][$i],
   'H16'=>["Name actions and test keyboard access.","Подпишите кнопки и проверьте доступ с клавиатуры.","Підпишіть кнопки й перевірте доступ із клавіатури."][$i],
   'I05'=>["Test controls with a screen reader.","Проверьте элементы управления экранным диктором.","Перевірте елементи керування читачем екрана."][$i],
   'H10'=>["Check the contact link name, visibility and keyboard access.","Проверьте подпись и видимость ссылки на контакты и доступ с клавиатуры.","Перевірте підпис і видимість контактного посилання та доступ із клавіатури."][$i],
   'B05'=>["Compare the supplied phrase with the page topic. Use it naturally if relevant.","Сверьте заданную фразу с темой страницы. Добавляйте её только по смыслу.","Звірте задану фразу з темою сторінки. Додавайте її лише за змістом."][$i],
   'B12'=>["Review title and H1 first. Avoid forcing repetitions into descriptions and paragraphs.","Сначала проверьте title и H1. Избегайте лишних повторов в описании и абзацах.","Спершу перевірте title і H1. Уникайте зайвих повторів в описі й абзацах."][$i],
   'C07'=>["Verify head stylesheets and synchronous scripts in a browser trace before deferring noncritical resources.","До переноса некритичных ресурсов проверьте стили и синхронные скрипты в head по записи браузера.","До перенесення некритичних ресурсів перевірте стилі й синхронні скрипти в head за записом браузера."][$i],
   'C08'=>["Check repeated stylesheet addresses and media conditions before merging CSS.","Перед объединением CSS проверьте повторные адреса стилей и условия media.","Перед об’єднанням CSS перевірте повторні адреси стилів та умови media."][$i],
   'C09'=>["Check duplicate script URLs and execution order before using async or defer.","Проверьте повторы адресов скриптов и порядок исполнения перед применением async или defer.","Перевірте повтори адрес скриптів і порядок виконання перед застосуванням async або defer."][$i],
   'name_C16'=>["HTML, CSS and JS payload","Объём HTML, CSS и JS","Обсяг HTML, CSS і JS"][$i],
   'name_C20'=>["Network requests","Сетевые запросы","Мережеві запити"][$i],
   'C16'=>["Compare encoded body bytes in two logs with identical cache settings. Exclude headers and other files.","Сравните байты тел ответов до распаковки в двух журналах с одинаковым режимом кеша. Заголовки и прочие файлы исключены.","Порівняйте байти тіл відповідей до розпакування у двох журналах з однаковим режимом кешу. Заголовки й інші файли виключено."][$i],
   'C20'=>["Check failed requests and repeats in the supplied log. Include one row per request, including retries.","Проверьте ошибки и повторы в переданном журнале. Укажите каждый запрос отдельной строкой, включая повторные попытки.","Перевірте помилки й повтори в наданому журналі. Укажіть кожний запит окремим рядком, включно з повторами."][$i],
   'C11'=>["Check WebP and AVIF candidates and fallbacks. Verify actual image types separately.","Проверьте варианты WebP и AVIF и запасной формат. Сверьте фактический тип файлов отдельно.","Перевірте варіанти WebP і AVIF та запасний формат. Звірте фактичний тип файлів окремо."][$i],
   'C12'=>["Use lazy loading below the fold. Check the main image in a browser before changing it.","Откладывайте загрузку изображений ниже первого экрана. Перед изменением проверьте главное изображение в браузере.","Відкладайте завантаження зображень нижче першого екрана. Перед зміною перевірте головне зображення в браузері."][$i],
   'C19'=>["Review script hosts including subdomains. Check unresolved addresses and remove unnecessary dependencies.","Проверьте хосты скриптов, включая поддомены. Исправьте неверные адреса и удалите ненужные зависимости.","Перевірте хости скриптів, зокрема піддомени. Виправте хибні адреси та видаліть зайві залежності."][$i],
   'D07'=>["Verify that the contact link opens a working contact channel.","Убедитесь, что ссылка на контакты открывает действующий канал связи.","Переконайтеся, що посилання на контакти відкриває дієвий канал зв’язку."][$i],
   'D08'=>["Add a clear privacy link and verify its destination and policy text.","Разместите понятную ссылку на политику конфиденциальности и проверьте адрес и текст документа.","Додайте зрозуміле посилання на політику конфіденційності та перевірте адресу й текст документа."][$i],
   'D09'=>["Link to the terms of service and check that the current version opens.","Добавьте ссылку на условия использования и проверьте, что открывается актуальная версия.","Додайте посилання на умови використання й перевірте, що відкривається актуальна версія."][$i],
   'A02'=>['Compare HTTP status, crawl rules, indexing directives and the canonical URL before allowing indexing.','Сверьте ответ сервера, правила обхода, запреты индексации и канонический адрес с назначением страницы.','Звірте відповідь сервера, правила обходу, заборони індексації й канонічну адресу з призначенням сторінки.'][$i],
   'A20'=>['If a missing page returns 200, restore its content or return 404 or 410. Check the title and H1 first.','Проверьте заголовок и H1. Если отсутствующая страница отвечает 200, восстановите содержимое либо верните 404 или 410.','Перевірте заголовок і H1. Якщо відсутня сторінка відповідає 200, відновіть вміст або поверніть 404 чи 410.'][$i],
   'A29'=>['Check HTTPS on the page, loaded resources and form destinations. Retest after replacing HTTP addresses.','Проверьте HTTPS страницы, ресурсов и адресов отправки форм. После замены HTTP повторите проверку.','Перевірте HTTPS сторінки, ресурсів і адрес надсилання форм. Після заміни HTTP повторіть перевірку.'][$i],
   'A34'=>['Compare the original HTML with the desktop DOM. Check unexpected changes in headings, links and indexing rules.','Сравните исходный HTML со страницей на компьютере. Проверьте изменения заголовков, ссылок и правил индексации.','Порівняйте вихідний HTML зі сторінкою на комп’ютері. Перевірте зміни заголовків, посилань і правил індексації.'][$i],
   'A15'=>['Compare the same page with JavaScript on and off. Keep essential content and links available.','Сравните страницу с JavaScript и без него. Проверьте доступность ключевого текста и ссылок.','Порівняйте сторінку з JavaScript і без нього. Перевірте доступність ключового тексту й посилань.'][$i],
   'A16'=>['Check device width, overflow and mobile parity for essential text, links and metadata.','Проверьте ширину экрана, горизонтальную прокрутку, совпадение текста, ссылок и метаданных на телефоне.','Перевірте ширину екрана, горизонтальне прокручування, відповідність тексту, посилань і метаданих на телефоні.'][$i],
   'capture_limit'=>['Supplied snapshots only. Differences need review. Actual indexing and site security are unverified.','Проверены переданные снимки. Расхождения требуют оценки. Индексация в поиске и безопасность сайта не подтверждены.','Перевірено надані знімки. Розбіжності потребують оцінки. Індексацію в пошуку й безпеку сайту не підтверджено.'][$i],

   'name_A02'=>['Indexability','Индексируемость','Індексованість'][$i],
   'name_A17'=>['Googlebot access signals','Признаки доступности для Googlebot','Ознаки доступності для Googlebot'][$i],
   'name_A25'=>['HTTP response stability','Стабильность HTTP-ответов','Стабільність HTTP-відповідей'][$i],
   'A17'=>['Check Googlebot rules and supplied responses. Follow redirects to the final page. A user agent does not prove a real Google crawl.','Сверьте правила Googlebot и ответы сервера. Проверьте конечный адрес перенаправлений. Имя робота в запросе не подтверждает обход Google.','Звірте правила Googlebot і відповіді сервера. Перевірте кінцеву адресу переспрямувань. Ім’я робота в запиті не підтверджує обхід Google.'][$i],
   'A25'=>['Compare at least two requests. Review status changes, timeouts and server errors separately. A constant code can still be an error.','Сравните не менее двух запросов. Проверьте смены статуса, тайм-ауты и ошибки сервера отдельно. Постоянный код тоже может быть ошибкой.','Порівняйте щонайменше два запити. Перевірте зміни статусу, тайм-аути й помилки сервера окремо. Сталий код також може бути помилкою.'][$i],
   'name_A15'=>['JavaScript rendering','Отображение с JavaScript','Відображення з JavaScript'][$i],
   'name_A16'=>['Mobile rendering','Мобильная версия','Мобільна версія'][$i],
   'name_A20'=>['Soft 404','Признаки ложного ответа 404','Ознаки хибної відповіді 404'][$i],
   'name_A29'=>['Secure page resources','Безопасность ресурсов страницы','Безпека ресурсів сторінки'][$i],
   'name_A34'=>['Source and rendered page','Исходная и отрисованная страница','Вихідна й відображена сторінка'][$i],

  'A24'=>['Fix JSON-LD syntax and profile fields. Match names to page text and retest.','Исправьте синтаксис и поля JSON-LD. Сверьте названия с текстом и повторите проверку.','Виправте синтаксис та поля JSON-LD. Звірте назви з текстом і повторіть перевірку.'][$i],
  'L15'=>['Check expected types and fill the listed fields on each matching node.','Сверьте ожидаемые типы и заполните указанные поля каждого объекта.','Звірте очікувані типи й заповніть указані поля кожного об’єкта.'][$i],
  'store_limit'=>['Supplied HTML and optional comparison data only. No live store, feeds or sales verified.','Использованы HTML и переданные данные для сравнения. Магазин, фиды и продажи онлайн не проверялись.','Використано HTML і надані дані для порівняння. Магазин, фіди та продажі онлайн не перевірялися.'][$i],
  'M01'=>['Include the product name in one title and one H1.','Добавьте название товара в единственные title и H1.','Додайте назву товару в єдині title і H1.'][$i],
  'M02'=>['Show the product description on the page. Avoid copying the name.','Покажите описание товара на странице. Не дублируйте название.','Покажіть опис товару на сторінці. Не дублюйте назву.'][$i],
  'M03'=>['Check each additionalProperty name and value.','Проверьте название и значение каждой характеристики additionalProperty.','Перевірте назву й значення кожної характеристики additionalProperty.'][$i],
  'M04'=>['Check the Schema.org availability value on each offer.','Сверьте доступность каждого предложения со словарём Schema.org.','Звірте доступність кожної пропозиції зі словником Schema.org.'][$i],
  'M05'=>['Keep a nonnegative price and three uppercase currency letters together on each offer.','Для каждого предложения укажите неотрицательную цену и три заглавные буквы валюты.','Для кожної пропозиції вкажіть невід’ємну ціну й три великі літери валюти.'][$i],
  'M06'=>['Match each absolute product image URL to an image with alternative text.','Сверьте каждый полный адрес фото с изображением и его текстовым описанием.','Звірте кожну повну адресу фото із зображенням та його текстовим описом.'][$i],
  'M07'=>['Check the author and body of each product review.','Проверьте автора и текст каждого отзыва о товаре.','Перевірте автора й текст кожного відгуку про товар.'][$i],
  'M08'=>['Match the category to title and H1. Check links against ItemList.','Сверьте категорию с title и H1, а ссылки со списком ItemList.','Звірте категорію з title та H1, а посилання зі списком ItemList.'][$i],
  'M09'=>['Compare the filtered page canonical with the planned URL.','Сравните канонический адрес страницы фильтра с плановым.','Порівняйте канонічну адресу сторінки фільтра із запланованою.'][$i],
  'M10'=>['Check the variant axis and unique SKU of at least two variants.','Проверьте признак различия и уникальность артикулов минимум двух вариантов.','Перевірте ознаку відмінності й унікальність артикулів щонайменше двох варіантів.'][$i],
  'M11'=>['Match a single SKU offer to the supplied feed price and currency.','Сверьте цену и валюту единственного предложения артикула с выгрузкой.','Звірте ціну й валюту єдиної пропозиції артикула з вивантаженням.'][$i],
  'M12'=>['For registration, check email, submit and one receipt after retry.','Для регистрации проверьте почту, отправку и единственную заявку после повтора.','Для реєстрації перевірте пошту, надсилання й одну заявку після повтору.'][$i],
  'M13'=>['Check quote submission, SKU, quantity and duplicate receipts.','Проверьте отправку запроса цены, артикул, количество и дубли.','Перевірте надсилання запиту ціни, артикул, кількість і дублікати.'][$i],
  'M14'=>['Check the lead form, rejected attempt, delivery and retry for duplicates.','Проверьте форму, отказ, получение заявки и повторы без дублей.','Перевірте форму, відмову, отримання заявки й повтори без дублів.'][$i],
  'M15'=>['Check the shipping country, rate and currency against each offer.','Проверьте страну, стоимость и валюту доставки для каждого предложения.','Перевірте країну, вартість і валюту доставки для кожної пропозиції.'][$i],
  'M16'=>['Check return policy and warranty URLs on each offer.','Проверьте адреса условий возврата и гарантии в каждом предложении.','Перевірте адреси умов повернення й гарантії в кожній пропозиції.'][$i],
  'M17'=>['Compare seller names and email across the page, contacts and terms.','Сверьте название и почту продавца в карточке, контактах и условиях.','Звірте назву й пошту продавця в картці, контактах та умовах.'][$i],
  'M18'=>['Compare the availability of one SKU offer to the supplied stock record.','Сверьте доступность одного предложения артикула с данными склада.','Звірте доступність однієї пропозиції артикула з даними складу.'][$i],
  'M19'=>['Check accessory and model codes against the manufacturer list. Verify unknown pairs separately.','Сверьте артикулы аксессуара и модели с таблицей производителя. Отдельно проверьте неизвестные пары.','Звірте артикули аксесуара й моделі з таблицею виробника. Окремо перевірте невідомі пари.'][$i],
  'M20'=>['Check the catalog link, page responses and product SKU.','Сверьте ссылку каталога, ответы страниц и артикул карточки.','Звірте посилання каталогу, відповіді сторінок та артикул картки.'][$i],
  'M21'=>['Check the checkout link, response and selected SKU.','Проверьте ссылку оформления, ответ и сохранение артикула.','Перевірте посилання оформлення, відповідь і збереження артикула.'][$i],
  'M22'=>['Compare views, carts, checkouts and purchases for one cohort. Investigate losses.','Сверьте просмотры, корзины, оформления и покупки одной группы. Изучите потери.','Звірте перегляди, кошики, оформлення й покупки однієї групи. Дослідіть втрати.'][$i],

   'schema_limit'=>['Local JSON-LD field checks only. Rich results and factual accuracy are unverified.','Проверены поля JSON-LD. Достоверность и расширенная выдача не подтверждены.','Перевірено поля JSON-LD. Достовірність і розширену видачу не підтверджено.'][$i],
   'A22'=>['Compare the main hreflang set and each self link with the supplied absolute URLs.','Сверьте hreflang основной страницы и ссылки версий на себя с заданными абсолютными URL.','Звірте hreflang основної сторінки й посилання версій на себе із заданими абсолютними URL.'][$i],
   'N10'=>['Check return links from every translation to the other languages. Supply missing HTML.','Проверьте обратные ссылки каждого перевода на остальные языки. Добавьте недостающий HTML.','Перевірте зворотні посилання кожного перекладу на решту мов. Додайте відсутній HTML.'][$i],
   'A31'=>['Check that the primary page declares one canonical matching its intended URL.','Сверьте единственный canonical основной страницы с её ожидаемым URL.','Звірте єдиний canonical основної сторінки з її очікуваним URL.'][$i],
   'N15'=>['Check that each localized page points to its own intended canonical URL.','Сверьте canonical каждого перевода с ожидаемым адресом этой версии.','Звірте canonical кожного перекладу з очікуваною адресою цієї версії.'][$i],
   'E03'=>['Check the ordered trail. Link each parent once and mark only the final item as the current page.','Сверьте путь. Дайте по одной ссылке на каждого родителя и отметьте текущей только последнюю страницу.','Звірте шлях. Дайте по одному посиланню на кожного предка й позначте поточною лише останню сторінку.'][$i],
   'E04'=>['Check nested menu lists for unnamed or repeated internal links and paths back to a parent.','Проверьте вложенные меню на пустые подписи, повторы внутренних ссылок и возвраты к родителю.','Перевірте вкладені меню на порожні підписи, повтори внутрішніх посилань і повернення до предка.'][$i],
   'E17'=>['Compare each prev or next declaration with a labelled page link. Check duplicate and self links.','Сверьте prev и next со ссылками на странице. Проверьте подписи, дубли и ссылки на саму страницу.','Звірте prev і next з посиланнями на сторінці. Перевірте підписи, дублікати й посилання на саму сторінку.'][$i],
   'limit'=>['Supplied HTML only. No rendering or requests. Target titles and link budgets are user inputs. No ranking impact inferred.',
    'Проверен переданный HTML без загрузки страниц и отрисовки. Заголовки целей и лимит задаёт пользователь. Влияние на позиции не измерено.',
    'Перевірено наданий HTML без завантаження сторінок і відтворення. Заголовки цілей і ліміт задає користувач. Вплив на позиції не виміряно.'][$i],
   'B14'=>['Describe informative images. Use empty alt for decoration. Check the purpose of each empty description.',
    'Опишите информативные изображения. Для декоративных используйте пустой alt. Проверьте назначение каждого изображения с пустым описанием.',
    'Опишіть інформативні зображення. Для декоративних використовуйте порожній alt. Перевірте призначення кожного зображення з порожнім описом.'][$i],
   'B15'=>['Review generic image names. Keep generated asset hashes when required by the delivery system.',
    'Проверьте шаблонные имена изображений. Сохраните хеши файлов, если они нужны системе доставки.',
    'Перевірте шаблонні назви зображень. Збережіть хеші файлів, якщо вони потрібні системі доставки.'][$i],
   'B16'=>['Review empty and generic link text. Make the destination clear from the text or image alt.',
    'Проверьте пустые и общие подписи ссылок. Уточните назначение ссылки в тексте или alt изображения.',
    'Перевірте порожні й загальні підписи посилань. Уточніть призначення в тексті або alt зображення.'][$i],
   'B17'=>['Check external references against the original sources. Counts do not establish reliability or availability.',
    'Сверьте внешние ссылки с первоисточниками. Число ссылок не подтверждает достоверность и доступность.',
    'Звірте зовнішні посилання з першоджерелами. Кількість посилань не підтверджує достовірність і доступність.'][$i],
   'E02'=>['Check the supplied topic map. Link disconnected pages from the hub through pages of the same topic.','Сверьте карту тем. Добавьте пути от центра к недостижимым страницам внутри каждой темы.','Звірте карту тем. Додайте шляхи від центру до недосяжних сторінок у межах кожної теми.'][$i],
   'E05'=>['Declare one hub per topic and check direct links to all member pages.','Назначьте один центр темы и проверьте прямые ссылки на все страницы этой темы.','Визначте один центр теми й перевірте прямі посилання на всі сторінки цієї теми.'][$i],
   'E09'=>['Supply the linked page titles. Check flagged labels or supply approved labels per target. Word overlap alone cannot establish relevance.',
    'Передайте заголовки целевых страниц. Проверьте отмеченные подписи или задайте допустимые варианты для каждой цели. Совпадение слов не доказывает смысловую связь.',
    'Надайте заголовки цільових сторінок. Перевірте позначені підписи або задайте допустимі варіанти для кожної цілі. Збіг слів не доводить змістовий зв’язок.'][$i],
   'E11'=>['Check missing priority links against the landing list in input order, starting at 1. Add only useful paths.','Сверьте пропуски со списком целей по порядку с 1. Добавьте полезные переходы.','Звірте пропуски зі списком цілей за порядком від 1. Додайте корисні переходи.'][$i],
   'E13'=>['Compare one ordered navigation list with the expected category path. Verify the labels and their order.','Сверьте один нумерованный список навигации с путём категорий. Проверьте подписи и порядок.','Звірте один нумерований список навігації зі шляхом категорій. Перевірте підписи та порядок.'][$i],
   'E15'=>['Review unlinked phrases in main paragraphs. Numbers refer to the landing list starting at 1. Check intent before linking.','Проверьте фразы без ссылок в основных абзацах. Номера целей идут с 1. Перед добавлением ссылки проверьте смысл.','Перевірте фрази без посилань в основних абзацах. Номери цілей починаються з 1. Перед додаванням посилання перевірте зміст.'][$i],
   'B19'=>['Check expandable questions ending in a question mark. Add missing answers and verify accuracy manually.','Проверьте раскрывающиеся вопросы с вопросительным знаком. Добавьте пропущенные ответы и сверьте факты.','Перевірте розгортні питання зі знаком питання. Додайте пропущені відповіді й звірте факти.'][$i],
   'B22'=>['Review long passages against your word limit. Punctuation splits are approximate. Length alone does not measure comprehension.','Проверьте длинные фразы по своему лимиту слов. Деление по пунктуации приблизительное. Длина не определяет понятность.','Перевірте довгі фрази за своїм лімітом слів. Поділ за пунктуацією приблизний. Довжина не визначає зрозумілість.'][$i],
   'B25'=>['Check missing H2 or H3 labels against the section list starting at 1. Verify the actual content before adding a section.','Сверьте пропущенные H2 или H3 со списком разделов с 1. Перед добавлением проверьте содержание.','Звірте пропущені H2 або H3 зі списком розділів від 1. Перед додаванням перевірте зміст.'][$i],
   'E14'=>['Review links in paragraphs within main or article outside navigation. Check whether each one helps readers.',
    'Проверьте ссылки в абзацах main или article вне навигации. Убедитесь, что каждая помогает читателю.',
    'Перевірте посилання в абзацах main або article поза навігацією. Переконайтеся, що кожне допомагає читачеві.'][$i],
   'E16'=>['Set a page-specific limit. Review repeated destinations before removing links. No universal SEO limit applies.',
    'Задайте лимит для страницы. Перед удалением ссылок проверьте повторные переходы к одному адресу. Универсального SEO-лимита нет.',
    'Задайте ліміт для сторінки. Перед видаленням посилань перевірте повторні переходи до однієї адреси. Універсального SEO-ліміту немає.'][$i]
  ];
 }
}
