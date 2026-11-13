# Decline detection: локальная приёмка

Актуальная сводка — последнее дополнение и [фиксированный остаток этапа](DECLINE_STAGE_CHECKLIST_RU.md);предыдущие секции отражают историю проверок.

13 ноября2026; первый кандидат для последовательной локальной приёмки услуг пилота. Это ограниченный критерий корректности, не полная приёмка услуги или изменение полного объёма35/349.

## Дефект и принятое поведение

На supplied history9007199254740993→7205759403792794 прежняя реализация возвращала0alerts. Независимое целочисленное сравнение5×current≤4×previous даёт true. Причина: преобразование большого PHP integer в float до проверки порога. [Исходное воспроизведение](../verification/decline-integer-2026-11-13/before.json), [независимые Python integer oracles](../verification/decline-integer-2026-11-13/independent-oracles.json).

Для decline_detection supplied integer>9007199254740991 теперь отвергается INVALID_NUMERIC_METRIC до преобразования. Небезопасное число не становится молчаливо изменённым наблюдением или ложным отсутствием падения. Отрицательные/нечисловые значения по-прежнему недопустимы. Float-ввод сохраняет прежний контракт конечного неотрицательного значения; эта правка не делает float произвольной точности и не восстанавливает числа, уже округлённые браузером/другим источником. Не обходить guard приведением больших счётчиков к float ради успешного импорта:нужен отдельный точный формат/контракт, если такие данные действительно требуются.

Остальные услуги не меняют свою числовую политику: опциональный safe-integer guard применяется только к decline series. История2–365 записей, календарь, строгий порядок дат, отсутствие интерполяции пропусков, нулевая база, точный decimal20% threshold и declared-quality suppression сохранены.

## Версии и сохранение

Методика этапа precision guard:decline-safe-integers-20261113 (актуальное продолжение ниже). Новые отчёты и recommendations используют новую версию. Старые отчёты не пересчитываются; их чтение сохранено. Старый request key после смены методики требует нового ключа (IDEMPOTENCY_CONFLICT). Отчёты разных методов несопоставимы. Legacy DB fixtures в проверке явно синтетические; пользовательские отчёты не мигрировались, применённыеSQL не менялись.

## Доказательства и остаток

- 80 новых runtime checks и32 новых MySQL assertions EN/RU/UK/UA PASS:unsafe integers,граничные безопасные целые/десятичные/float,atomic refusal,version,replay,legacy read/conflict/comparison.
- 67 прежних threshold/bounds,282 quality/SSR/PDF assertions,42 сохранение/ACL assertions и16 shared gateway checks PASS;6 профильных наборов. Старые проверки изменены только в ожидаемой строке версии; входы/числовые ожидания не ослаблялись.
- PHP syntax5 файлов PASS. Целевые PDF renders из quality-профиля не являются визуальной или PDF/UA приёмкой. Общая регрессия,35PDF,миллионный импорт не повторялись.
- После возобновления MySQL был остановлен,PHP scheduler находился вrestart-backoff. Восстановлены существующие контейнеры без пересоздания БД/томов. Первые Docker exec не исполняли тесты;после healthy MySQL иrestart scheduler воспроизведение и проверки выполнены.

Полный service gate остаётся OPEN:нужны независимое ревью остальных смысловых/качественных ветвей,пользовательские сообщения иполный UI/PDF/ручной объём,длительные нагрузки иподтверждённые реальные ряды при эксплуатации. Источник supplied,не проверенный провайдер;причина падения и бизнес-эффект не доказаны. Полные0/35 и0/349,production off,provider API0. [Receipt](../verification/decline-integer-2026-11-13/receipt.json).

## Дополнение: максимальный сохраняемый отчёт

Допустимые365точек/364decline alerts раньше не сохранялись:REPORT_TOO_LARGE при512KiB. Сам алгоритм отрабатывал корректно. [Baseline](../verification/decline-max-report-2026-11-13/before.json). Теперь ReportBudget допускает2MiB только для локальногоUSER_SUPPLIED_DATA decline_detection текущей методики безprovider execution. Проверяются service/source/version;прочим услугам,AI-import,provider execution и неизвестным identity прежние512KiB. Input/file limits не менялись,отчёты не обрезаются. Метод расчёта иего версия не меняются из-за исправления бюджета хранения.

