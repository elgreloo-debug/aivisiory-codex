<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/LabFactorEvidence.php';
require_once __DIR__.'/PageElements.php';
require_once __DIR__.'/GraphAdvice.php';
require_once __DIR__.'/CrawlCaptureText.php';
require_once __DIR__.'/ResponseChain.php';
require_once __DIR__.'/MetadataFactorPresentation.php';
require_once __DIR__.'/HtmlSnapshotText.php';
require_once __DIR__.'/UrlFactorText.php';
require_once __DIR__.'/RobotsCaptureText.php';
/** Translate the rendered explanation; keep stored evidence and technical limits intact. */
final class FactorPresentation {
 public static function dictionary(string $lang):array {
  $lang=$lang==='ua'?'uk':$lang;if(!in_array($lang,['en','ru','uk'],true))$lang='en';
  static $data=null;$data??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/factor_display_20261103.json'),true,512,JSON_THROW_ON_ERROR);
  $limits=[];foreach($data['limitations'] as $id=>$translations)$limits[$id]=$translations[$lang];
  $recommendations=match($lang){
   'ru'=>['NOT_MEASURED'=>'Соберите и проверьте недостающие данные. Повторите анализ в сопоставимом охвате и с той же версией методики.','NEEDS_REVIEW'=>'Проверьте наблюдение и его применимость, прежде чем менять страницу. После подтверждённого исправления повторите сопоставимый анализ.','OBSERVED'=>'Проверьте контекст и достаточность предоставленных данных. Одного наблюдения недостаточно для вывода о качестве или результате.'],
   'uk'=>['NOT_MEASURED'=>'Зберіть і перевірте відсутні дані. Повторіть аналіз у порівнюваному охопленні та з тією самою версією методики.','NEEDS_REVIEW'=>'Перевірте спостереження та його застосовність, перш ніж змінювати сторінку. Після підтвердженого виправлення повторіть порівнюваний аналіз.','OBSERVED'=>'Перевірте контекст і достатність наданих даних. Одного спостереження недостатньо для висновку про якість або результат.'],
   default=>['NOT_MEASURED'=>'Collect and validate missing evidence. Reanalyze with comparable scope and the same method version.','NEEDS_REVIEW'=>'Review the observation and its applicability before changing the page. After a confirmed fix, repeat a comparable analysis.','OBSERVED'=>'Review context and sufficiency of the supplied evidence. One observation does not establish quality or an outcome.']};
  $states=match($lang){'ru'=>['OBSERVED'=>'Наблюдение','NEEDS_REVIEW'=>'Нужна проверка','NOT_MEASURED'=>'Не измерено'],'uk'=>['OBSERVED'=>'Спостереження','NEEDS_REVIEW'=>'Потрібна перевірка','NOT_MEASURED'=>'Не виміряно'],default=>['OBSERVED'=>'Observed','NEEDS_REVIEW'=>'Needs review','NOT_MEASURED'=>'Not measured']};
  static $schema=null;$schema??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/schema_factor_display_20261104.json'),true,512,JSON_THROW_ON_ERROR);
  static $html=null;$html??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/html_factor_display_20261105.json'),true,512,JSON_THROW_ON_ERROR);
  static $graph=null;$graph??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/site_graph_display_20261105.json'),true,512,JSON_THROW_ON_ERROR);$graphLimits=[];foreach($graph as $id=>$locales)$graphLimits[$id]=$locales[$lang];
  static $dates=null;$dates??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/modified_date_display_20261110.json'),true,32,JSON_THROW_ON_ERROR);
  static $inventory=null,$http=null;
  $inventory??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/url_inventory_display_20261106.json'),true,32,JSON_THROW_ON_ERROR);
  $http??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/link_response_factor_display_20261109.json'),true,32,JSON_THROW_ON_ERROR);
  $overlap=match($lang){
   'ru'=>[
    'hint'=>'Для A30 добавьте content_text в объект каждой сравниваемой страницы. До 32 текстов по 8192 байта UTF-8. Нужно минимум 20 слов и 10 разных троек слов.',
    'limit'=>'Сравниваются только пригодные тексты. Лексическое сходство по Жаккару для троек слов не доказывает совпадение смысла.',
    'unknown'=>'Недостаточно текстов для сравнения. Передайте минимум два пригодных текста.',
    'result'=>'Сравнено пар: {pairs}. Сходство от 80%: {hits}.',
    'review'=>'Сверьте совпавшие фрагменты и общие шаблоны перед объединением страниц. Повторите сравнение после правок.',
    'clear'=>'Проверьте полноту выборки перед выводами о других страницах.'],
   'uk'=>[
    'hint'=>'Для A30 додайте content_text до об’єкта кожної порівнюваної сторінки. До 32 текстів по 8192 байти UTF-8. Потрібно щонайменше 20 слів і 10 різних трійок слів.',
    'limit'=>'Порівнюються лише придатні тексти. Лексична схожість за Жаккаром для трійок слів не доводить збігу змісту.',
    'unknown'=>'Недостатньо текстів для порівняння. Надайте щонайменше два придатні тексти.',
    'result'=>'Порівняно пар: {pairs}. Схожість від 80%: {hits}.',
    'review'=>'Звірте збіги та спільні шаблони перед об’єднанням сторінок. Повторіть порівняння після змін.',
    'clear'=>'Перевірте повноту вибірки перед висновками щодо інших сторінок.'],
   default=>[
    'hint'=>'For A30 add content_text to each page to compare. Up to 32 texts of 8192 UTF-8 bytes each. Include at least 20 words and 10 distinct word triples.',
    'limit'=>'Only eligible texts are compared. Jaccard similarity of word triples does not prove semantic equivalence.',
    'unknown'=>'Insufficient text for comparison. Supply at least two eligible texts.',
    'result'=>'Pairs compared: {pairs}. Similarity of 80% or higher: {hits}.',
    'review'=>'Check matching passages and common templates before merging pages. Repeat the comparison after editing.',
    'clear'=>'Check sample coverage before drawing conclusions about other pages.']
  };
  return ['lab'=>LabFactorEvidence::labels($lang),'elementLabels'=>PageElements::labels($lang),'elements'=>PageElements::texts($lang),'inventory'=>$inventory[$lang],'httpLinks'=>$http[$lang],'overlap'=>$overlap,'robotsCapture'=>RobotsCaptureText::dictionary($lang),'address'=>UrlFactorText::dictionary($lang),'html_modified_dates'=>$dates[$lang],'site_graph'=>['advice'=>GraphAdvice::dictionary($lang),'limitations'=>$graphLimits,'recommendations'=>$recommendations],'html_local'=>$html[$lang],'html_schema'=>$schema[$lang],'limitations'=>$limits,'recommendations'=>$recommendations,'states'=>$states,'html_metadata'=>MetadataFactorPresentation::dictionary($lang)];
 }
 public static function check(array $check,string $lang):array {
  if(($check['evidence']['measurement_version']??null)===PageElements::VERSION){
   $d=self::dictionary($lang);
   $check['recommendation']=$d['elements'][$check['code']];
   $check['limitation']=$d['elements'][isset($check['evidence']['review_version'])&&str_starts_with($check['code'],'M')?'store_limit':(str_starts_with($check['code'],'L')||$check['code']==='A24'?'schema_limit':'limit')];
   if(!empty($check['evidence']['required_outside_forms']))$check['limitation']=$d['elements']['outside_limit'];
   if(isset($check['evidence']['capture_sha256']))$check['limitation']=$d['elements']['capture_limit'];
   $check['display_status']=$d['states'][$check['status']];
   return $check;
  }
  if(($check['evidence']['measurement_version']??null)===ResponseChain::VERSION)return ResponseChain::display($check,$lang);
  if(($check['evidence']['measurement_version']??null)==='crawl-factor-evidence-20261218')return CrawlCaptureText::apply($check,$lang);
  if(($check['source']??null)==='USER_SUPPLIED_HTTP_CAPTURE'&&isset($check['evidence']['header_directives'])
     &&in_array($check['code']??null,['HTTP_ROBOTS','HTTP_META_CONFLICT'],true)){
   $text=RobotsCaptureText::dictionary($lang);
   $row=$text[$check['code']];
   $check['observed_at']=$check['evidence']['observed_at'];
   $check['recommendation']=$row[$check['status']];
   $check['limitation']=$text['limit'];
   $check['code']=$row['title'];
   return $check;
  }
  if(($check['code']??null)==='HTTP_STATUS'&&($check['source']??null)==='USER_SUPPLIED_HTTP_CAPTURE'
     &&in_array('A01',$check['factors']??[],true)&&is_int($check['evidence']['status']??null)){
   $status=$check['evidence']['status'];
   $check['observed_at']=$check['evidence']['observed_at']??null;
   $check['code']='A01 · HTTP '.$status;
   $check['display_status']=match($lang){
    'ru'=>$status>=200&&$status<300?'Успешный ответ':'Требует проверки',
    'uk','ua'=>$status>=200&&$status<300?'Успішна відповідь':'Потребує перевірки',
    default=>$status>=200&&$status<300?'Successful response':'Needs review'
   };
   [$limit,$ok,$review]=match($lang){
    'ru'=>['Один предоставленный ответ. Текущий статус и индексация не подтверждены.','Проверьте, что ответ соответствует назначению страницы.','Проверьте адрес и доступность страницы, затем повторите запрос.'],
    'uk','ua'=>['Одна надана відповідь. Поточний статус та індексацію не підтверджено.','Переконайтеся, що відповідь відповідає призначенню сторінки.','Перевірте адресу й доступність сторінки, потім повторіть запит.'],
    default=>['One supplied response. Current status and indexing are unverified.','Confirm the response matches the intended page.','Check the URL and page availability, then repeat the request.']
   };
   $check['limitation']=$limit;
   $check['recommendation']=$status>=200&&$status<300?$ok:$review;
   return $check;
  }
  if(($check['code']??null)==='D18'&&($check['source']??null)==='HTML_ONLY'&&($check['evidence']['measurement_version']??null)==='modified-dates-20261110'&&in_array($check['status']??null,['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true)){
   static $dates=null;$dates??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/modified_date_display_20261110.json'),true,32,JSON_THROW_ON_ERROR);$locale=$lang==='ua'?'uk':(in_array($lang,['en','ru','uk'],true)?$lang:'en');$check['limitation']=$dates[$locale]['limitation'];$check['recommendation']=$dates[$locale][$check['status']];$check['display_status']=self::dictionary($locale)['states'][$check['status']];return $check;
  }

  if(in_array($check['code']??null,['A21','E08'],true)&&($check['source']??null)==='USER_IMPORTED_DATA'&&($check['evidence']['measurement_version']??null)==='link-response-factors-20261109'&&in_array($check['status']??null,['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true)){
   static $links=null;$links??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/link_response_factor_display_20261109.json'),true,32,JSON_THROW_ON_ERROR);$locale=$lang==='ua'?'uk':(in_array($lang,['en','ru','uk'],true)?$lang:'en');$check['limitation']=$links[$locale]['limitation'];$check['recommendation']=$links[$locale][$check['status']];$check['display_status']=self::dictionary($locale)['states'][$check['status']];return $check;
  }

  if(($check['code']??null)==='A14'&&($check['source']??null)==='USER_IMPORTED_DATA'&&($check['evidence']['measurement_version']??null)==='url-inventory-20261106'&&in_array($check['status']??null,['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true)){static $inventory=null;$inventory??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/url_inventory_display_20261106.json'),true,32,JSON_THROW_ON_ERROR);$locale=$lang==='ua'?'uk':(in_array($lang,['en','ru','uk'],true)?$lang:'en');$check['limitation']=$inventory[$locale]['limitation'];$check['recommendation']=$inventory[$locale][$check['status']];$check['display_status']=self::dictionary($locale)['states'][$check['status']];return $check;}

  if(($check['source']??null)==='HTML_ONLY'&&($check['evidence']['measurement_version']??null)==='declaration-factors-20261106'&&in_array($check['code']??null,['A31','A35'],true)&&in_array($check['status']??null,['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true)){static $declarations=null;$declarations??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/declaration_factor_display_20261106.json'),true,32,JSON_THROW_ON_ERROR);$locale=$lang==='ua'?'uk':(in_array($lang,['en','ru','uk'],true)?$lang:'en');$words=$declarations[$locale][$check['code']];$check['limitation']=$words['limitation'];$check['recommendation']=$words[$check['status']];$check['display_status']=self::dictionary($locale)['states'][$check['status']];return $check;}

  if(($check['source']??null)==='HTML_ONLY'&&in_array($check['code']??'', ['B01','B02','B03','B04'],true)&&in_array($check['status']??'', ['OBSERVED','NEEDS_REVIEW','NOT_MEASURED'],true)){
   $dictionary=self::dictionary($lang);$key=MetadataFactorPresentation::key($check['code'],$check['status'],$check['evidence']??[]);$check['limitation']=$dictionary['html_metadata']['limitations'][$check['code']];$check['recommendation']=$dictionary['html_metadata']['recommendations'][$key];$check['display_status']=$dictionary['states'][$check['status']];return $check;
  }
  if(($check['source']??null)==='HTML_ONLY'){
   $dictionary=self::dictionary($lang);$id=$check['code']??'';$status=$check['status']??'';
   if(isset($dictionary['address'][$id],$dictionary['states'][$status])){
    $text=$dictionary['address'][$id];
    $key=$id==='A13'&&$status==='OBSERVED'&&($check['evidence']['has_query']??null)===true?'query':$status;
    $check['limitation']=$text['limitation'];
    $check['recommendation']=$text[$key];
    $check['display_status']=$dictionary['states'][$status];
    return $check;
   }
   if(isset($dictionary["states"][$status])&&HtmlSnapshotText::supports($id))return HtmlSnapshotText::translate($check,$lang,$dictionary);
   $texts=isset($dictionary['html_local']['limitations'][$id])?$dictionary['html_local']:$dictionary['html_schema'];
   if(isset($texts['limitations'][$id],$dictionary['states'][$status])){
    $key=($check['recommendation_type']??null)==='REVIEW_APPLICABILITY'?'REVIEW_APPLICABILITY':$status;
    if($id==='M06'&&$status==='NEEDS_REVIEW'&&($check['recommendation_type']??null)==='EVIDENCE_BASED_REVIEW')$key='M06_MISSING_IMAGE';
    $check['limitation']=$texts['limitations'][$id];$check['recommendation']=$texts['recommendations'][$key];$check['display_status']=$dictionary['states'][$status];
   }
   return $check;
  }
  if(($check['source']??null)!=='USER_IMPORTED_DATA')return $check;
  $dictionary=self::dictionary($lang);$id=$check['code']??'';$status=$check['status']??'';
  $e=$check['evidence']??[];
  if(($e['measurement_version']??null)===LabFactorEvidence::VERSION&&isset($dictionary['lab'][$id])&&$status==='OBSERVED'
   &&is_string($e['metric']??null)&&is_numeric($e[$e['metric']]??null)){
   $lab=$dictionary['lab'];$metric=$e['metric'];
   $value=rtrim(rtrim(number_format($e[$metric],$metric==='cls'?6:2,'.',''),'0'),'.');
   $check['recommendation']=($metric==='response_ms'?$lab['response']:strtoupper(explode('_',$metric)[0])).' · '.$value.($metric==='cls'?'':' '.$lab['ms']).'. '.$lab[$id];
   $check['limitation']=$lab['limit'];
   $check['display_status']=$dictionary['states'][$status];
   return $check;
  }
  if(($check['evidence']['measurement_version']??null)==='site-graph-20261105'){
   static $graph=null;$graph??=json_decode(file_get_contents(dirname(__DIR__,2).'/config/site_graph_display_20261105.json'),true,512,JSON_THROW_ON_ERROR);
   $locale=$lang==='ua'?'uk':$lang;if(!in_array($locale,['en','ru','uk'],true))$locale='en';
   if($id==='A30'&&($check['evidence']['overlap_method']??null)==='Jaccard/3/v1'){
    $e=$check['evidence'];$t=$dictionary['overlap'];
    $advice=$e['pairs_compared']===0?$t['unknown']:strtr($t['result'],['{pairs}'=>$e['pairs_compared'],'{hits}'=>$e['similar_pairs']]);
    $check['recommendation']=$advice.' '.$t[$status==='NEEDS_REVIEW'?'review':'clear'];
    $check['limitation']=$graph[$id][$locale].' '.$t['limit'];
    $check['display_status']=$dictionary['states'][$status];
    return $check;
   }
   if(isset($graph[$id][$locale],$dictionary['states'][$status])){$check['limitation']=$graph[$id][$locale];$check['recommendation']=$dictionary['site_graph']['advice'][$id][$status]??$dictionary['recommendations'][$status];$check['display_status']=$dictionary['states'][$status];}return $check;
  }
  if(!isset($dictionary['limitations'][$id],$dictionary['states'][$status]))return $check;
  $check['limitation']=$dictionary['limitations'][$id];$check['recommendation']=$dictionary['recommendations'][$status];$check['display_status']=$dictionary['states'][$status];
  return $check;
 }
}
