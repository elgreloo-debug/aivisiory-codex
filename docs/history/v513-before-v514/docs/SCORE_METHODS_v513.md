# Существующие score/coverage методики v513

Новый global score не добавлен. Источник аудита: src/Seo/PageScore.php, src/Seo/FactorCoverageSummary.php, src/Audit/DiagnosticReport.php, src/ImpactCalculator.php и локальные processor-метрики.

| Метод | Формула/версия | Пропуски и сопоставимость | Что не доказывает |
|---|---|---|---|
| PageScore | html8-v1; http_status 20, title 15, meta_description 10, h1 15, canonical 10, image_alt 10, html_lang 10, viewport 10; сумма earned PASS weights | Missing check → NOT_CHECKED; если possible<100, score=null/INCOMPLETE. ImpactCalculator требует совпадающий score_version | Только восемь HTML-checks; не SEO ranking, E-E-A-T, AI visibility или прогноз роста |
| FactorCoverageSummary | Количества OBSERVED/NEEDS_REVIEW/NOT_MEASURED среди 349, по категориям/источникам | Неизмеренные не становятся PASS; certified_count=0 | Это охват evidence, не quality/ranking score |
| DiagnosticReport | score_method=NO_GLOBAL_SCORE_FROM_INCOMPLETE_DATA; версии diagnostics сохранены | Comparison отклоняет несовместимые версии и отсутствие evidence | Нет нового искусственного интегрального балла |
| Imported observations | CTR clicks/impressions, weighted position, supplied AI mention rate, nearest-rank p75 CWV, source-specific counts | Период/источник/units раскрываются, пустые источники остаются unknown/null; lab отделён от field | Доля предоставленной выборки не равна глобальной AI visibility или причинному росту |

Полная независимая методическая приёмка всех score thresholds/weights на реальных datasets НЕ выполнена. PageAnalyzer содержит унаследованные ориентиры длины metadata/H1, их нельзя называть официальными факторами Google. Диагностическую readiness и реально наблюдаемые результаты отображать отдельно; цены/ожидаемую выручку не выводить из этих чисел.

Дополнительные унаследованные эвристики LocalDataProcessors: CTR opportunity использует порог 0.03 и priority_score=impressions×(0.03−CTR); ranking opportunity — impressions/position для выбранного диапазона позиций; decline alert порог −20%. Это сортировочные эвристики предоставленной выборки, не обещанный CTR, официальный Google сигнал или ожидаемый доход. Их подформулы не имеют отдельного method-version field и требуют версионирования/содержательной проверки перед сравнением исторических результатов. Этот пробел не скрыт новым global score.
