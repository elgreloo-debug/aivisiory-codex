<?php
declare(strict_types=1);
$base=dirname(__DIR__);
$history=file_get_contents($base.'/src/Seo/PageCheckHistory.php');
$api=file_get_contents($base.'/public/page_check_history.php');
$js=file_get_contents($base.'/public/assets/js/seo-preview.js');
foreach(['id=:id','tenant_id=:t','project_id=:p','url_id=:u','LIMIT 1'] as $token)if(!str_contains($history,$token))throw new RuntimeException('scope missing: '.$token);
foreach(['reportById','REPORT_NOT_FOUND','check_id'] as $token)if(!str_contains($api,$token))throw new RuntimeException('API missing: '.$token);
foreach(['render(saved)','summary.findings','report.html_signals','history-open','REPORT_LOAD_FAILED'] as $token)if(!str_contains($js,$token))throw new RuntimeException('UI missing: '.$token);
echo "PASS: report UI wiring and scoped retrieval static checks\n";