43 MySQL assertions подтверждают полное сохранение365/364 EN/RU/UK/UA,replay/immutability,ACL иatomic rejection366йточки;отдельный action_plan oversized control сохранил прежний отказ512KiB.13 budget assertions проверяют точную границу+1байт,UTF8 bytes иизоляцию исключения;ещё486 зависимых assertions PASS. Размеры сохранённых отчётов:EN1126907,RU1341194,UK/UA1324435bytes;peak процесса24MiB вэтой синтетической проверке,не гарантия дляproduction.

Доисправления интеграционный профиль воспроизвёлREPORT_TOO_LARGE. Первый прогон послеисправления обнаружил неверное предположение оснастки опорядке JSON keys вMySQL;проверка значений/количества ключей сохранена,повторён только этот профиль. Фикстуры удалены. [Receipt](../verification/decline-max-report-2026-11-13/receipt.json). Максимальный сохранённый отчёт ещё нужно принять вUI/PDF;полный gate не закрыт.

## Дополнение: UI иPDF максимума

Максимальный сохранённый отчёт проверен настоящимиHTTP/Chromium/PDF EN/RU/UK/UA. UI показывал364рекомендации/364findings,ноPDFотказывалPDF_TOO_LARGE (5000строк). НовыйPdfBudget сохраняетэтотобщийпредел,допуская25000строк лишьдлялокальногоdeclineтекущейметодики сUSER_SUPPLIED_DATA безprovider execution. КлассификаторReportBudget общий;егоstorageлимиты13контрольныхпроверок и43MySQLassertions неизменны.

69actualbrowser/API/PDF checks и8read-onlyPDForacles PASS:полныедаты/364recommendationheaders/364methodtags,keyboard,безгоризонтальногоoverflow390/1280. Экспорт234–257страниц,4.05–4.25MB.11budget/766paginationassertions PASS.Перваяошибкаcleanupоснастки исправлена,собственныеоставшиесязаписи/сервер очищены;финальныйcleanupчистый. [Доказательства](../verification/decline-max-presentation-2026-11-13/receipt.json).

Визуальновыборочно просмотреныRUстраницы1/129/257 имобильныйскрин;явнойобрезкинет. ПриэтомостаютсяrawJSON/technicalcodesвконтракте рекомендаций,общиеповторяющиесядействия ибольшойобъёмPDF. Поэтому полнаясмысловая/языковаячитаемость иуслугаНЕприняты. СледующаяP0задача — человекочитаемое представление полей безизменениясохранённыхданных. Human screen-reader/actualSafari/Firefox/PDF-UA остаютсяотдельнымипроверками.

## Дополнение: понятное представление известных полей

RecommendationValueText переводит стандартные состояния local decline в один человекочитаемый текст для HTML/PDF EN/RU/UK+UA: эффект не оценён, трудозатраты требуют оценки, источник не проверен, зависимости не оценены, стоимость неизвестна (не0), статус и источник локализованы. Formatter применяется только к decline_detection/USER_SUPPLIED_DATA и точной известной форме значений. Добавочные/неизвестные поля, реальные0 и иные исполнения сохраняют исходное представление; они не скрываются под общей заглушкой. HTML fallback экранируется существующим renderer.

174 unit/HTML,282 quality regression,89 actual maximum UI/API/PDF и12 read-only PDF oracles PASS. В каждой локали сохранены364 recommendation headers/method tags/cost messages. API до/после вывода совпал, модель отчёта неизменна. Расчёты/версия/SQL не менялись. PDF максимума226–249страниц; общие повторяющиеся действия остаются смысловым пробелом. Технические audit evidence не удаляются.

Выборочно просмотрены RU PDF125 и mobile: известные поля читаемы, явной обрезки нет. Это не полная визуальная приёмка, screen-reader или PDF-UA. Следующий P0-критерий — смысл и конкретность рекомендаций услуги, а не только их формат. [Доказательства](../verification/decline-readable-contract-2026-11-13/receipt.json).

