# Финансовая проверка v513

Архитектура pay-as-you-go USD и $10 minimum top-up сохранена. 70% — целевая маржа, не доказанный результат. verified_fixed_prices.json по-прежнему не содержит разрешённых цен; ExternalIntegrationPolicy APPROVED остаётся пустым.

Прошли root quote/reservation/settlement/refund/replay tests, actual MySQL wallet/top-up/concurrency, 8-way callback race, exact-cent reconciliation, HTTP CSRF/ownership и disposable restore. Evidence: verification/v513/final/wallet_*, topup_concurrency.json, race_verify.log и php-tests-final.json.

Workbench reports остаются NOT_BILLABLE, charged_cents=0 в billing description. Исправлен clean quote endpoint. Это описание gate, а не реализация report → linked job. Полный Workbench report-to-billable-job путь не принят и должен быть реализован/проверен до платного запуска. DEMO prices и моки нельзя использовать как проверенную себестоимость. PayPal и реальные платежи не вызывались.
