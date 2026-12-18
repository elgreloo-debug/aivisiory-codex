<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Follow-up checks, never a verdict on quality or a claim of live provider access. */
final class ImportedNextChecks {
 public static function dictionary(string $lang):array {
  $index=match($lang){'ru'=>1,'ua','uk'=>2,default=>0};
  $title=['Next check','Следующая проверка','Наступна перевірка'][$index];
  $rules=[
   'F01'=>['backlinks','OBSERVED',
    'Inspect the source pages and verify the link target and rel attribute. Keep unknown relations separate.',
    'Откройте страницы источников и проверьте адрес ссылки и атрибут rel. Неизвестные типы учитывайте отдельно.',
    'Відкрийте сторінки джерел і перевірте адресу посилання й атрибут rel. Невідомі типи враховуйте окремо.'],
   'F02'=>['backlinks','OBSERVED',
    'Review the most frequent hosts and group subdomains by owner before estimating source diversity.',
    'Проверьте частые источники и сгруппируйте поддомены по владельцу перед оценкой разнообразия сайтов.',
    'Перевірте часті джерела й згрупуйте піддомени за власником перед оцінюванням різноманітності сайтів.'],
   'F03'=>['backlinks','OBSERVED',
    'Read both pages and verify the link in context. Matching topic labels alone cannot establish relevance.',
    'Прочитайте обе страницы и проверьте ссылку в контексте. Совпадение меток темы не доказывает релевантность.',
    'Прочитайте обидві сторінки й перевірте посилання в контексті. Збіг міток теми не доводить релевантність.'],
   'F04'=>['backlinks','NEEDS_REVIEW',
    'Check same-host links for internal navigation. Inspect missing or blank anchor text and the rel attribute on the source page.',
    'Проверьте, не ведут ли ссылки одного хоста на внутренние страницы. Уточните пустые или неизвестные анкоры и атрибут rel на странице источника.',
    'Перевірте, чи не ведуть посилання одного хоста на внутрішні сторінки. Уточніть порожні або невідомі анкори й атрибут rel на сторінці джерела.'],
   'F06'=>['backlinks','OBSERVED',
    'Check missing URLs on the source pages before treating links as lost.',
    'Проверьте отсутствующие ссылки на страницах источников до вывода об их потере.',
    'Перевірте відсутні посилання на сторінках джерел перед висновком про втрату.'],
   'F07'=>['backlinks','OBSERVED',
    'Verify added links on the source pages. A first observation does not establish creation time.',
    'Проверьте появившиеся ссылки на страницах источников. Первое наблюдение не определяет дату создания.',
    'Перевірте нові посилання на сторінках джерел. Перше спостереження не визначає дату створення.'],
   'F08'=>['backlinks','OBSERVED',
    'Compare collection coverage and returning links before interpreting the change.',
    'Сверьте охват и вернувшиеся ссылки перед оценкой динамики.',
    'Звірте охоплення та посилання, які повернулися, перед оцінкою динаміки.'],
   'F05'=>['backlinks','OBSERVED',
    'Compare repeated anchors with the target page. Check empty labels separately from missing export fields.',
    'Сопоставьте повторяющиеся анкоры с целевой страницей. Отличайте пустой текст ссылки от пропуска в выгрузке.',
    'Зіставте повторювані анкори з цільовою сторінкою. Відрізняйте порожній текст посилання від пропуску у файлі.'],
   'J15'=>['keyword_recommendations','OBSERVED',
    'Compare volumes for the same market and time window. Leave missing demand estimates blank.',
    'Сравните частотность за один период и для одного рынка. Отсутствующие оценки спроса оставьте пустыми.',
    'Порівняйте частотність за один період і для одного ринку. Відсутні оцінки попиту залиште порожніми.'],
   'J18'=>['keyword_recommendations','OBSERVED',
    'Confirm the provider and difficulty scale before comparing keywords. Check the actual results for the selected query.',
    'Уточните поставщика и шкалу сложности перед сравнением запросов. Проверьте выдачу по выбранной фразе.',
    'Уточніть постачальника й шкалу складності перед порівнянням запитів. Перевірте видачу за вибраною фразою.'],
   'G20'=>['ai_mentions','OBSERVED',
    'Read the matched passages in the original answers. Verify that the name refers to your entity.',
    'Прочитайте найденные фрагменты в исходных ответах. Убедитесь, что название относится к вашему объекту.',
    'Прочитайте знайдені фрагменти у вихідних відповідях. Переконайтеся, що назва стосується вашого об’єкта.'],
   'G21'=>['ai_mentions','OBSERVED',
    'Review the listed URLs and check which sources actually support the answer and mention your brand.',
    'Проверьте адреса из списка и выясните, какие источники подтверждают ответ и упоминают ваш бренд.',
    'Перевірте адреси зі списку й з’ясуйте, які джерела підтверджують відповідь і згадують ваш бренд.'],
   'B26'=>['cannibalization','NEEDS_REVIEW',
    'Compare the intent and headings of pages shown for the same query on the same day.',
    'Сравните назначение и заголовки страниц, показанных по одному запросу в один день.',
    'Порівняйте призначення й заголовки сторінок, показаних за одним запитом в один день.'],
   'E12'=>['cannibalization','NEEDS_REVIEW',
    'Check which competing URLs receive internal links. Verify the intended destination before changing anchors.',
    'Проверьте внутренние ссылки на пересекающиеся URL. Перед правкой анкоров уточните целевую страницу.',
    'Перевірте внутрішні посилання на URL, що перетинаються. Перед зміною анкорів уточніть цільову сторінку.'],
   'P07'=>['cannibalization','NEEDS_REVIEW',
    'Repeat the comparison for the same country and device. Verify the effect on clicks before merging pages.',
    'Повторите сравнение для той же страны и устройства. До объединения страниц проверьте влияние на клики.',
    'Повторіть порівняння для тієї самої країни та пристрою. До об’єднання сторінок перевірте вплив на кліки.'],
   'I01'=>['mobile','NEEDS_REVIEW',
    'Find the element wider than the viewport. Adjust its width and retest at the same viewport size.',
    'Найдите элемент шире окна браузера. Измените его ширину и повторите замер при том же размере окна.',
    'Знайдіть елемент, ширший за вікно браузера. Змініть його ширину й повторіть вимір за того самого розміру вікна.']
  ];
  $dict=[];
  foreach($rules as $id=>$row){
   $dict[$row[0]][$id][$row[1]]=$row[$index+2];
  }
  $dict['backlinks']['F06']['ZERO']=[
   'No links disappeared between these snapshots. Keep the same coverage for the next comparison.',
   'Между этими снимками ссылки не исчезали из выборки. Сохраните охват для следующего сравнения.',
   'Між цими знімками посилання не зникали з вибірки. Збережіть охоплення для наступного порівняння.'][$index];
  $dict['backlinks']['F07']['ZERO']=[
   'No additional links in this snapshot. Keep the same coverage for the next comparison.',
   'В этом снимке нет дополнительных ссылок. Сохраните охват для следующего сравнения.',
   'У цьому знімку немає додаткових посилань. Збережіть охоплення для наступного порівняння.'][$index];
  foreach([
   'F10'=>['Check each excerpt for namesakes. Only supplied pages were counted.','Исключите совпадения с чужими названиями. Учтены только переданные страницы.','Виключіть збіги з чужими назвами. Враховано лише надані сторінки.'],
   'F11'=>['Check the declared editorial placements for syndication and sponsorship.','Проверьте заявленные редакционные материалы на перепечатки и рекламу.','Перевірте заявлені редакційні матеріали на передруки й рекламу.'],
   'F12'=>['Verify the reported competitor links against the specified URL.','Сверьте заявленные ссылки конкурента с указанным адресом.','Звірте заявлені посилання конкурента із вказаною адресою.'],
   'F13'=>['No unlinked mentions among checked pages. Review any remaining pages separately.','Среди проверенных упоминаний нет страниц без ссылки. Остальные страницы проверьте отдельно.','Серед перевірених згадок немає сторінок без посилання. Решту сторінок перевірте окремо.'],
   'F14'=>['Verify bylines and publisher independence. Host counts do not measure authority.','Сверьте авторство и независимость изданий. Число хостов не измеряет авторитет.','Звірте авторство й незалежність видань. Кількість хостів не вимірює авторитет.']
  ] as $id=>$lines)$dict['backlinks'][$id]['OBSERVED']=$lines[$index];
  $dict['backlinks']['F13']['NEEDS_REVIEW']=[
   'Check whether linking to the original would help readers before contacting the publisher.',
   'До обращения к редакции проверьте, полезна ли читателям ссылка на первоисточник.',
   'До звернення до редакції перевірте, чи корисне читачам посилання на першоджерело.'][$index];
  $dict['backlinks']['F09']['NEEDS_REVIEW']=[
   'Compare pages on each host with the same anchor. Check for a shared footer or navigation.',
   'Сравните страницы одного хоста с одинаковым анкором. Проверьте общий подвал и меню.',
   'Порівняйте сторінки одного хоста з однаковим анкором. Перевірте спільний футер і меню.'][$index];
  $dict['backlinks']['F15']['NEEDS_REVIEW']=[
   'Compare the surrounding text on different hosts. A brand name or syndicated article may explain the match.',
   'Сравните контекст на разных хостах. Повтор может объясняться названием бренда или перепечаткой.',
   'Порівняйте контекст на різних хостах. Повтор може пояснюватися назвою бренду або передруком.'][$index];
  foreach(['F09','F15'] as $id)$dict['backlinks'][$id]['OBSERVED']=[
   'No such repetition in this sample. Check omitted anchors before expanding the comparison.',
   'В выборке таких повторов нет. Перед расширением сравнения проверьте пропущенные анкоры.',
   'У вибірці таких повторів немає. Перед розширенням порівняння перевірте пропущені анкори.'][$index];
  $dict['backlinks']['F04']['OBSERVED']=[
   'No listed flags. Verify the placement and context on each source page.',
   'Указанные признаки не обнаружены. Проверьте размещение и контекст на страницах источников.',
   'Вказаних ознак не виявлено. Перевірте розміщення та контекст на сторінках джерел.'][$index];
  $dict['backlinks']['F03']['NEEDS_REVIEW']=[
   'Review missing or different topics on both pages. Check the link context before taking any action.',
   'Сверьте пропущенные или разные темы обеих страниц. Перед изменениями проверьте контекст ссылки.',
   'Звірте пропущені або різні теми обох сторінок. Перед змінами перевірте контекст посилання.'][$index];
  $dict['keyword_research']=$dict['keyword_recommendations'];
  foreach(['B26','E12','P07'] as $id)$dict['cannibalization'][$id]['OBSERVED']=[
   'No same-context overlap in this sample. Compare another period with matching dimensions before changing pages.',
   'В этой выборке совпадений в одном контексте нет. Перед изменением страниц сравните другой период с теми же разрезами.',
   'У цій вибірці збігів в одному контексті немає. Перед зміною сторінок порівняйте інший період з тими самими зрізами.'][$index];
  $dict['mobile']['I01']['OBSERVED']=[
   'Test narrower viewports and landscape mode. This width alone cannot confirm mobile usability.',
   'Проверьте более узкие экраны и альбомный режим. Одного замера недостаточно для оценки удобства.',
   'Перевірте вужчі екрани й альбомний режим. Одного виміру недостатньо для оцінки зручності.'][$index];
  return ['title'=>$title,'rules'=>$dict,'missing'=>[
   'Supply the missing observations and repeat the analysis before drawing conclusions.',
   'Добавьте недостающие наблюдения и повторите анализ перед тем, как делать выводы.',
   'Додайте відсутні спостереження й повторіть аналіз, перш ніж робити висновки.'][$index]];
 }
 public static function sections(string $service,array $factors,string $lang):array {
  if(!$factors)return [];
  $d=self::dictionary($lang);$out=[];
  foreach($factors as $factor){
   $id=$factor['factor_id']??'';$state=$factor['status']??'';
   if(!isset($d['rules'][$service][$id])||($factor['source']??null)!=='USER_IMPORTED_DATA')continue;
   if($service==="backlinks"&&$state==="OBSERVED"&&isset($d["rules"][$service][$id]["ZERO"])){
    $metric=$id==="F06"?"lost_links":"added_links";
    if(($factor["evidence"][$metric]??null)===0)$state="ZERO";
   }
   $text=$state==='NOT_MEASURED'?$d['missing']:($d['rules'][$service][$id][$state]??null);
   if($text!==null)$out[]=['title'=>$d['title'].' · '.$id,'lines'=>[$text]];
  }
  return $out;
 }
}