## Конкретные рекомендации по наблюдаемым падениям

Актуальная методика — decline-evidence-advice-20261113. В alert добавлены previous_date и comparison_days: число календарных дней между валидными датами, вычисленное в UTC. Порог и числовая политика не изменились. Рекомендация содержит обе даты, исходные значения и процент; три шага проверяют источник/полноту/семплирование, сравнимость метрики/единиц/настроек и журнал изменений. Причина падения не объявляется установленной, вмешательство в сайт только по этому сигналу не предлагается. Разрывы истории — наблюдаемые концы, не ежедневная интерполяция. Новые данные не превращают прошлое наблюдение в «исправленное» автоматически.

106 независимых semantic checks включают leap-day2/месячный31 interval,точный текст интервала,разные наблюдения,нулевую базу,quality suppression и сохранение precision setting.703 зависимых assertions подтверждают decimal/safe integers,HTML/PDF quality,Store/version/replay/comparison иbudgets. Legacy SQL fixture уточнена для непосредственно предыдущей safe-integer методики. PdfBudget сохраняет25000строк для неё без расширения на provider/import/другие service/source. ПрименённыеSQL и пользовательские отчёты не менялись.

101 actual maximum UI/API/PDF checks EN/RU/UK/UA и12 read-only text oracles PASS:364 разных описания,свои даты/интервалы,все364 headers/method tags/оговорки о неизвестной причине,read-only API. Итог922 checks. Исходная ошибка ключа observations в оснастке и промежуточные артефакты сохранены; одна визуальная правка сделала интервал1 грамматически нейтральным. При text extraction исключены только точные brand/page chrome для фраз через границу страниц; исходный текст не менялся.

Финальные267–296страниц полны, но компактный отчёт и порядок представления рекомендаций требуют отдельной приёмки. Выборочный RU148 без явной обрезки не заменяет полного визуального/assistive/PDF-UA прохождения. Следующие P0-проверки — неоднозначные входы и календарь/timezones, затем нагрузка. Полные0/35 и0/349,production off,provider API0. [Receipt](../verification/decline-specific-advice-2026-11-13/receipt.json).

## Календарь и строгая форма входа

Актуальная методика — decline-strict-input-20261113. Воспроизведены зависимость принятия Gregorian2011-12-30 от host timezone (UTC принимал,Pacific/Apia отклонял) и игнорирование unsupported currency в точках100USD→80EUR. Новая проверка decline использует UTC только для календарной валидности; входные date-only labels не переводятся в другой timezone и не становятся подтверждённой датой источника. Другие series-услуги сохраняют прежнюю ветку.

Root:history,optional _source_context и служебный _input_origin;точка:только date/value. Метрика/валюта/единица/timezone как дополнительные root/point поля не поддержаны и отклоняются INVALID_HISTORY, а не игнорируются. Для origin сохраняется общий контракт:маркер опущен либо USER_IMPORTED;в decline явныйnull больше не исчезает молча до проверки. Неподдерживаемые значения получают INVALID_INPUT_ORIGIN. Маркер и context остаются декларацией пользователя, не аутентификацией провайдера. Условия качества complete/sampled и ограничения2–365/порядок/числа сохранены.

46 новых calendar/schema checks и40 реальных MySQL assertions подтверждают пять host zones,Pacific/Apia,DST,неверные даты/тип origin,unknown fields,неизменность глобальногоtimezone и входа,сохранение дат без сдвига,atomic refusal иsame-key replay после смены host zone.10 зависимых профилей добавляют696 assertions;итог782. Синтаксис12PHP иPythoncompile PASS. Два первоначально упавших профиля сохранены; origin check перенесён доunset с сохранением существующего error code,оснастка уточнена по реальному контракту.

Метод изменён из-за нового acceptance-контракта. Старые отчёты не мигрировались;read/replay conflict/comparison проверены. PDF line budget сохраняется для предыдущих safe-integers иevidence-advice версий,без расширения на provider/import/другиеуслуги. БольшойPDF не генерировался заново:представление иформат результата не менялись;targeted quality-профиль проверил текущие малые экспорты,unit budget — legacy scope. Максимальное сохранение365точек проверено отдельно.

