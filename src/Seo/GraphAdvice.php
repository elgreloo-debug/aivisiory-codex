<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

final class GraphAdvice {
 public static function dictionary(string $lang):array {
  $i=match($lang){'ru'=>1,'uk','ua'=>2,default=>0};
  $empty=['Provide pages and the root URL, then repeat the analysis.',
   'Передайте страницы и корневой URL, затем повторите анализ.',
   'Надайте сторінки та кореневий URL, потім повторіть аналіз.'][$i];
  $depth=['NOT_MEASURED'=>$empty,'OBSERVED'=>[
   'Check the shortest path from the root to each priority page. After adding links, compare the number of clicks from the same root.',
   'Проверьте кратчайший путь от корня до важных страниц. После добавления ссылок сравните число переходов от того же корня.',
   'Перевірте найкоротший шлях від кореня до важливих сторінок. Після додавання посилань порівняйте кількість переходів від того самого кореня.'][$i]];
  $orphans=['NOT_MEASURED'=>[
   'Include every link destination and verify the page list is complete before checking for orphan pages.',
   'Включите все адреса переходов и проверьте полноту списка перед поиском страниц без входящих ссылок.',
   'Додайте всі адреси переходів і перевірте повноту списку перед пошуком сторінок без вхідних посилань.'][$i],
   'NEEDS_REVIEW'=>[
   'Check URLs with no incoming links. Link relevant pages from a reachable page and repeat the analysis. A self-link does not count.',
   'Проверьте адреса без входящих ссылок. На нужные страницы поставьте ссылки с доступной страницы и повторите анализ. Ссылка на себя не учитывается.',
   'Перевірте адреси без вхідних посилань. На потрібні сторінки додайте посилання з доступної сторінки та повторіть аналіз. Посилання на себе не враховується.'][$i],
   'OBSERVED'=>[
   'Every non-root page has an incoming link. Check unreachable cycles separately.',
   'У каждой некорневой страницы есть входящая ссылка. Отдельно проверьте недостижимые циклы.',
   'Кожна некоренева сторінка має вхідне посилання. Окремо перевірте недосяжні цикли.'][$i]];
  $distribution=['NOT_MEASURED'=>$empty,'OBSERVED'=>[
   'Compare unique referring pages and destinations for priority URLs. Check the counts again after updating navigation.',
   'Сравните число уникальных ссылающихся страниц и адресов перехода для важных URL. Повторите подсчёт после изменения навигации.',
   'Порівняйте кількість унікальних сторінок із посиланнями та адрес переходу для важливих URL. Повторіть підрахунок після зміни навігації.'][$i]];
  $hashes=['NOT_MEASURED'=>[
   'Provide a SHA-256 digest for every page before comparing content.',
   'Для сравнения содержимого передайте SHA-256 каждой страницы.',
   'Для порівняння вмісту надайте SHA-256 кожної сторінки.'][$i],
   'NEEDS_REVIEW'=>[
   'Compare the original content of pages with matching hashes before merging URLs. Recompute hashes after edits.',
   'Сравните исходное содержимое страниц с одинаковыми хешами до объединения URL. После правок пересчитайте хеши.',
   'Порівняйте початковий вміст сторінок з однаковими хешами до об’єднання URL. Після змін перерахуйте хеші.'][$i],
   'OBSERVED'=>[
   'No hashes match. Compare similar pages separately for near duplicates.',
   'Совпадений хешей нет. Отдельно проверьте похожие страницы на частичные дубли.',
   'Збігів хешів немає. Окремо перевірте схожі сторінки на часткові дублікати.'][$i]];
  return ['A18'=>$depth,'E07'=>$depth,'A19'=>$orphans,'E06'=>$orphans,'E10'=>$distribution,'A30'=>$hashes,'B20'=>$hashes];
 }
}
