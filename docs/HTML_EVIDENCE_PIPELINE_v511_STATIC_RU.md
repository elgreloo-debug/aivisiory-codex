# HTML evidence pipeline v511 — статический контракт

**Состояние: `STATIC_ALIGNMENT_PARTIAL`, проверки не запускались.**

`LocalPageAnalyzer` и `PageSet\PageFeatures` теперь используют общий `Seo\HtmlEvidenceInput` для URL и HTML: HTTP(S) URL без userinfo/control characters, URL до 2048 байт, непустой HTML до 1 MiB. Одиночный путь строит диагностические проверки и видимые поля страницы; PageSet извлекает основной текст по выбору `main`/`article`/`body`, fingerprint и ссылки из предоставленного HTML. Методы извлечения остаются разными и versioned; единый алгоритм visible text, title/H1/meta/JSON-LD и одинаковый URL/provenance pipeline ещё не создан.

`LocalPageBundle` проходит через `LocalPageAnalyzer`, затем добавляет `DiagnosticReport`; Workbench использует bundle для выбранной страницы. PageSet сейчас строит собственный report. Общее входное ограничение не означает равенства наблюдений или факторных результатов.

Не заявлять ползучесть сайта, измерение browser-rendered DOM, полноту обхода, внешнее подтверждение, факторный PASS или визуальное совпадение. Следующий статический шаг — вынести общий immutable DOM/evidence DTO и согласовать правила извлечения с раздельными version bump; после этого требуются unit/fixture, parity и regression проверки.