Остаются другие quality/input ветви,нагрузка,компактность/хронология PDF,ручная доступность иреальный источник. Полнаяуслуга не принята. [Receipt](../verification/decline-input-calendar-2026-11-13/receipt.json).

## Origin parity и счётчик оставшегося этапа

После cb3c4f5 зафиксированы8оставшихся локальных задач;прежние исправления не сброшены. Origin parity закрыт первым:1/8 (+1). [Список](DECLINE_STAGE_CHECKLIST_RU.md) отделён от10полных service gates и35/349.

Для текущего local decline USER_IMPORTED теперь получает теже bounded2MiB storage/25000PDF-lines,чтоdefault USER_SUPPLIED_DATA. Ранее признанный marker давалотчёт>512KiB,который нельзя сохранить. Различие source вмодели/rec/БД сохранено;это декларация импорта,непровайдернаяпроверка. Другие service/source,AI/provider execution бюджеты прежние. Визвестных контрактных полях обоих origins общийformatter,аimported source имеет отдельную локализованнуюподпись. Алгоритм/версия/SQLне менялись.

454checks PASS:169runtime/HTML,73MySQL(max/replay/origin conflict/ACL/immutability),202regression,5output guards и5PDF-text. Actual imported RU maximum PDF288страницполон(364headers/method/source labels),неявляетсяполнойвизуальной/PDF-UAприёмкой. Test PDF output поумолчанию не записывается;опциональный путь валидируется ипишется exclusive-create,sealed/outside/existing targets отвергаются доfixture. ПервыйуспешныйPDFсохранён,неперезаписывался. [Receipt](../verification/decline-origin-parity-2026-11-13/receipt.json).

## Независимая quality truth table

Пунктquality_counterexamples закрыт,локальный этап2/8 (+1). Явный fixture содержит12валидныхконтекстов:полнуюматрицу9пар absent/true/false дляcomplete/sample,отсутствиеcontext иcaller-verification контрпримеры.22ошибочныхввода покрывают JSONтипыcontext/flags исмешанныевалидные/ошибочныедекларации. Провереныобаorigins иEN/RU/UK/UA.

1504runtime/HTML и928actualMySQL assertions PASS. Сохраняются3наблюдения/2сигнала иточные-20/-25процентов,дажееслисоветы/findings подавлены. Полнотаtrue не отменяетsampledtrue;неоценённая/отсутствующаядекларация не становитсяподтверждённой. Авторитетныеdata_quality.independently_verified иrec confidence остаютсяunverified дажеприcallerclaimtrue. Содержимоеисходного_source_context может содержатьзаявленияпользователя:это неаттестацияисточника.

Провереныточныеreasons/declaredboolean scope,localizedHTMLwarnings,immutability,replay иatomicinvalidsave. Runtimeправкинепотребовались;старыйorigin proofсохранилактуальныерuntimehashes. НовыеPDF/browser/общаярегрессия не запускались,source/providerAPI невызывались. [Fixture](../tests/fixtures/decline_quality_truth_table_20261113.json),[receipt](../verification/decline-quality-table-2026-11-13/receipt.json). Полнаяуслуга/factor не приняты;следующийлокальныйпункт — concurrent_operations.

## Конкурентные операции decline

Закрыт concurrent_operations: **3/8 (+1)** фиксированного локального этапа. Независимые PHP-процессы против реальной disposable MySQL:48групп по4работника,408проверок,обаorigin иEN/RU/UK/UA. Same-key даёт один create/три replay;конфликтующий payload — один сохранённый вариант иIDEMPOTENCY_CONFLICT без открытой транзакции;разные ключи сохраняют4отчёта. Проверены user/project/tenant isolation,отзыв доступа во время удерживаемого project-lock,запрет replay послеrevocation ивозврат исходного отчёта послеrestore. Observations/quality/source сохранены.

