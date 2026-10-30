# Эксплуатацияv518

Базовые инструкции: OPERATIONS_v517_RU.md. Новых миграций нет, всего41.

/admin/refunds: searchq поID операции/клиента илиemail; state=actionable/all/CHARGED/REVIEW_REQUIRED/CANCELLED; page по20операций. Журнал выбраннойoperation_id: audit_q по причине/автору/действию и audit_page по20. Фильтры валидируются; текущие enabled/роль проверяются вБД. Auditor читает. Толькоowner/operator могут изменять сTOTP/CSRF/подтверждением. Cancelled/полностью refunded UI — чтение.

Аудит: run_increment_v518.py внутриrunner; browser: bash scripts/run_browser_audit_v518.sh; final: check_final_v518.py внутриrunner. Worker/load не менялись; длительную production-нагрузку это не заменяет. Историческиеevidence сохранять. Не удалять .local, архивы илиMySQL volume.

Оставшиеся задачи и ограничения:AUDIT_v518_RU.md. Production/API/PayPal не включены.
