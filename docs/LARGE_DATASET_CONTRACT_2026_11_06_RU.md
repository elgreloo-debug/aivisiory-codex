# Большие предоставленные наборы — локальный контракт

Отдельный `LargeDataset` не повышает лимиты обычного BatchImport и не меняет старые отчёты. Функция по умолчанию выключена: нужны AIVISIORY_ENV=test и AIVISIORY_LARGE_DATASET_ENABLED=YES. Production, внешние API и платежи не приняты. Браузерный CSV/NDJSON/canonical JSON upload описан вBROWSER_UPLOAD_2026_11_06_RU.md.

## Хранение и квоты

Поддержаны нормализованные GSC/GA4 строки: до1000000строк,256MiB нормализованных данных,500строк/512KiB на часть,4096частей. Сохраняются все нормализованные строки, не только20preview. На пользователя — не более2 наборов, из них не более1 OPEN. Создание и append транзакционные; dataset/chunk/identity и первичный курсор индексированы. Миграция054 создаёт3 отдельных таблицы; прежние SQL и ограничения50k/32MiB не изменены.

Владелец набора и действующий доступ к проекту проверяются при каждой операции. Другой участник проекта не получает данные автоматически. Нормализация, периоды, валюты, signed revenue, точная дробная атрибуция и секретные поля проверяются существующими Analytics/Input. Неизвестные столбцы отклоняются. Дубликат идентичности между частями откатывает всю часть; идентичный replay безопасен, изменённый конфликтует. Finish сверяет число строк, частей и заявленный hash; OPEN нельзя читать как завершённый источник.

## Файлы и CLI

`LargeImportFile` читает CSV, NDJSON/JSONL или канонический JSON-массив объектов строк потоком. Лимиты:256MiB файла,64KiB одной исходной записи; поддержаны UTF-8/BOM, CRLF, quoted multiline CSV и EOF без LF. Для JSON допустим только верхнеуровневый массив непустых объектов: `[ { ... }, { ... } ]`. Объект `{ "rows": [...] }` не поддержан; native Google envelope теперь имеет отдельный bounded путь CLI (см. NATIVE_CLI_2026_11_10_RU.md), а не переименовывается в canonical rows. JSON-запись имеет не более15 вложенных контейнеров (совместимо с `json_decode(depth=16)`); внешний массив файла в этот счётчик не входит. Не более500 строк и примерно400000 сериализованных байт в выдаваемой части reader; серверный512KiB лимит сохранён. Reader не заменяет семантическую проверку append. CLI считает SHA-256 исходного файла и повторно сверяет hash именно прочитанных байтов, включая BOM и whitespace. Изменение источника не завершается успехом.

Пример запуска в подготовленном локальном PHP/MySQL окружении, с уже настроенными приватными переменными БД:

```bash
AIVISIORY_ENV=test AIVISIORY_LARGE_DATASET_ENABLED=YES php scripts/import_large_dataset.php --file=/private/source.ndjson --service=gsc --metadata=/private/period.json --tenant=1 --user=1 --project=1 --key=0123456789abcdef0123456789abcdef
```

Метаданные: `{ "start":"2026-10-01", "end":"2026-10-31" }`; для GA4 обязательна currency. CLI использует семь параметров в форме `--name=value`. Повтор с тем же ключом, источником и метаданными возобновляет части; changed-source replay конфликтует. Структурная ошибка файла, обнаруженная preflight, не создаёт набор. Ошибка семантической проверки append или сбой после create может оставить OPEN для явного возобновления или удаления; автоматического удаления источника нет. Повреждённый или лишний хвост JSON, незавершённые строки/контейнеры и trailing comma отклоняются. Неполные данные нельзя читать через summary как завершённый источник. Параметр `--file` также принимает `/private/source.json`; включение test-only gate и права доступа не изменены.

## Локальный HTTP

`/aivisiory/api/large-datasets` требует действующую сессию. POST требует JSON и CSRF, тело ограничено600000байт; неизвестные поля отклоняются. GET: status/summary/rows/groups/factors. POST: create/append/finish/erase. API также выключен без test-флага. Hash от API-клиента остаётся предоставленным утверждением; это не подтверждение подлинности провайдера.

