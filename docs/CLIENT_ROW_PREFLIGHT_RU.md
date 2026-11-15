# Предварительная проверка строк в браузере

15 ноября2026. [Этап](../config/client_row_preflight_stage_20261115.json) **2/2**, [receipt](../verification/client-row-preflight-2026-11-15/receipt.json).

Серверные страницы передают row_limit из политики:10000 при pilotYES, иначе50000 batch/1000000 large. Форма batch считает логические записи через существующие bounded chunks до create и перед append при resume. CSV-переводы строк внутри кавычек не считаются отдельными записями. Отмена чтения закрывает iterator и не создаёт импорт. Для native preflight использует фактические rows, не доверяет rowCount в заголовке.

Большая форма проверяет количество в существующем inspect/hash pass, не добавляет повторный проход. Native stream останавливается на превышении до полного manifest. Сохраняются исходные технические native/canonical лимиты, default Reader.inspect без нового аргумента остаётся совместимым.

Найден отдельный старый обход: batch file-change отправлял readonly POST inspect до submit preflight. Исправлено: реальный File.size проверяется до nativeInfo, фактическое количество native rows — до inspect. Поэтому сверхлимитный выбранный native-файл не отправляет даже этот probe. Перед новым submit прежнее сообщение заменяется статусом обработки, чтобы старая ошибка не маскировала новое чтение.

Сообщения EN/RU/UK и UA alias содержат действующий лимит вместо ROW_LIMIT. Большая форма связывает ошибку с file input и переводит focus на него; batch сохраняет существующий aria-live status. Полную ручную доступность это не закрывает.

## Проверки

31 Node check: CSV с embedded LF, canonical JSON,NDJSON,GSC+GA4 native10000/10001, закрытие iterator, pause, невалидная policy, прежний larger default. Прежние batch reader,large reader26 иsource-file36 профили PASS. PHP-l3страницы/общийtext helper,JSsyntax5файлов PASS.

65 реальных Chromium/HTTP проверок EN/RU/UK/UA: обе формы, CSV/native10001 без POST, controls restored, large field focus, exact10000 достигает create. POST create перехвачен503 до выполнения: это доказательство client gate, не semantic import/DB completion. Последний успешный протокол browser-r4/browser.json, cleanup_errors пуст. Предыдущие r1/r2 выявили readonly inspect bypass; r3 показал ошибку оснастки ожидания disabled fieldset, исправлена проверка :disabled без ослабления ожиданий.

Временный HTTP server/синтетические tenant/project/session очищены. Host Chromium/Playwright уже доступны: новый Docker browser image не собирался. PDF/million/fullregression/реальные API не запускались.

## Остаток

Client preflight можно обойти прямым API. Существующие серверные row caps и принятый файловый CLI preflight независимы. Browser API по-прежнему получает normalized chunks: требуется byte-preserving raw transport с реальным счётчиком, hash, ACL/CSRF, quota и cleanup/resume. Размер исходника не доказывается клиентскими File.size/source_sha256/declared bytes. Полные0/35 и0/349 не повышаются.

Автономность владельцем подтверждена: проходить доступную очередь без повторного запроса «продолжай», обычные технические решения принимать самостоятельно. Production, реальные деньги, внешние публикации и необратимое удаление необходимых данных сохраняют отдельные границы. Это правило исполнения активного запуска, не обещание бесконечной фоновой работы после завершения ответа.


Уточнение 15 ноября: прежний открытый пункт браузерного транспорта закрыт для pilot-only raw path; [контракт, проверки и ограничения](RAW_SOURCE_IMPORT_RU.md). Исторические результаты выше сохранены в своей области.
