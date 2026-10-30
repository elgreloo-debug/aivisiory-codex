<?php
declare(strict_types=1);
$js=file_get_contents(__DIR__.'/../public/assets/js/growth-actions.js');
$view=file_get_contents(__DIR__.'/../src/Dashboard/DashboardView.php');
$endpoint=file_get_contents(__DIR__.'/../public/growth_impact.php');
foreach(['/aivisiory/api/growth/impact','after_start','action_id','INSUFFICIENT_DATA','IMPLEMENTED','textContent',"credentials:'same-origin'"] as $needle){if(!str_contains($js,$needle)){fwrite(STDERR,"Missing JS $needle\n");exit(1);}}
if(!str_contains($view,'growth-actions.js')||!str_contains($endpoint,'Security::requireCsrf'))exit(2);
echo "Growth impact UI integration static checks OK\n";
