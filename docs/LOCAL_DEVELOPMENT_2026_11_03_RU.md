# Текущее продолжение разработки — 3 ноября 2026

Этот документ дополняет полный аудит и предыдущие инкременты. Весь план из14
разделов **не завершён**. Production **NO-GO**, полная приёмка **0/35** сервисов
и **0/349** факторов. Новые проверки не повышают эти статусы автоматически.

## Реализовано

### Большие Google JSON

Canonical и contextual Google GSC/GA4 JSON свыше16 MiB читаются потоком.
Reader сначала сканирует весь документ, проверяет синтаксис/число строк/manifest,
затем повторно читает строки пакетами без сохранения всего rows в памяти.
Поддержан provider после response, metadata после rows и глобальный rowCount.
Дубликаты ключей, смешение canonical/native, повреждённый хвост, неподдержанный
provider и чрезмерный header отклоняются до отправки первого пакета.

Ограничения сохранены: файл64 MiB, 50 000 строк, 32 MiB нормализованных данных,
500 строк/пакет и существующие quotas/TTL. Это не миллионный импорт.
Сканирование делает два прохода; UI не объявляет supplied data ответом реального API.

Проверены оба Google формата >16 MiB по19 000 строк с replay, byte budgets,
закрытием reader при отмене итерации и повреждённым входом.
Отдельно реальный GSC-файл19 358 036 байт прошёл JS reader →98 пакетов →PHP/MySQL
→сохранённый отчёт →PDF EN/RU/UA. 107 интеграционных assertions PASS.

Developer benchmark с `node --max-old-space-size=64`: чтение/пакетирование прошло,
heap_used29 343 616 байт, peak RSS186 544 KiB. Это ограничение V8 heap, **не**
64 MiB общей памяти процесса и не браузерный memory certification.

### Независимые факторные ожидания

Добавлена новая вручную посчитанная HTML fixture: два абзаца, два современных
изображения, отдельные metadata и query URL; новые наборы dataset/HTTP с ручными
ожидаемыми суммами, весами, p75 и redirect chain. 195 assertions покрывают58
уникальных ранее частичных факторов. Контрпримеры различают пустой и отсутствующий
alt, duplicate title, ноль и отсутствие timing, неполный dimension, неверный
Location, restrictive robots, отсутствующие данные и duplicate rows.

Ledger: `verification/native-stream-factors-2026-11-03/factor-oracles.json`.
Каждая запись остаётся `fully_accepted=false`: это bounded observations,
а не принятие полного смысла фактора, его реального источника и всей цепочки
recommendation/UI/PDF/recheck. Остальные291 по-прежнему требуют источников,
спецификации алгоритмов и реализации.

### Журнал состояния проекта

Миграция050 добавляет project_lifecycle_events. Теперь всего44 миграции:
001–032,039–050; пропуск033–038 сохранён.

Архивация/восстановление и audit insert выполняются одной транзакцией.
Повтор уже выполненного действия — успешный no-op, без дубликата события.
Restore не стирает историю предшествующей архивации. Сохраняются actor ID,
тип перехода, before/after timestamp и прежний/новый archived_by ID, время UTC.
Email/hostname/секреты в событие не копируются.

`/project-history?project_id=ID&lang=...` — read-only EN/RU/UA, owner/admin
с действующим project/tenant membership; cursor pagination20 строк. Ссылки
добавлены в dashboard и архив. Member/guest/revoked/cross-tenant доступ запрещён.

Проверки:16 интеграционных,12 UI и20 реальных HTTP checks PASS. Проверен rollback
состояния при недоступной audit-таблице без выдачи SUPER и ослабления MySQL.
Это append-only API приложения, **не** tamper-proof storage. Таблица намеренно
не имеет каскадного удаления исторических записей. Политика retention/legal hold,
физическое project/account deletion и аудит других операций ещё не завершены.

### Базовая структура tagged PDF

ServiceWorkbench PDF теперь содержит StructTreeRoot, Document/H1/P elements,
MCR/MCID, ParentTree, StructParents, порядок чтения, язык документа и metadata title.
Один абзац сохраняет один structure element при переносах между строками/страницами.
Повторяемые шапка/номер страницы и пустые layout-строки помечены Artifact.

