<?php
declare(strict_types=1);
$view=file_get_contents(__DIR__.'/../src/Dashboard/DashboardView.php');
$api=file_get_contents(__DIR__.'/../public/google_metrics.php');
$js=file_get_contents(__DIR__.'/../public/assets/js/google-dashboard.js');
$metrics=file_get_contents(__DIR__.'/../src/Google/GoogleMetrics.php');
foreach (['google-dashboard.js','google-analytics-result','name=' ] as $v) {if(!str_contains($view,$v)) throw new RuntimeException('Missing UI '.$v);}
foreach (['[7,28,90]','Security::requireCsrf','GoogleMetrics::fetch'] as $v) {if(!str_contains($api,$v)) throw new RuntimeException('Missing API '.$v);}
foreach (['fetch(form.action','credentials:\'same-origin\'','data.status!==\'VERIFIED\''] as $v) {if(!str_contains($js,$v)) throw new RuntimeException('Missing JS '.$v);}
if(!str_contains($metrics,"'keyEvents'"))throw new RuntimeException('Missing GA4 keyEvents');
echo "OK Google dashboard contract\n";
