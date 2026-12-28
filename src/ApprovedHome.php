<?php
declare(strict_types=1);
namespace AIVisiory\PublicSite;
/** Server-rendered approved design; no prototype login, report or billing simulation is shipped. */
require_once __DIR__.'/PublicUrls.php';
final class ApprovedHome {
 private static function navigationLabels(string $html,string $lang):string {
  if($lang==='en')return $html;
  return str_replace(['aria-label="Back to top"','aria-label="Breadcrumb"'],
   $lang==='ru'?['aria-label="Наверх"','aria-label="Путь к странице"']:
    ['aria-label="Нагору"','aria-label="Шлях до сторінки"'],$html);
 }
 /** Apply the approved shared navigation/footer to existing real page content. */
 public static function interior(string $legacy,string $lang,string $base,string $path):string {
  $data=json_decode((string)file_get_contents(__DIR__.'/../content/public/approved_home_v813.json'),true,32,JSON_THROW_ON_ERROR);
  $fragment=$data['fragments'][$lang];
  $header=substr($fragment,0,strpos($fragment,'</header>')+9);
  $footer=substr($fragment,strpos($fragment,'<footer'));
  // Home-section anchors must lead to the home page from an interior page.
  $header=preg_replace('/href="#([^"<>]+)"/','href="{{BASE}}/'.$lang.'/#$1"',$header);
  $footer=preg_replace('/href="#([^"<>]+)"/','href="{{BASE}}/'.$lang.'/#$1"',$footer);
  // Every localized public page needs a discoverable route to the standalone FAQ.
  // The immutable V8.13 fragment predates that route, so add only this real link
  // to the rendered footer instead of changing the approved prototype.
  $footer=str_replace('href="{{BASE}}/analysis-workspace"','href="{{BASE}}/'.$lang.'/#sample-report"',$footer);
  $faqHref='{{BASE}}/'.$lang.'/faq';
  if(!str_contains($footer,'href="'.$faqHref.'"'))$footer=str_replace('</footer>','<a class="footer-faq-link" href="'.$faqHref.'">'.htmlspecialchars(['en'=>'FAQ','ru'=>'Вопросы','ua'=>'Запитання'][$lang],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</a></footer>',$footer);
  $header=str_replace(' style="color: var(--blue-dark);"','',$header);
  $e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  foreach(['features','pricing','about','contact','faq'] as $id)if($path===$id)$header=str_replace('href="{{BASE}}/'.$lang.'/'.$id.'"','aria-current="page" href="{{BASE}}/'.$lang.'/'.$id.'"',$header);
  preg_match('~<main(?:\s[^>]*)?>(.*)</main>~s',$legacy,$main);
  $head=substr($legacy,0,strpos($legacy,'<body>'));
  $head=str_replace($base.'/assets/css/public.css',$base.'/assets/css/approved-home-v813.css',$head);
  $head=str_replace('</head>','<link rel="stylesheet" href="'.$e($base).'/assets/css/approved-home-runtime.css"><link rel="stylesheet" href="'.$e($base).'/assets/css/approved-interior.css"><script src="'.$e($base).'/assets/js/approved-home.js" defer></script></head>',$head);
  $skip=['en'=>'Skip to content','ru'=>'Перейти к содержимому','ua'=>'Перейти до вмісту'][$lang];
  return self::navigationLabels($head.'<body data-base="'.$e($base).'" data-public-path="'.$e($path).'"><a class="skip-link" href="#main-content">'.$e($skip).'</a>'.str_replace('{{BASE}}',$e($base),$header).'<main id="main-content" class="public-interior" tabindex="-1">'.($main[1]??'').'</main>'.str_replace('{{BASE}}',$e($base),$footer).'</body></html>',$lang);
 }
 public static function render(string $lang,string $base,array $content,string $preservedTools):string {
  if(!in_array($lang,['en','ru','ua'],true)||!preg_match('~^/[a-z0-9/_-]+$~D',$base))throw new \InvalidArgumentException('INVALID_PUBLIC_CONTEXT');
  $data=json_decode((string)file_get_contents(__DIR__.'/../content/public/approved_home_v813.json'),true,32,JSON_THROW_ON_ERROR);
  $body=$data['fragments'][$lang]??throw new \RuntimeException('APPROVED_HOME_UNAVAILABLE');
  // Keep the immutable approved design, but localize its six previously untranslated outcome labels.
  if($lang!=='ru')$body=str_replace(['Результат: страница выбрана для проверки.','Результат: понятно, что стоит улучшить.','Результат: есть порядок действий.','Результат: изменения внедряются под вашим контролем.','Результат: изменения можно сравнить с данными.','Результат: понятен следующий приоритет.'],
   $lang==='ua'?['Результат: сторінку вибрано для перевірки.','Результат: зрозуміло, що варто покращити.','Результат: є план дій.','Результат: зміни впроваджуються під вашим контролем.','Результат: зміни можна порівняти з даними.','Результат: зрозумілий наступний пріоритет.']:
    ['Outcome: a page is selected for review.','Outcome: you know what to improve.','Outcome: you have an action plan.','Outcome: changes remain under your control.','Outcome: changes can be compared with data.','Outcome: the next priority is clear.'],$body);
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $locale=$lang==='ua'?'uk':$lang;$links='';
  foreach(['en','ru','ua'] as $l)$links.='<link rel="alternate" hreflang="'.($l==='ua'?'uk-UA':$l).'" href="'.PublicUrls::canonical($l,'').'">';
  // Keep the existing complete related-tools navigation below the approved home sections.
  $heading=['en'=>'Related tools','ru'=>'Связанные инструменты','ua'=>'Пов’язані інструменти'][$lang];
  $homeLabel=['en'=>'Home','ru'=>'Главная','ua'=>'Головна'][$lang];
  $faqLabel=['en'=>'Frequently asked questions','ru'=>'Частые вопросы','ua'=>'Поширені запитання'][$lang];
  $preservedContent='<p><a href="'.$e($base.'/'.$lang.'/faq').'">'.$e($faqLabel).'</a></p><nav class="breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="'.$e($base.'/'.$lang.'/').'" aria-current="page">'.$e($homeLabel).'</a></li></ol></nav>';
  foreach($content['sections']??[] as $section)$preservedContent.='<section class="detail"><h2>'.$e($section['heading']).'</h2><p>'.$e($section['body']).'</p></section>';
  // A public example must never require an authenticated customer session.
  $body=str_replace('href="{{BASE}}/analysis-workspace"','href="#sample-report"',$body);
  [$sampleTitle,$finding,$advice,$verify]=match($lang){
   'ru'=>['Пример отчёта по странице','На демонстрационной странице example.com/shoes отсутствует главный заголовок H1.',
    'Добавьте один H1, например «Обувь для бега». Название должно точно описывать содержимое страницы.',
    'После исправления повторите анализ того же URL и убедитесь, что на странице один H1.'],
   'ua'=>['Приклад звіту про сторінку','На демонстраційній сторінці example.com/shoes немає головного заголовка H1.',
    'Додайте один H1, наприклад «Взуття для бігу». Заголовок має точно описувати вміст сторінки.',
    'Після виправлення повторіть аналіз тієї самої URL-адреси й переконайтеся, що на сторінці один H1.'],
   default=>['Sample page report','The example page at example.com/shoes has no H1 heading.',
    'Add one H1, such as “Running shoes”. Use a heading that accurately describes the page.',
    'After editing, analyze the same URL again and verify that it contains one H1.']
  };
  $example='<section class="section tint" id="sample-report" tabindex="-1"><div class="wrap"><h2>'.$e($sampleTitle).'</h2><p>'.$e($finding).'</p><p>'.$e($advice).'</p><p>'.$e($verify).'</p></div></section>';
  $body=str_replace('</main>',$example.'<section class="section"><div class="wrap">'.$preservedContent.'<h2>'.$e($heading).'</h2><div class="preserved-tools">'.$preservedTools.'</div></div></section></main>',$body);
  return self::navigationLabels('<!doctype html><html lang="'.$locale.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($content['title']).' | AIVisiory</title><meta name="description" content="'.$e($content['description']).'"><link rel="canonical" href="'.PublicUrls::canonical($lang,'').'">'.$links.'<link rel="icon" type="image/svg+xml" href="'.$e($base).'/assets/favicon.svg"><link rel="stylesheet" href="'.$e($base).'/assets/css/approved-home-v813.css"><link rel="stylesheet" href="'.$e($base).'/assets/css/approved-home-runtime.css"><script src="'.$e($base).'/assets/js/approved-home.js" defer></script></head><body data-base="'.$e($base).'">'.str_replace('{{BASE}}',$e($base),$body).'</body></html>',$lang);
 }
}
