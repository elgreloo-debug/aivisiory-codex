set -eu
sessions=$(mktemp -d)
for test in workspace_return session_options account_policy_v269 platform_auth_v117 test_platform_session_expiry_v384 session_expiry_http_status_v262 autonomous_csrf_session_v264 dashboard_navigation_v203 dashboard_empty_state_v204 dashboard_project_integrity_v205 dashboard_localization_v206 dashboard_project_switcher_v207 dashboard_recent_reports_v208 dashboard_report_filters_v209 dashboard_pagination_v210;do
 php -d session.save_path="$sessions" -d zend.assertions=1 -d assert.exception=1 "tests/$test.php"
done
node tests/pending_request_20261116.js

echo
php verification/reauth-20261219/scope.php