Получены35×3 сервисных PDF и4 многостраничных fixtures. Независимый pypdf проверил
109 документов: ссылки parent tree, покрытие всех marked text spans, отсутствие
дублирующихся MCID, извлечение Unicode и связность многостраничных абзацев.
Poppler проверил237 страниц — текст не выходит за границы листа.
Просмотрены contact sheet первых страниц35 RU-сервисов и образцы GSC RU/UA.

**PDF/UA не сертифицирован.** Полный heading/list/table semantics, validator,
screen-reader и визуальная приёмка всех страниц/локалей остаются открытыми.
При просмотре видны прежние английские рекомендации и технические поля;
полной локализации всех PDF пока нет. PageSet PDF этим инкрементом не изменялся.

### Корректировки выручки и дробные события GA4

Canonical/CSV/Google adapters принимают отрицательную net revenue в integer
minor units валюты. USD/JPY/KWD и защита от потери валютной точности сохранены.
Это supplied adjustment, а не PSP refund и не движение средств в кошельке.

GA4 conversions/keyEvents принимают неотрицательные значения до6 знаков после
запятой. AttributedCount складывает целую и дробную части отдельно, делает перенос
и проверяет точность представления результата. Непредставимые значения, лишняя
ненулевая точность и переполнение отклоняются вместо округления.
Целые исторические counts и totals продолжают поддерживаться.

Sessions и converted_sessions остаются целыми. Дробные events не подставляются
в session conversion rate. Независимые0.1+0.2=0.3 и10 000×0.000001=0.01 проверены.
CSV/PDF сохраняют дробную точность; новые ошибки локализованы EN/RU/UA.
Batch aggregation защищает обе границы signed totals и откатывает receipts/row keys
при ошибке. Числовая модель раскрывается в detail.numeric_model отчёта.

Проверки:18 PHP signed money,24 PHP exact count,13 JS signed money,12 JS attributed
count и17 MySQL persistence/replay/export/overflow assertions PASS.
Это не реализация всех моделей межканальной/каузальной атрибуции.

## Evidence и воспроизведение

- `verification/native-stream-factors-2026-11-03/`: PHP regression/lint,195 factor
  expectations,107 large-file integration assertions,16 lifecycle checks,
 17 adjustment checks, migrations/schema/operations и HTTP.
- `verification/tagged-pdf-2026-11-03/`:109 PDF, structure-checks.json,
  geometry-checks.json и отдельный generated service evidence.
- `scripts/verify_native_stream_and_lifecycle.py`: воспроизводимая актуальная
  PHP/MySQL регрессия с сохранением исторических evidence.
- `tests/check_tagged_pdfs.py`: независимый developer pypdf check.
- `tests/check_pdf_geometry.py`: Poppler boundary check и контактные листы.
- Новые developer dependencies не добавлены в продукт: стек остаётся PHP/MySQL,
  Apache, Bootstrap и vanilla JS; Node/Python используются только для проверок.

Исторические verification остаются прежними; текущие generated results сохраняются
отдельно. Прежние успешные попытки до PDF/GA4 изменений сохранены в attempt-*.

## Что ещё мешает завершить весь план

Локально остаются полная семантика/цепочки35 сервисов и349 факторов, миллионные
наборы/full dimensions/recommendations, удаление аккаунта/проекта и legal hold,
весь интерфейсV8.13/accessibility, PDF/UA, актуальные продолжительные fault/soak,
полноценные operator reconciliation/disputes и operational automation.

Для реальной интеграционной приёмки нужны Google Cloud OAuth configuration,
разрешённые GSC/GA4 resources, PayPal Sandbox configuration, реальные обезличенные
данные; для коммерческой готовности — принятые затраты/цены/условия/retention/RPO/RTO.
Секреты в окружении не настроены. Пилот/live/deployment не выполнялись.
Доступы не запрашиваются через открытый чат; ключи должны настраиваться в окружении.

Итоговая PHP-регрессия:423 PASS,0 FAIL,0 BLOCKED_ENV; lint833 PHP-файлов без ошибок.
Ещё3 GA4 PDF с дробными/отрицательными метриками прошли независимые parser/Unicode
проверки на EN/RU/UA. Исходный набор109 PDF/237 страниц сохранён отдельно.
