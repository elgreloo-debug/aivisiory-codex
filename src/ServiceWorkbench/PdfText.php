<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/MetricText.php';
require_once __DIR__.'/PdfEvidenceLabels.php';
require_once __DIR__."/../Audit/SchemaAudit.php";
require_once __DIR__."/../Audit/RuleBook.php";
/** Human-readable summaries; full immutable evidence remains in the report/export. */
final class PdfText {
 // Translate known system fields only. Imported queries, snippets and unknown methods stay verbatim.
 public static function field(string $key,string $value,string $lang):string {
  if($key==="severity"&&in_array($value,["low","medium","high","critical"],true))return self::state($value,$lang);
  $i=match($lang){'ru'=>1,'ua','uk'=>2,default=>0};
  if($key==='priority'){
   $levels=['low'=>['low','низкий','низький'],'medium'=>['medium','средний','середній'],
            'high'=>['high','высокий','високий'],'critical'=>['critical','критический','критичний']];
   return $levels[$value][$i]??$value;
  }
  $labels=match($key){
   'classification'=>match($value){
    'AVAILABLE'=>['Available','Доступно','Доступно'],
    'NOT_FOUND'=>['Not found','Не найдено','Не знайдено'],
    'ACCESS_RESTRICTED'=>['Access restricted','Доступ ограничен','Доступ обмежено'],
    'RATE_LIMITED'=>['Request limit reached','Достигнут лимит запросов','Досягнуто ліміту запитів'],
    'SERVER_ERROR'=>['Server error','Ошибка сервера','Помилка сервера'],
    'REDIRECT_UNVERIFIED'=>['Redirect not followed','Перенаправление не проверено','Переспрямування не перевірено'],
    'HTTP_UNRESOLVED'=>['Inconclusive response','Неоднозначный ответ','Неоднозначна відповідь'],default=>null},
   'dimension'=>match($value){
    'url'=>['URL','URL','URL'],'country'=>['Country','Страна','Країна'],
    'query'=>['Query','Запрос','Запит'],'device'=>['Device','Устройство','Пристрій'],default=>null},
   'method'=>match($value){
    'Exact token comparison against supplied visible page text; lexical evidence only.'=>[
     $value,'Проверены только точные совпадения слов в переданном видимом тексте страницы.',
     'Перевірено лише точні збіги слів у наданому видимому тексті сторінки.'],
    'USER_IMPORTED SERP snapshot; positions, titles, snippets and listed features are user-supplied, not fetched or independently verified; observations count supplied unique position-URL pairs; ranked_urls counts distinct normalized URLs; empty result is not evidence of universal absence'=>[
     'Imported positions, titles, snippets and features were not independently verified. Observations count unique position and URL pairs. URL totals count distinct normalized addresses. An empty sample does not establish absence from all results.',
     'Позиции, заголовки, описания и элементы выдачи взяты из импорта без независимой проверки. Наблюдения считают уникальные пары позиции и URL. Адреса подсчитаны после нормализации без повторов. Пустой снимок не доказывает отсутствие сайта во всей выдаче.',
     'Позиції, заголовки, описи й елементи видачі взято з імпорту без незалежної перевірки. Спостереження враховують унікальні пари позиції та URL. Адреси пораховано після нормалізації без повторів. Порожній знімок не доводить відсутності сайту в усій видачі.'],
    'Set difference of supplied keyword evidence; gap_evidence counts distinct competitor pages only; no inferred demand, relevance or semantic completeness'=>[
     'Supplied keyword sets were compared. Only distinct competitor pages count as evidence of a gap. Demand, relevance and topic coverage were not assessed.',
     'Сопоставлены переданные наборы ключевых слов. Для каждого пробела учитываются только разные страницы конкурентов. Спрос, релевантность и полнота охвата темы не оценивались.',
     'Зіставлено надані набори ключових слів. Для кожної прогалини враховано лише різні сторінки конкурентів. Попит, релевантність і повноту охоплення теми не оцінювали.'],
    default=>null},
   'kind'=>$value==='lab'?['Lab measurement','Лабораторный замер','Лабораторний вимір']:($value==='field_samples'?['Field samples','Полевые замеры','Польові вимірювання']:null),
   'band'=>match($value){
    'poor'=>['Poor','Плохо','Погано'],'good'=>['Good','Хорошо','Добре'],
    'needs_improvement'=>['Needs improvement','Нужно улучшить','Потрібно поліпшити'],default=>null},
   'metric'=>match($value){
    'lighthouse_performance'=>['Lighthouse performance','Производительность Lighthouse','Продуктивність Lighthouse'],
    'lcp_ms'=>['LCP, ms','LCP, мс','LCP, мс'],'inp_ms'=>['INP, ms','INP, мс','INP, мс'],
    'clicks'=>['Clicks','Клики','Кліки'],default=>null},
   'operator'=>$value==='lt'?['Less than','Меньше','Менше']:null,
   default=>null
  };
  return $labels[$i]??$value;
 }
 public static function rankLines(array $rank,array $labels,string $lang):array {
  $fallback=match($lang){'ru'=>'Импорт без независимой проверки','uk','ua'=>'Імпорт без незалежної перевірки',default=>'Unverified import'};
  $lines=[$labels[0],$labels[1].': '.(($rank['source_label']??'')!==''?$rank['source_label']:$fallback)];
  foreach($rank['observations'] as $row){
   if(!is_array($row))continue;
   $url=$row['url']??'';
   $title=$row['title']??'';
   $features=is_array($row['features']??null)?implode(', ',$row['features']):'';
   $parts=array_filter([$title===$url?'':$title,$url,$row['snippet']??'',$features],static fn($part)=>trim($part)!=='');
   $lines[]=$labels[2].' '.($row['position']??'—').' — '.($parts?implode(' · ',$parts):'—');
  }
  if(isset($rank['method']))$lines[]=self::field('method',$rank['method'],$lang);
  return $lines;
 }
 public static function checkTitle(string $code,string $lang):string{
  static $known=null;
  $known??=array_fill_keys(\AIVisiory\Audit\RuleBook::codes(),true);
  if(!isset($known[$code]))return $code;
  if($code==='SCHEMA_SYNTAX')return match($lang){
   'ru'=>'Синтаксис структурированных данных',
   'uk','ua'=>'Синтаксис структурованих даних',
   default=>'Structured data syntax'
  };
  return \AIVisiory\Audit\RuleBook::rule($code,$lang)['title'];
 }
 public static function source(string $source,string $lang):string{
  $html=str_contains($source,'HTML');return match($lang){'ru'=>$html?'Предоставленный HTML; внешний источник не проверен':'Предоставленные данные; внешний источник не проверен','uk','ua'=>$html?'Наданий HTML; зовнішнє джерело не перевірено':'Надані дані; зовнішнє джерело не перевірено',default=>$html?'Supplied HTML; source not independently verified':'Supplied data; source not independently verified'};
 }
 public static function number(int|float $value,int $digits=2):string{return rtrim(rtrim(number_format($value,$digits,'.',''),'0'),'.');}
 public static function metric(string $key,array $metric,string $lang):string {
  $t=MetricText::labels($lang);$v=$metric['value'];if($v===null)return $t['missing'];
  if(in_array($key,['ctr','conversion_rate'],true)&&is_numeric($v))return self::number($v*100).'%';
  if($key==='position'&&is_numeric($v))return self::number($v).' '.($t['average_position']);
  return MetricText::value($metric,$t);
 }
 public static function state(string $value,string $lang):string {
  $extra=match($lang){
   'ru'=>['PASS'=>'Проверка пройдена','ISSUE'=>'Обнаружена проблема','NOT_APPLICABLE'=>'Неприменимо','SAMPLE_ONLY'=>'Только по выборке'],
   'uk','ua'=>['PASS'=>'Перевірку пройдено','ISSUE'=>'Виявлено проблему','NOT_APPLICABLE'=>'Не застосовується','SAMPLE_ONLY'=>'Лише за вибіркою'],
   default=>['PASS'=>'Passed','ISSUE'=>'Issue detected','NOT_APPLICABLE'=>'Not applicable','SAMPLE_ONLY'=>'Sample only']
  };
  if(isset($extra[$value]))return $extra[$value];
  $states=match($lang){'ru'=>['OBSERVED'=>'Наблюдение','NOT_MEASURED'=>'Не измерено','NEEDS_REVIEW'=>'Требует проверки','low'=>'низкая','medium'=>'средняя','high'=>'высокая','critical'=>'критическая'],'uk','ua'=>['OBSERVED'=>'Спостереження','NOT_MEASURED'=>'Не виміряно','NEEDS_REVIEW'=>'Потребує перевірки','low'=>'низька','medium'=>'середня','high'=>'висока','critical'=>'критична'],default=>['OBSERVED'=>'Observed','NOT_MEASURED'=>'Not measured','NEEDS_REVIEW'=>'Needs review']};return $states[$value]??$value;
 }
 public static function evidence(array $e,string $lang,bool $backlinks=false):array {
  $t=PdfEvidenceLabels::labels($lang)+MetricText::labels($lang);$out=[];$remaining=100;$omitted=false;
  // Report one publication at a time. Preserve the input excerpts, never translate user content.
  if($backlinks){
  $publicationLabels=array_combine(['brand','competitor_url','distinct_anchor_labels','distinct_referring_hosts','referring_hosts','anchor_counts','source_examples','urls','sources','excerpt','author','editorial','target_link','competitor_link'],match($lang){
   'ru'=>['Бренд','Адрес конкурента','Разных анкоров','Разных хостов','Хосты источников','Частота анкоров','Примеры источников','Адреса','Источник','Фрагмент','Автор','Редакционная публикация','Ссылка на целевую страницу','Ссылка на конкурента'],
   'ua','uk'=>['Бренд','Адреса конкурента','Різних анкорів','Різних хостів','Хости джерел','Частота анкорів','Приклади джерел','Адреси','Джерело','Фрагмент','Автор','Редакційна публікація','Посилання на цільову сторінку','Посилання на конкурента'],
   default=>['Brand','Competitor URL','Distinct anchors','Distinct hosts','Referring hosts','Anchor counts','Source examples','URLs','Source','Excerpt','Author','Editorial publication','Target link','Competitor link']});
  $t=$publicationLabels+$t;
  }
  foreach($e as $key=>$value){
   if($backlinks&&$key==='sources'&&is_array($value)){
    foreach($value as $url=>$row){
     if(!is_array($row)||$remaining<1+count($row)){$omitted=true;break;}
     $out[]=$t['sources'].': '.$url;
     $remaining--;
     foreach($row as $field=>$raw){
      $v=$raw===null?$t['missing']:(is_bool($raw)?$t[$raw?'true':'false']:(string)$raw);
      $out[]=($t[$field]??$field).': '.$v;
      $remaining--;
     }
    }
    continue;
   }
   if($key==='status'&&is_int($value)&&isset($e['observed_at'])){$out[]=match($lang){'ru'=>'Код HTTP','uk','ua'=>'Код HTTP',default=>'HTTP status'}.' '.$value;continue;}
   if($key==='period'&&is_array($value)){$out[]=($value['start']??'').' — '.($value['end']??'');continue;}
   if($key==='groups'&&is_array($value)){foreach(array_slice($value,0,25,true) as $name=>$group){$parts=[];foreach($group as $metric=>$v){$m=['value'=>$v,'unit'=>in_array($metric,['ctr','position'],true)?'ratio':'count'];$parts[]=($metric==='ctr'?'CTR':($t[$metric]??$metric)).': '.self::metric($metric,$m,$lang);}$out[]=$name.' — '.implode('; ',$parts);}if(count($value)>25)$out[]=match($lang){'ru'=>'Показаны 25 групп из '.count($value).'; полный набор доступен в исходном отчёте.','uk','ua'=>'Показано 25 груп із '.count($value).'; повний набір доступний у вихідному звіті.',default=>'Showing 25 of '.count($value).' groups; full evidence is available in the original report.'};continue;}
   if(is_array($value)){self::nestedEvidence($value,$t[$key]??ucfirst(str_replace('_',' ',(string)$key)),$lang,$out,$remaining,$omitted,0,(string)$key);continue;}
   $label=$key==='ctr'?'CTR':($key==='revenue_cents'?match($lang){'ru'=>'Выручка (в минимальных денежных единицах)','uk','ua'=>'Дохід (у мінімальних грошових одиницях)',default=>'Revenue (minor units)'}:($t[$key]??str_replace('_',' ',$key)));$formatted=$value===null?$t['missing']:(is_bool($value)?$t[$value?'true':'false']:(string)$value);
   if(is_string($value))$formatted=self::field((string)$key,$value,$lang);
   if($key==="scope"&&is_string($value)&&!$backlinks)$formatted=PdfEvidenceLabels::scope($value,$lang);
   if($value==="")$formatted=match($lang){"ru"=>"Пустая строка","uk","ua"=>"Порожній рядок",default=>"Empty string"};
   if($key==='ctr'&&is_numeric($value))$formatted=self::number($value*100).'%';if($key==='position'&&is_numeric($value))$formatted=self::number($value);$out[]=$label.': '.$formatted;
  }
  if($omitted)$out[]=self::omission($lang);
  return $out;
 }
 private static function omission(string $lang):string {
  return match($lang){'ru'=>'Часть вложенных данных сокращена из-за лимита PDF; полные данные сохранены в исходном отчёте.','uk','ua'=>'Частину вкладених даних скорочено через ліміт PDF; повні дані збережено у вихідному звіті.',default=>'Some nested evidence is omitted by the PDF limit; complete data remains in the original report.'};
 }
 private static function nestedEvidence(array $values,string $path,string $lang,array &$out,int &$remaining,bool &$omitted,int $depth=0,string $parent=""):void {
  if($depth>6||$remaining<=0){$omitted=true;return;}
  if($values===[]){$out[]=$path.': '.match($lang){"ru"=>"Пустой список","uk","ua"=>"Порожній список",default=>"Empty list"};$remaining--;return;}
    $t=PdfEvidenceLabels::labels($lang)+MetricText::labels($lang);
  $literal=in_array($parent,['keyword_difficulties','keyword_volumes','anchor_counts','referring_hosts','source_examples','parsed_directive_scopes','declared_contexts'],true);
  $list=!$literal&&array_is_list($values);
  if(count($values)>25)$omitted=true;
  foreach(array_slice($values,0,25,true) as $key=>$value){
   if($remaining<=0){$omitted=true;break;}
   // Associative keys may be actual search terms or URLs, including words such as "date".
   $label=$list?$path.' #'.($key+1):$path.' · '.($literal?(string)$key:($t[$key]??(string)$key));
   if(mb_strlen($label)>512){$label=mb_substr($label,0,512);$omitted=true;}
   if(is_array($value)){self::nestedEvidence($value,$label,$lang,$out,$remaining,$omitted,$depth+1,$literal?"":(string)$key);continue;}
   $text=$value===null?$t['missing']:(is_bool($value)?$t[$value?'true':'false']:(string)$value);
   if($parent==="declaration_issues"&&$text==="CANONICAL_COUNT")$text=match($lang){"ru"=>"Нужна ровно одна ссылка canonical","ua","uk"=>"Потрібне рівно одне посилання canonical",default=>"Exactly one canonical link required"};
   if(!$literal&&$key==="classification")$text=self::field("classification",$text,$lang);
   if($parent==="capture_period"&&$key==="kind"&&$text==="SUPPLIED_OBSERVATION_RANGE")$text=match($lang){"ru"=>"Интервал наблюдений","ua","uk"=>"Інтервал спостережень",default=>"Observation range"};
   if(!$literal&&$parent==="assessment"&&$key==="band")$text=self::field("band",$text,$lang);
   if(mb_strlen($text)>2000){$text=mb_substr($text,0,2000);$omitted=true;}
   $out[]=$label.': '.$text;$remaining--;
  }
 }
}
