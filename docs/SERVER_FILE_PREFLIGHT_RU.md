# Серверный файловый preflight — 15 ноября 2026

[Локальный этап](../config/server_file_preflight_stage_20261115.json) **2/2**. [Receipt](../verification/server-file-preflight-2026-11-15/receipt.json). Это ограничения реального файлового пути, не завершение всего импорта или сервисов35/факторов349.

При `AIVISIORY_PILOT_LIMITS=YES` серверные CSV/NDJSON/JSONL/canonical JSON и GSC/GA4 native JSON readers ограничены16MiB реальных исходных байтов и10000 строк. Размер измеряется до parsing и затем контролируется по фактически прочитанным блокам, включая BOM/пробелы; canonical JSON byte budget не подставляется вместо source size. Рост уже открытого файла также ограничен. Native format recognition не может предварительно просканировать сверхлимитный файл в обход проверки. Проверка действует и на втором проходе.

Парсеры останавливаются на10001-й строке до выдачи лишней строки. `scripts/import_large_dataset.php` завершает полный структурный preflight до Db::connect/create; при этих отказах не создаёт dataset, строки или report. Существующие технические пределы без флага/приNO сохранены. Неверный pilot flag не интерпретируется как выключенный.

Новый код `PILOT_SOURCE_FILE_LIMIT` имеет сообщения EN/RU/UK и aliasUA. CLI выводит безопасный enum; соответствующая библиотека сообщений возвращает понятный текст. Изменения UI не выполнялись, browser regression/PDF/million import не повторялись.

## Проверки

-39 parser checks: реальная граница16MiB и+1, четыре canonical формата, GSC/GA4 native,10000/10001, рост открытого файла, second-pass native, NO и локали.
-16 actual CLI/MySQL checks: четыре source oversize и canonical/native row oversize оставляют состояние проекта неизменным;10000 уникальных корректных строк успешно завершаются, прочитанная строка соответствует входу, own cleanup выполнен.
-Прежние4 профиля PASS: CSV/NDJSON14, streaming JSON-array45, native30, pilot-policy27. Это адресная регрессия, не новый полный прогон приложения.

Все временные файлы создавались в /tmp и удалены. Новые database fixtures принадлежали отдельному synthetic tenant/project. Production flags/реальные provider calls/финансы не включались.

## Оставшийся пробел

Browser batch/large API получает преобразованные порции, а не исходный файл. Его размер нельзя независимо доказать по File.size, source_sha256 или заявленным source_bytes. Для полной server-side гарантии браузерного оригинала нужен отдельный ограниченный приём byte-preserving raw chunks/upload: права/CSRF, фактический счётчик, hash, quota, cleanup/resume и тесты. Не добавлять доверие клиентскому числу ради закрытия статуса.

Client row preflight тоже отдельная задача. Существующие server append row caps остаются действующими; при позднем превышении они откатывают текущий append, но не объявляются удалением всех ранее принятых chunks. Новый файловый CLI preflight предотвращает создание dataset при превышении до первого DB write, но не доказывает rollback любого semantic failure или изменения файла между двумя проходами. Существующий source hash/finish conflict остаётся отдельной защитой.


Уточнение 15 ноября: прежний открытый пункт браузерного транспорта закрыт для pilot-only raw path; [контракт, проверки и ограничения](RAW_SOURCE_IMPORT_RU.md). Исторические результаты выше сохранены в своей области.