Rows — индексированный курсор row_no, не OFFSET. Groups: GSC query/url/device/country; GA4 url/channel; до50 групп, бинарный строковый курсор, SQL timeout10с. Финансовые суммы и дроби в группах возвращаются точными decimal-строками, чтобы клиент не потерял разряды. Поля all не подтверждают реальный dimension coverage. Группировка больших наборов может потребовать полного сканирования и не является production SLO.

По всему завершённому набору, а не preview, рассчитываются существующие факторы K01–K04 или H25/H27/H31/O13. Пропущенные converted_sessions дают NOT_MEASURED и null; события не подменяют converted sessions. Это расширение источника для8 уже известных факторов, не8 новых принятых факторов. Полный факторный анализ349 не реализован этим модулем.

## Удаление и эксплуатация

Erase требует точного подтверждения DELETE LARGE DATASET, проверяет legal hold и атомарно сохраняет отдельный audit event. Confirmed project purge учитывает родителя/строки/части, блокирует OPEN, сохраняет чужой проект; UI показывает отдельную локализованную категорию сохранённых данных. OPEN также блокирует закрытие аккаунта. Срок автоматического retention для больших наборов не назначен.

Миллионный сценарий прошёл на реальной локальной MySQL:1000000строк,2000частей,113888890байт исходника и144890890байт нормализованных данных, около93с. CLI memory_limit96MiB; peak6MiB относится к родительскому тесту, а не измерению памяти дочернего CLI. Проверены resume, точные агрегаты/разрез, факторы, первичный индекс курсора и удаление собственных данных.

Открыты: canonical/native JSON этого масштаба, большой UI/PDF, все факторные ветви, concurrency/fault soak и production resource/cost gates. Legacy encrypted snapshot сохраняет лимит64MiB. Новый потоковый backup/restore локально проверен на архиве338MB и1Mfixture rows; контракт STREAM_BACKUP_CONTRACT_2026_11_06_RU.md задаёт ограничения1GiB/4MiB-record. Offsite/PITR/productionRPO/RTO по-прежнему не приняты. Текущий тест не выдаётся за полную приёмку сервисов GSC/GA4 или production.

## Актуальный интерфейс и ошибки

Локальная страница `/large-datasets` поддерживает listing текущего владельца/проекта, summary, rows, groups, factors и подтверждённое erase. Доступна потоковая загрузка CSV/NDJSON/JSONL через страницу; порядок и доказательства — BROWSER_UPLOAD_2026_11_06_RU.md. API принимает `lang`, ошибки содержат прежний машинный `error` и безопасные локализованные `message`/`language`; en/ru/uk, alias ua → uk. Авторизация, CSRF и test-only gate сохранены. Проверки: `verification/eight-tasks-2026-11-06/`; 80 Chromium-проверок двух форм не являются полной UI-приёмкой. Лимиты 1M строк/256 MiB, 500 строк/512 KiB chunk, 4096 chunks не изменены.


## Проверка canonical JSON от9 ноября2026

[Доказательства](../verification/large-json-array-2026-11-09/receipt.json):45 parser assertions,14 CSV/NDJSON regression,19 реальных CLI/MySQL assertions. Файл18009896 байт (>16MiB),7000 допустимых длинных GSC строк,46 частей. ПриPHP memory_limit=32M peak_allocated_bytes=8388608;SHA иитоги7000clicks/14000impressions/CTR0.5/position3 совпали. Первая/последняя строка сохранены полностью,chunk replay не удвоил итог,другой владелец/проект не получил доступ. GA4 JSON сохранил отрицательную выручку иsix-decimal event totals;unknown converted sessions осталисьnull. Unknown columns отклоняются.

При ошибочном хвосте после501-й исходной строки первые500 ранее принятых строк остаютсяOPEN;finish не выполняется,summary даётLARGE_INCOMPLETE. Это намеренное сохранение частичных данных,а не автоматическое удаление. Тест удалил только собственные временные файлы иdisposable fixtures.

Проверка относится кCLI canonical JSON. Canonical JSON теперь дополнительно поддержан браузерной формой: [браузерный контракт](BROWSER_UPLOAD_2026_11_06_RU.md). Native envelope теперь поддержан в браузерной форме с прежними 50k/32MiB/1000 gates (этап ниже). Масштабирование всех видов JSON до миллиона строк, полный факторный анализ и ручная приёмка остаются отдельными задачами. Прежний миллионный NDJSON иPDF не повторялись.

