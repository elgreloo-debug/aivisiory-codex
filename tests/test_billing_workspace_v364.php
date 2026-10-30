<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$page=file_get_contents($root.'/public/analysis_workspace.php');
$js=file_get_contents($root.'/public/assets/js/offline-billing.js');
foreach(['offline-billing-panel','offline-billing-form','billing-consent','billing-confirm-button','offline-billing.js'] as $needle){if(!str_contains($page,$needle))throw new RuntimeException('MISSING_UI_'.$needle);}
foreach(['client_price_cents','confirmation_token','expires_at','credentials:\'same-origin\'','csrf:c.csrf','consent.checked','job.value.trim()','Date.now()',"request('job-billing'"] as $needle){if(!str_contains($js,$needle))throw new RuntimeException('MISSING_JS_'.$needle);}
if(str_contains($js,'innerHTML'))throw new RuntimeException('UNSAFE_HTML_RENDER');
echo "PASS v364 billing workspace contract\n";
