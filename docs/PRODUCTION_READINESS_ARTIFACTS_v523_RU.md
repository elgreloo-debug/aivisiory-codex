# Production-артефакты v523

Этот документ не разрешает deployment. Он задаёт проверяемый пакет, который должен быть заполнен владельцем инфраструктуры до пилота.

## Deploy и rollback runbook

1. Зафиксировать release SHA, manifest, миграции и SHA-256 образа; создать encrypted backup и проверить его до изменения production.
2. Применить миграции в maintenance window к staging-копии, затем выполнить schema/readiness checks и smoke без реальных списаний.
3. Развернуть образ canary-инстанса, проверить `/health`, login, ACL, очередь, PDF и отсутствие DEMO flags.
4. Переключать трафик только после green checks. Секреты подаются manager-ом, не через source или образ.
5. Rollback приложения выполняется на предыдущий image SHA. DDL не откатывать автоматически: для каждой миграции обязателен отдельный tested recovery plan.
6. Зафиксировать время, операторов, SHA, результаты checks и любые отклонения в audit event.

## Monitoring и alerts

Обязательные сигналы: HTTP 5xx/latency, DB connection failures, queue depth/age, worker crash/retry/dead-letter, backup verify/restore failure, disk/inode pressure, mail failure, OAuth/API quota/error rate, payment webhook/reconciliation mismatch.

Для каждого сигнала нужны owner, severity, канал, порог, runbook URL и тестовая проверка доставки alert. Unknown не равен zero.

## Backup и RPO/RTO

Текущий локальный snapshot зашифрован и проверяется, но не является production DR. Перед пилотом владелец должен утвердить:

| Параметр | Обязательное решение |
|---|---|
| RPO | Максимально допустимая потеря данных по каждой категории |
| RTO | Максимально допустимое время восстановления |
| Хранение | Offsite регион, срок, шифрование, ротация |
| Ключи | Владелец, escrow, ротация, отзыв, доступ break-glass |
| Restore drill | Частота, изолированная среда, измеренные RPO/RTO, evidence |
| PITR/failover | Поддерживаемый механизм и условия переключения |

## Threat model

Проверить и принять: tenant escape/IDOR, CSRF, XSS, SQL injection, SSRF через анализ URL, upload/parser exhaustion, session fixation, OAuth token theft/revocation, webhook forgery/replay, финансовую idempotency, operator privilege escalation, backup/key disclosure, supply chain и logging персональных данных.

## Go/No-Go для пилота

**GO** допускается только при одновременно выполненных пунктах: реальные API/OAuth acceptance; PayPal Sandbox/reconciliation/refunds; сертификация согласованного пилотного scope сервисов/факторов; security review; restore drill; monitoring alerts; terms/privacy/refund/support policy; назначенные owners; written pilot consent.

Любой неизвестный обязательный сигнал, непроверенное восстановление, финансовое расхождение или неподтверждённая достоверность сервиса означает **NO-GO**.
