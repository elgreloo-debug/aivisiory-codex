# №27. Проверка технического SEO

На базе `e25f5ee91138dfe600b35d036715cf976da1e429` прошли [целевые проверки](targeted.log). Проверено 78 рендеров публичных страниц на трёх языках, включая описание, наличие canonical и Ukrainian hreflang. Пройдены проверки robots meta, статических контрактов 100 маршрутов и тест графа на фикстуре.

Полный критерий открыт. Для сверки общего robots.txt и sitemap.xml нужны файлы или утверждённая конфигурация корня публичного сайта. В текущем checkout есть маршрут blog-sitemap.xml. Сверка его фактического списка публикаций и полный обход внутренних ссылок остаются отдельными проверками. Индексация находится за пределами локального критерия.

```sh
for test in test_public_v33 robots_meta_policy_v165 robots_consistency_v166 clean_app_routes_v119 public_documentroot_routes_v120 test_site_internal_link_graph_v396; do
  php "tests/$test.php"
done
```
