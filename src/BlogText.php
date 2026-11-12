<?php
declare(strict_types=1);
namespace AIVisiory\Blog;
final class BlogText {
 public static function dictionary(string $lang):array {
  $keys=['more','loading','error','loaded','end','empty','search','sort','apply','newest','oldest','title_asc','title_desc','breadcrumb','unavailable','invalid','not_found','previous_page','next_page','page_navigation','page_not_found','sitemap'];
  return array_combine($keys,match($lang){
   'ru'=>['Показать ещё','Загрузка…','Не удалось загрузить статьи. Повторите попытку.','Новые статьи загружены.','Все статьи загружены.','Статьи не найдены.','Поиск статей','Порядок статей','Применить','Сначала новые','Сначала старые','Заголовок: А–Я','Заголовок: Я–А','Навигационная цепочка','Блог временно недоступен. Повторите попытку позже.','Проверьте параметры поиска и сортировки.','Статья не найдена.','Предыдущая страница','Следующая страница','Страницы блога','Страница не найдена.','Карта статей'],
   'uk','ua'=>['Показати ще','Завантаження…','Не вдалося завантажити статті. Спробуйте ще раз.','Нові статті завантажено.','Усі статті завантажено.','Статей не знайдено.','Пошук статей','Порядок статей','Застосувати','Спочатку нові','Спочатку старі','Заголовок: А–Я','Заголовок: Я–А','Навігаційний ланцюжок','Блог тимчасово недоступний. Спробуйте пізніше.','Перевірте параметри пошуку та сортування.','Статтю не знайдено.','Попередня сторінка','Наступна сторінка','Сторінки блогу','Сторінку не знайдено.','Мапа статей'],
   default=>['Show More','Loading…','Could not load articles. Please retry.','New articles loaded.','All articles loaded.','No articles found.','Search articles','Article order','Apply','Newest first','Oldest first','Title: A–Z','Title: Z–A','Breadcrumb','Blog is temporarily unavailable. Please try again later.','Check the search and sorting parameters.','Article not found.','Previous page','Next page','Blog pages','Page not found.','Article sitemap']});
 }
}