## Native API: локальный этап 10 ноября 2026

Серверный create теперь принимает `metadata.native={header,rows}`; header содержит исходный provider/period/request_context/response с пустым response.rows, rows — полное число строк файла. Native append передаётся исключительно как `native={header,rows,file_rows}`; смешивание с rows/csv/json_rows отклоняется. Header, период, валюта и контекст повторно проверяются NativeBatchImport. Finish требует ровно заявленное число строк; частичный файл не завершается. Повтор части проверяет digest, строки сохраняются полностью.

Для native сохранены прежние ограничения: 50 000 строк, 32 MiB нормализованных данных, 1000 частей, 500 строк/512 KiB на часть и bounded header 64 KiB. Это не повышение native gates до миллиона строк. Исходный SHA — заявление загрузчика, не независимое подтверждение провайдера. Source context, включая неполноту, передаётся в summary и evidence; подлинность, права владельца и свежесть провайдера не подтверждены. Browser native теперь принимает: [браузерный контракт](BROWSER_UPLOAD_2026_11_06_RU.md). CLI native теперь принимает исходный envelope: [контракт](NATIVE_CLI_2026_11_10_RU.md). [Доказательства](../verification/large-native-dataset-2026-11-10/receipt.json).

Браузерный native transport `append.native_json` — строка исходного JSON `{header,rows,file_rows}` до 200000 bytes, декодируемая PHP с JSON_BIGINT_AS_STRING после проверки доступа. Она взаимоисключается с native/rows/csv/json_rows. Существующий объектный append.native сохранён. Сервер проверяет исходные numeric types самостоятельно: например, manifest rowCount=1e0 не становится integer после JS stringify. Допустимость GSC integral floats определяется прежним NativeImport::count; этот этап не меняет её. [Browser proof](../verification/browser-native-upload-2026-11-10/receipt.json).

## CLI preflight и JSONL: 10 ноября 2026

Перед подключением БД и create CLI валидирует metadata и полностью проходит файл существующим bounded reader. Inspect возвращает SHA-256 именно прочитанных bytes, число строк и частей, проверяет chunk cap. Прежний hash_file проход заменён поточным parse+hash; дополнительного третьего прохода нет. Затем файл читается для append, а hash/rows/chunks повторно сверяются перед finish. Неверный синтаксис в конце файла, EOF/quotes/depth/record limits, неподдержанная форма и пустой файл не создают OPEN dataset и не расходуют квоту наборов.

`.jsonl` поддержан как alias NDJSON; BOM/CRLF и отсутствие финального LF сохраняются в исходном hash. Семантическая валидация строк, неизвестных колонок, aggregate budgets и дубликатов по-прежнему выполняется серверным append. Это не утверждение об отсутствии OPEN после любого возможного сбоя или семантической ошибки. Прежние незавершённые данные автоматически не удаляются. Native CLI теперь поддержан отдельным reader с прежними native gates: [контракт](NATIVE_CLI_2026_11_10_RU.md).

[Доказательства](../verification/cli-import-preflight-2026-11-10/receipt.json):39 actual CLI/MySQL,45 JSON reader и14 CSV/NDJSON assertions PASS. Текущий CLI regression — малый профиль1001 длинная canonical строка плюс1001 JSONL строка,PHP32M, replay/changed-source conflict и отрицательные/дробные GA4 значения. Исторический18MB и1M profiles не повторялись и не выдаются за новую проверку preflight на этих объёмах. Старый invalid-tail OPEN/500rows outcome заменён новым no-create contract; исторические receipts сохранены.

## Native CLI

[imports:native-cli закрыт локально](NATIVE_CLI_2026_11_10_RU.md): auto-detection native JSON root, поздние metadata, bounded parse/hash preflight до create, GSC/GA4 иreplay. Native source64MiB/50krows/32MiB canonical/1000chunks не повышались. Canonical CSV/NDJSON/JSONL/JSON пути сохраняются;39 canonical CLI regression повторены. Полная приёмка услуг/факторов остаётся отдельной.
