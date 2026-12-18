<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

final class CrawlCaptureText {
 public static function apply(array $check,string $lang):array {
  $e=$check['evidence']??[];
  if(($check['source']??null)!=='USER_IMPORTED_DATA'||($e['measurement_version']??null)!=='crawl-factor-evidence-20261218')return $check;
  $i=match($lang){'ru'=>1,'ua','uk'=>2,default=>0};
  $id=$check['code'];
  $unknown=$check['status']==='NOT_MEASURED';
  $advice=match($id){
   'A05'=>match(true){
    ($e['decision']??null)==='DISALLOWED'=>['Googlebot is blocked. Check the matching Disallow before changing access.','Обход запрещён. Проверьте правило Disallow для Googlebot перед изменением доступа.','Обхід заборонено. Перевірте правило Disallow для Googlebot перед зміною доступу.'],
    $check['status']==='OBSERVED'=>['Crawling is allowed. Check indexing rules separately.','Обход разрешён. Отдельно проверьте правила индексации.','Обхід дозволено. Окремо перевірте правила індексації.'],
    default=>['Check the robots.txt response and syntax. Repeat with a fresh capture.','Проверьте ответ и синтаксис robots.txt. Повторите со свежим снимком.','Перевірте відповідь і синтаксис robots.txt. Повторіть зі свіжим знімком.']
   },
   'A06'=>match(true){
    $unknown=>['Supply an accessible, safe XML file.','Передайте доступный безопасный XML-файл.','Надайте доступний безпечний XML-файл.'],
    $check['status']==='NEEDS_REVIEW'=>['Check the XML namespace, loc and lastmod.','Проверьте пространство имён XML, loc и lastmod.','Перевірте простір імен XML, loc і lastmod.'],
    default=>['XML parsed. Verify the listed URLs separately.','XML прочитан. Отдельно проверьте указанные адреса.','XML прочитано. Окремо перевірте вказані адреси.']
   },
   'A32'=>match(true){
    $unknown=>['Supply a urlset, not a sitemap index.','Передайте файл urlset со списком страниц.','Надайте файл urlset зі списком сторінок.'],
    $e['listed_but_blocked']===true=>['Listed but blocked. Align robots.txt and the sitemap with the intended access.','Адрес в карте заблокирован. Согласуйте robots.txt и карту с нужным доступом.','Адресу в карті заблоковано. Узгодьте robots.txt і карту з потрібним доступом.'],
    !$e['listed_in_provided_file']=>['Check other sitemap files for this URL.','Проверьте наличие адреса в других файлах карты.','Перевірте наявність адреси в інших файлах карти.'],
    ($e['duplicate_entries']||$e['foreign_host_entries']||$e['invalid_lastmod']||$e['invalid_entries'])=>['Check duplicates, hosts, dates and URLs.','Проверьте повторы, хосты, даты и адреса.','Перевірте повтори, хости, дати й адреси.'],
    $e['listed_but_blocked']===null=>['URL listed. Supply robots.txt to compare access.','Адрес в карте. Для проверки обхода передайте robots.txt.','Адреса в карті. Для перевірки обходу надайте robots.txt.'],
    default=>['URL listed and allowed. Repeat after changes.','Адрес в карте доступен для обхода. Повторите после изменений.','Адреса в карті доступна для обходу. Повторіть після змін.']
   },
   default=>null
  };
  if($advice===null)return $check;
  $check['recommendation']=$advice[$i];
  $check['observed_at']=$e['observed_at'];
  $check['limitation']=['Supplied files only. Live access and indexing are unverified.','Только переданные файлы. Реальный обход и индексация не проверены.','Лише надані файли. Реальний обхід та індексацію не перевірено.'][$i];
  $check['display_status']=(match($check['status']){
   'OBSERVED'=>['Observed','Измерено','Виміряно'],
   'NEEDS_REVIEW'=>['Needs review','Требует проверки','Потребує перевірки'],
   default=>['Not measured','Нет измерения','Немає вимірювання']
  })[$i];
  return $check;
 }
}
