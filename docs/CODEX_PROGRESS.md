# Краткий журнал Codex — 10 ноября 2026

## Последний проверенный этап: native JSON в браузерной форме

База Git `206f998`. LargeDataset test-only форма теперь принимает native GSC/GA4 JSON через существующий BatchImportReader. Добавлены bounded 64 KiB slices, проверка всего документа до create, SHA-256, пауза при сканировании/отправке, replay/resume после reload и потери ответа. Native metadata может идти после response.rows. В localStorage сохраняются только идентификаторы, hash и настройки; исходный native header не сохраняется.

Native gates сохранены: исходный файл до 64 MiB в браузере, 50 000 строк, 32 MiB canonical данных, 1000 частей; 500 строк и 200000 raw UTF-8 bytes на часть в reader. Header ограничен 64 KiB, token — 200000 символов/depth64. Сервер сохраняет собственные ограничения и проверяет manifest, source context, период, валюту, полноту файла, ACL/CSRF/owner/project. API добавляет взаимоисключающий `native_json`: исходные числовые записи доходят до PHP без JS-пересборки. Допустимые integral floats GSC по прежнему NativeImport-контракту не объявляются ошибкой; строгий integer rowCount сохраняет отличие 1e0 от 1. Локализация help/errors EN/RU/UA обновлена.

## Проверки и доказательства

[Receipt](../verification/browser-native-upload-2026-11-10/receipt.json), [native Chromium](../verification/browser-native-upload-2026-11-10/browser/browser.json), [canonical Chromium regression](../verification/browser-native-upload-2026-11-10/canonical-regression/browser.json).

- Native reader: 42 assertions PASS; canonical JSON 50 и CSV/NDJSON 26 PASS. Прежний batch reader и >16 MiB native/canonical streaming regressions PASS: общий tokenizer менялся, поэтому эти адресные зависимости перепроверены.
- Native Chromium → HTTP → MySQL: 55 checks PASS. Файл 17 919 159 bytes, 7000 строк, 91 часть; SHA-256 и независимые итоги совпали после lost-ack/reload/resume. Проверены late metadata, неполнота source/factor context, mismatch без записи, pause/confirm-discard, raw integer exponent, локали EN/RU/UK и 390/1280 px. Canonical малый browser regression: 51 PASS; большой canonical файл не повторялся.
- HTTP: 66 PASS; переводы/error mapping: 69 PASS; native MySQL: 35 PASS; прежний native adapter: 26 PASS. Первая HTTP-попытка имела неверное ожидание для допустимого GSC integral float; ожидание перенесено на строго целочисленный manifest rowCount, продуктовая валидация не ослаблялась. JS/PHP syntax, locale-key parity, hashes, scoped secret/link/permission checks — PASS.
- Очищены только собственные disposable datasets/projects, browser sessions и временный PHP server. Полный UI/screen-reader/Firefox/Safari и PDF/UA этим этапом не принимаются. CLI native по-прежнему не поддерживается.

## Сохранённые показатели

[r21](../verification/acceptance-control-2026-11-09-r21/summary.json): 145 bounded/204 unproven из 349; полные **0/35 сервисов и 0/349 факторов**, Production NO-GO. Scoped Workbench saved-mode P2 остаётся 59/59. Новый upload этим не сертифицирует полную услугу или провайдера. Native источник — USER_IMPORTED/unverified, в том числе после успешной загрузки.

Предыдущие доказательства: [native server](../verification/large-native-dataset-2026-11-10/receipt.json), [canonical browser](../verification/browser-json-upload-2026-11-10/receipt.json), [CLI JSON>16MiB/32M PHP](../verification/large-json-array-2026-11-09/receipt.json), [signed attribution+A21/E08](../verification/attribution-signed-2026-11-09/receipt.json). Расчётные методики, DataSet/Analytics/Store/schema не менялись; P2, PDF и 1M NDJSON повторно не запускались.

## Продолжение утверждённого плана

Следующий ограниченный этап выбирать по [очереди](EXECUTION_QUEUE_RU.md): независимые доказательства для оставшихся 204 факторов или адресные semantic/quality контрпримеры native-импортов. Native browser upload/resume в описанной области завершён; дополнительные схемы, полный факторный анализ и масштабирование JSON до миллиона остаются открытыми.

Реальные API/OAuth/платежи/production не подключать. Не объявлять ручную доступность/PDF-UA, retention/RPO/RTO approvals и пилот принятыми по fixtures. Исторические receipts, .local, ключи, backup и рабочие данные сохранять. Один push на этап; следующий крупный этап автоматически не начинать.
