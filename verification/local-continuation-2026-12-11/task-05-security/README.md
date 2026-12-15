# №5. Локальные границы безопасности P05

База 3cf30f0dfb6564a4bbf70ff1dfc8a169025a7647. Изменений на проверенных путях безопасности в 08c242c9 нет. Семь [целевых PHP-профилей](security-static.log) прошли: URL и темы, CSRF, завершение сессии, общая регрессия, связывание проектов, вход и сессии платформы. На одноразовой MySQL 8.4 прошли [37 сценариев ACL](decline_acl_mysql_20261120.json) и [22 сценария безопасности пилота](pilot_security_review_20261116.json). Проверены изоляция отчётов и истории, отзыв членства, задания, PDF и legal hold в объёме тестов.

Команды: PHP 8.3 с zend.assertions=1 для tests/local_security_v242.php, tests/autonomous_csrf_session_v264.php, tests/session_expiry_http_status_v262.php, tests/test_security_regression_v383.php, tests/test_project_link_security_v397.php, tests/platform_auth_v117.php и tests/test_platform_session_expiry_v384.php. MySQL-профили: tests/integration/decline_acl_mysql_20261120.php и tests/integration/pilot_security_review_20261116.php на мигрированной одноразовой схеме.

№5 остаётся открытым. Проверенный набор относится к P05 и указанным общим контрактам. Для полного локального критерия нужно закончить инвентаризацию привилегированных обработчиков, границ загрузок и секретов, затем сверить политику прерывания выполняющихся заданий.