Потерянный результат моделируется отброшенным успешным ответом иповтором durable request_key:новая запись не создаётся. Это не HTTP/network fault injection. Cancel неприменим ксинхронному Store::save:нет durable decline-job/queued/cancel state;отмена запроса клиентом не гарантирует rollback ужеcommit. После неопределённого ответа клиент должен повторить тотже ключ/ввод,не генерировать новый. Длительная нагрузка иHTTP/UI states остаются отдельными пунктами.

Все8собственныхfixtures очищены;PHP/Python syntax PASS. Product-код не менялся;предыдущиеruntime proofs сохраняют применимость. API0,production off,полнаяприёмка0/35 и0/349. [Receipt](../verification/decline-concurrency-2026-11-13/receipt.json). Следующий пункт — bounded_load.

## Ограниченная нагрузка decline

Закрыт bounded_load: **4/8 (+1)** фиксированного локального этапа. Профиль:365точек/364сигнала и364рекомендации,4независимых PHP-процесса наодин project,обаorigin,EN/RU/UK/UA. Наorigin32новыхотчёта,32replay и32ошибочныхзапроса с366точками;всего64сохранения,64повтора,64отказа. Провереныполнота/хронология,source,неподтверждённостьисточника,bytebudget,immutable replay иотсутствие лишнихстрок/открытыхтранзакций. **512worker+10parent=522проверки PASS**;собственные2fixtures очищены.

USER_SUPPLIED_DATA:3.952s профиль,p95save272.762ms,max419.307ms;USER_IMPORTED:3.248s,p95save218.814ms,max332.167ms. Размеротчётов1,318,997–1,622,105bytes,ниже2MiB. КаждыйPHPпроцесс запущен сmemory_limit128M,watchdog90s. Фактическиеpeak allocations сохраненывresults. Это короткийлокальныйпрофиль,неendurance/production SLA;PHPallocation неcontainer RSS/CPU иwatchdog неruntime deadline. PDF/browser/fullregression/API не запускались.

Оснастка исправлена:имя dl конфликтовало совстроеннойPHPфункцией;сохранённыйJSON сравнивается поименованнымчисловымполям,непорядкуключейMySQL. Первыйнеудачныйпрогон иегоcleanup сохраненыотдельно;финальныйпрогон PASS. Product-код не менялся. [Receipt](../verification/decline-bounded-load-2026-11-13/receipt.json). Следующий пункт — comparison_reanalysis. Полнаяприёмка0/35 и0/349,productionoff.

## Сравнение и повторный анализ decline

Закрыт comparison_reanalysis: **5/8 (+1)** фиксированного локального этапа. Независимая fixture задаёт10сценариев:тотже ввод,сдвинутый равный диапазон,разная длительность,выборка,неполнота,частичный context,другой timezone,старая методика,legacy безprovenance иразныеorigins. Обаorigin/EN/RU/UK/UA: **1064проверки PASS**,включая80реальных HTML/PDF-text presentations. Независимые ожидания:3точки,2→0alerts длянового равного периода;разные версии/origins блокируются IDENTITY_MISMATCH,неравные периоды PERIOD_SCOPE_MISMATCH,quality/context имеют точные причины. Неполные данные не подменяютсянулём. Старые версии/отсутствующая provenance проверены наtest-owned in-memory legacy snapshots,не путёмперезаписи истории.

Реальная disposable MySQL:240явныхсохранений;новый анализ получаетновыйID,повтор ключа replay;сравнение/HTML/PDF не добавляютзаписей,исходные отчёты неизменны. Все8собственныхfixtures очищены. Сравнение остаётсяscalar metrics,непроверкой отдельныхдневныхсигналов иникакне доказываетпричинность/исправление:recommendations пусты. Причины/ограничения выведенывHTML иизвлечённомUnicode PDF;это не визуальная/PDF-UA/browser приёмка.

