# AIVisiory v436 — исправление тестов 27.10.2026

Исходный архив: AIVisiory_FULL_PROJECT_v436(1).zip.

Исправлены тестовые фикстуры и ожидания:
- v413: добавлено согласованное количество nearby_answer_candidates для B19.
- v414: добавлено nearby_answer_candidates, включая согласованное значение в NEEDS_REVIEW-сценарии B19.
- v367: добавлен фактический total headings, необходимый для доказательности G14.
- v421: при нуле H1 и отсутствии total headings B04 корректно NOT_MEASURED, а не OBSERVED.

Алгоритм FactorEvidence.php не изменён: отсутствие данных не должно превращаться в OBSERVED.

Результат scripts/run_php_unit_with_environment_report.py: 353 PASS, 0 FAIL, 19 BLOCKED_ENV (DOM, mbstring).
Результат scripts/static_contract_gate_v436.py: static_pass=true.
Реальные API, MySQL, браузерные тесты не выполнялись. Production readiness НЕ подтверждена.
