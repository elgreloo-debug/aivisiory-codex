# Следующие работы после v513

Статус NO-GO. Источник: LAUNCH_BLOCKERS.md и verification/v513/*MATRIX*.csv.

1. Согласовать конкретные коммерческие cost/price/TTL/quotas и разрешённый набор API/sandbox отдельно; секреты вводить только в безопасные environment settings. До этого real calls/charges остаются закрыты.
2. Реализовать совместимую связь сохранённого Workbench-отчёта с job/quote/confirmation/reservation/settlement/release, на отдельных DEMO фикстурах без изменения текущих production prices. Принять конкуренцию/replay/refund/timeout и UI.
3. Для каждого из 35 сервисов закрыть все branches, источник, recommendations/recheck, persisted client/PDF и billing. Проверенные local reads не повышать до complete.
4. Для каждого из 349 факторов составить независимо проверяемый dataset и expected output, сверить алгоритм с точным требованием, данные/uncertainty, evidence/recommendation, storage, UI/PDF/ACL/cost и recheck. Начать с 38 фактически выдающих локальные наблюдения, затем с доступных imported/cross-page sources. Отсутствующие источники не заменять эвристическим PASS.
5. Закрыть provider-native import variants и единый metadata/JSON-LD/evidence pipeline, versioned score/recheck comparability; не добавлять ещё один global score.
6. Перенести approved design на остальные страницы совместимо с текущими обработчиками, завершить browser mobile/a11y/localization и PDF visual acceptance.
7. После отдельного разрешения выполнить реальные provider/PayPal sandbox tests, затем pilot и измерение затрат. Production deployment требует отдельного решения GO и разрешения.

Локальные исправления v513 продолжать из текущих исходников, не из старых deliverables. Исходный архив/промпты/V8.13 и исторические evidence сохранять.
