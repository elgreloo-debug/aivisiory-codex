# №27 — регенерация Apache с зарегистрированным sitemap

Исходный `scripts/build_public_routes_v120.php` отклоняет точку в любом path. В действующем реестре 100 маршрутов единственное исключение — `/blog-sitemap.xml`, с целью `public/blog_sitemap.php`, zone public. Старый regex отвергает этот конкретный путь; существующий public/.htaccess содержит ручной специальный маршрут перед blocklist. Генератор нельзя было безопасно повторить.

В генераторе разрешено только точное совпадение path+target+zone; правило ставится до запрета XML и не расширяет доступ к XML-артефактам. Добавлен read-only `--check` с ненулевым кодом при несовпадении. Существующие .htaccess и реестр не переписаны. Все 100 целей присутствуют в Git tree базы.

`python3 -m unittest discover -s tests -p public_route_generator_20261216.py -v`: 4 статических теста PASS, 2 теста реального PHP генератора SKIP (PHP отсутствует). Статический test first matching rule прошёл все 100 маршрутов, специальные варианты sitemap и запрещённые XML/PHP/JSON/TXT/dotfile. Старый regex статически воспроизводит отказ на единственном sitemap path. При восстановлении PHP выполнить тот же набор и `php scripts/build_public_routes_v120.php --check` на полной копии; затем HTTP parity, XML и источник published URL.

Работы не меняют production корневую конфигурацию robots.txt/sitemap.xml, не публикуют статьи и не измеряют индексацию. №27 остаётся PARTIAL. Реальные API, CI и платежи не запускались.
