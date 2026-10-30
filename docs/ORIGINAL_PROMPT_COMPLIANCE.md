# Соответствие исходным требованиям v513

Неизменные SHA-256:

- PAGE_ANALYSIS_REQUIREMENTS_SOURCE.txt: `e4b9b25fc3a2ded36ef3e25797e67e46241d4ce96253c232c0343f7d34e858dc`.
- FINAL_MASTER_PROMPT_2026-10-28_SOURCE.txt: `5f800dd24c1ce2dfc79816c3c8fb6d33082167131515fb9d1b6a3e078a9f0b84`.
- design/AIVisiory_PUBLIC_SITE_DESIGN_PROTOTYPE_v8_13.html: `d97a0fb800e9ce5e420336880fe277a5dc29b962be21c706c9150b9aec230baf`.

Сохранены стек, все 35 services/349 rows, один интерфейс, языки, финансовые правила, история и миграции. Более поздний прямой запрет трёх режимов имеет приоритет над историческим разделом master prompt; исходный текст не редактировался.

| Требование | Статус |
|---|---|
| Целостность исходных требований/V8.13 | PASS hash check |
| Сохранение исходного функционального состава | Файлы/реестры сохранены; подробная file matrix; полная функциональная сертификация не выведена из inventory |
| Изолированный PHP/MySQL/Apache/phpMyAdmin/browser | PASS текущего локального стенда |
| Миграции/повтор/restore/concurrency/security | PASS перечисленных bounded сценариев |
| Все 35 локальных service paths и browser reads | PASS ограниченных DEMO/input сценариев |
| Полная приёмка 35 сервисов | BLOCKED/NOT_RUN, 0 certified |
| Сохранность 349 factor entries | PASS actual MySQL roundtrip |
| Полная приёмка 349 факторов | NOT_RUN; 311 NOT_MEASURED в конкретном HTML input, 38 локальных observations |
| Утверждённый дизайн | Главная восстановлена, screenshots; остальные страницы NOT_RUN visual acceptance |
| Минимум $10 / 70% target margin | Правила сохранены; фактическая margin UNKNOWN |
| Реальные providers/payments | BLOCKED отдельным разрешением, не включены |
| Коммерческий запуск | NO-GO |

Матрицы с row-level evidence: verification/v513/FACTOR_349_STATUS_MATRIX_v513.csv и SERVICE_35_DEVELOPMENT_MATRIX_v513.csv. Наличие ID или generic class не считается выполнением требования.