Product-код не менялся. Первоначальныйсбой оснастки (View::report вместо фактическогоView::render) сохранён;послеисправленияцелевойпрогонPASS. SyntaxPHP/fixtureJSON PASS. Предыдущийbrowser proof невыдаётсязановой:JS/View/Text/SavedMetricComparison hashes прежние,ноAPIfile изменён,поэтомуполныйисторическийHTTPрезультат неиспользуетсякакподтверждение текущегоAPI. HTTP/UIstates остаютсяотдельным пунктом. [Receipt](../verification/decline-comparison-2026-11-13/receipt.json). Следующий compact_chronological_pdf. API0,productionoff,полнаяприёмка0/35 и0/349.

## Компактный PDF и состояния интерфейса decline

Закрыты compact_chronological_pdf и ui_error_states: **7/8 (+2)** фиксированного локального этапа. Новый presentation-only DeclinePdfSections применяется только к текущей local/imported методике. Общие одинаковые поля контракта печатаются один раз с явной областью применения; все364наблюдения, ID/проблемы/исправления/шаги и исходное evidence сохранены. Рекомендации сопоставлены с наблюдениями по дате: штатный producer сортирует их по приоритету. Хронологические заголовки удерживаются с началом блока. Другие версии/источники используют прежний exporter;20byte-identical legacy/non-decline PDF пар против f2eb1a1 PASS.

Максимум365точек,обаorigin,EN/RU/UK/UA:40933содержательныхпроверки;новыеPDF187–211страниц против267–296вgeneric control (тотжеpayload,legacy method marker). PDF всё ещё длинный:содержимое не обрезано. Отдельно8PHPпрофилей PASS:pagination766,budget15,Unicode31,contract174,scalar222,context193,MySQL comparison1064. Всего43398PHPassertions. 101реальнаяHTTP/Chromium проверка максимального отчёта/PDF и100финальныхUIпроверок (4localealiases):строгиеошибки/empty/loading/offline,retry послеcommit+потерянногоHTTPответа,одинаковыйключ,фокус/aria/клавиатура/mobile;malformedJSON,HTMLguard иизоляциячужогоотчёта сохранены. API теперь пропускает только allowlisted безопасные коды истории/source-context;JS локализует их,помечаетполе,объявляетошибку иaria-busy. Production/API провайдеров0.

Выборочно визуально просмотрены12финальныхстраницEN/RU/UA,проверенынепустыестраницы,Unicode,/Lang иstructure tree. Это не полная ручная/PDF-UAприёмка. Все20сгенерированныхPDF обратимо упакованы:73,278,227→11,488,718bytes;провереныкаждыйsha256 ичислозаписейархива. Старыеsealedproofs/рабочиеданные/ключи не тронуты. Ownfixtures/server cleanup PASS. [Receipt](../verification/decline-final-local-2026-11-13/receipt.json).

Остался manual_accessibility_pdfua (NEEDS_MANUAL):реальное screen-reader прохождение,Firefox иSafari,полнаявизуальная/reading-order/PDF-UAматрица. Firefox/WebKit launch попробованы:нетbrowserexecutables;Orca отсутствует,Safari/macOSнет. Выполненнаяклавиатурная/выборочнаявизуальнаяпроверка — частичные evidence,не закрытиепункта. Нужен ручной протокол по нижнему чек-листу приёмки,а не API-ключ. Полнаяприёмка0/35 и0/349.

### Остаток ручной приёмки

- Screen-reader: пройти форму с подписью history, ошибки и aria-describedby, загрузку, результат, ссылки экспорта и раскрытие рекомендации; записать браузер, ОС, reader/version, локаль и фактические объявления.
- Firefox и настоящий Safari: пройти тот же маршрут для EN/RU/UA, клавиатуру, mobile viewport, offline/retry и потерю ответа. WebKit/Chromium не считаются Safari-прохождением.
- PDF: восстановить нужные файлы из pdf-evidence.tar.gz в отдельный временный каталог; сверить SHA из pdf-archive-manifest.json. Проверить все страницы, визуальные переносы, structure/reading order, заголовки/артефакты и объявления reader. Сохранить протокол и результат подходящего PDF/UA validator; metadata pdfuaid сама по себе не сертификат.
- Только после фактического прохождения изменить manual_accessibility_pdfua; сейчас статус NEEDS_MANUAL. API-доступ для этого не нужен.
