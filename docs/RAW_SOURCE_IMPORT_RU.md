# Приём исходных файлов — 15 ноября 2026

Локальный этап 2/2: серверный приём оригинала и подключение обеих браузерных форм. Это ограниченная проверка пилота, не полная приёмка импорта или сервисов.

При `AIVISIORY_PILOT_LIMITS=YES` формы batch/large отправляют `application/vnd.aivisiory.source` на существующие endpoints. Тело: одна JSON-строка заголовка до 32 KiB, LF, затем неизменённые байты File до 16 MiB. Заголовок содержит csrf, project_id, service, metadata, request_key, format, lang, sha256. Сервер проверяет сессию, CSRF и доступ; сам считает байты и SHA256, разбирает canonical/native данные, проверяет семантику, глобальные дубликаты, суммы и 10000 строк до создания импорта. Клиентские значения не заменяют серверные проверки.

Под пилотным флагом прежние normalized create/append/finish отклоняются RAW_SOURCE_REQUIRED. Просмотр, отмена и удаление доступны согласно правам. При выключенном флаге прежний контракт сохраняется. Пилот глобально не включён.

Повтор оригинала с тем же request_key возвращает прежний результат. Другие исходные байты под тем же ключом вызывают конфликт. После операционного сбоя OPEN импорт можно продолжить повторной отправкой того же файла/ключа. Прежние OPEN импорты без source receipt требуют явной отмены и нового импорта. Итоговое сохранение не объявляется единой транзакцией всего импорта.

Временное хранилище приватное: каталог 0700, файлы 0600, flock, удаление в finally. Сироты старше часа удаляются только при свободном lock. На узле максимум 8 файлов, перед выделением требуется 1 GiB свободного места; источник ограничен 16 MiB. По проекту действует upload lock; по пользователю/проекту 20 попыток за 10 минут, bounded cache до 256 записей. Это ограничения узла, не распределённая квота кластера.

Для web runtime нужен post_max_size=17M (исходник плюс ограниченный заголовок); настройка внесена в infra/dev-runtime.ini. При deployment требуется её применить к web-процессу. Таймаут чтения HTTP, RSS/CPU и лимит диска контейнера требуют отдельной эксплуатационной настройки.

Подтверждение: [receipt](../verification/raw-source-import-2026-11-15/receipt.json). MySQL: 46 проверок; заголовок: 11; Chromium/HTTP/MySQL: 64. Дополнительно использованы адресные проверки лимитов и парсеров. Подлинность пользовательского источника, внешние API, долгую нагрузку и полную доступность это не подтверждает.

Дополнение безопасности: staging использует проверку приватных путей дляallocation.lock/attempt cache;существующиеsymlink/неприватныеправа/нефайлы отклоняются безисправлениячужихобъектов. Ошибкиchmod/flock/записиquota/flush останавливаютимпорт.12изолированныхпроверок+46rawchain/11header/29privateoperations PASS. ВсеинъекциивсвоёмTMPDIR,рабочийstagingнетронут.

## Сохранность чисел — 23 ноября 2026

Новые операции batch/retained-row используют round-trip JSON для метаданных, строк, агрегатов и replay/manifest hashes, независимо от PHP serialize_precision. Обычные flags (включая PRESERVE_ZERO_FRACTION в durable-пути) и байты при serialize_precision=-1 сохраняются. Успешные HTTP-ответы этих импортов и raw-source endpoint используют тот же lossless-кодировщик. Разные нормализованные строки под одним sequence дают конфликт; одинаковый chunk повторяется при смене настройки точности.

Проверка ограничена двумя строками на fixture: GSC position и GA4 fractional conversion events, signed currency minor units без изменения модели. Проверены реальные MySQL, raw-source HTTP writes/replay и HTTP reads; RAW_SOURCE_REQUIRED остаётся включённым. Это не миллионный импорт, customer export compatibility или эксплуатационная приёмка. Ранее округлённые persisted состояния и отчёты не переписываются и автоматически не восстанавливаются.

### 23 ноября: границы повторных чанков

LargeImportFile и NativeLargeImportFile считают JSON byte budget с round-trip точностью независимо от serialize_precision. Лимиты и исходные bytes/SHA прежние; один файл получает одинаковую partition и при возобновлении после изменения настройки PHP. Проверено на250 строках: array199/51 иcanonical/native envelope64/64/64/58; реальный частичный batch/retained-row возобновлён через raw-source HTTP приprecision3. Это не нагрузочная/клиентская приёмка. Ранее записанные частичные импорты с округлённой partition не переписываются автоматически.

### 23 ноября: GSC-группировки retained rows

Групповой CTR и взвешенная позиция считаются SQL DECIMAL с30fraction digits: редкие ненулевые CTR не обнуляются обычным integer division,position не округляется заранее до6знаков. Это decimal approximation дробей,не обещание бесконечной точности. Integer counts/money остаются decimal strings,GA4 minor-unit иsix-decimal attribution контракты прежние. Нулевой знаменатель остаётсяnull. Проверены3строки GSC и3GA4 черезреальные MySQL/HTTP;не нагрузочная/клиентская приёмка. Сохранённые строки/summary не изменяются.

### 23 ноября: клиентские JSON-ошибки

Некорректные JSON/NDJSON/JSONL bytes (включая invalid UTF8) отклоняются досоздания import state:422 LARGE_JSON_SYNTAX. НекорректныйJSON/UTF8 вframing header отдельно возвращает422 INVALID_SOURCE_HEADER. Ошибки storage/runtime не превращаются вклиентские422. Проверено actual MySQL/HTTP:8bounded profiles,corrected same-key recovery иactual sourceSHA;это неcustomer/provider/load acceptance.
