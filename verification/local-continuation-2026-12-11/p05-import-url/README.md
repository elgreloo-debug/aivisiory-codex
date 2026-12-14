# P05 №6 — точный URL и часовой пояс в импортируемом файле

База `4b78fae9`. Форма отклоняла допустимые URL с заглавными буквами в схеме, хотя сервер их поддерживает. Проверка формы теперь принимает HTTP(S) без учёта регистра. Сам адрес не преобразуется. Точная проверка синтаксиса URL и допустимости часового пояса по-прежнему выполняется на сервере.

- [До исправления](before.log) — Chromium отклонял допустимый `HTTPS://`.
- [Форма Chromium](browser.json) — 320/320, включая заглавную и смешанную схему и отказ для FTP.
- [PHP](server.log) — 208/208 для синтаксиса, идентичности URL и календаря.
- [Файл → Chromium → HTTP → MySQL](import-http.jsonl) — на EN/RU/UA сервер отклонил неверное экранирование URL и неизвестный часовой пояс. Все три исправленных отчёта сохранили исходный адрес `HTTPS://Example.test/Article%2fPath?x=1`, зону `Europe/Kyiv` и один сигнал.

Команды — `node --check public/assets/js/service-workbench.js`, `python3 tests/browser_decline_form_contract_20261117.py --out verification/local-continuation-2026-12-11/p05-import-url` с локальным экспортом схемы, `php tests/decline_content_url_20261115.php` и `php tests/decline_content_calendar_20261115.php`.
