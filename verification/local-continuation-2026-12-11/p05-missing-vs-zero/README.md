# P05 №6 — отсутствие ряда и измеренный ноль

База `47b29614`. Импорт Decline теперь требует массив `history`. Файлы с отсутствующим полем, `null`, объектом вместо массива или пустым массивом отклоняются до изменения черновика. Ряд с двумя наблюдаемыми нулями пригоден для расчёта.

[До исправления](before.log) — файл без поля `history` проходил предварительную проверку. [Проверка Chromium](browser.json) — 456/456 через `python3 tests/browser_decline_form_contract_20261117.py --out verification/local-continuation-2026-12-11/p05-missing-vs-zero` после локального экспорта схемы. Синтаксис JavaScript проверен командой `node --check public/assets/js/service-workbench.js`.

- [Сквозной Chromium → HTTP → MySQL](browser.jsonl) — на EN/RU/UA форма требует заполнить ряд. Двенадцать неверных файлов отклонены без изменения черновика. Три импорта ряда 0 → 0 сохранили две точки, ноль сигналов и отсутствие рекомендаций.
- `php tests/integration/decline_protocol_http_20261117.php` — [280/280](http.json). API без сохранения отклоняет отсутствие ряда. API сохранения оставляет пустой отчёт в состоянии NEEDS_DATA без измерений. Ряд 0 → 0 принимается обоими путями.
- `php tests/integration/decline_input_quality_matrix_20261117.php` — [1050/1050](quality.json).
