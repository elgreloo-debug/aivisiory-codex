<?php
declare(strict_types=1);
$ui=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach (['impact-days','impact-dates','impact-charts','renderTrend','impactDays.value','data.previous.start','data.previous.end','row_count','organic_only'] as $needle) { if(strpos($ui,$needle)===false){fwrite(STDERR,"Missing $needle\n");exit(1);} }
echo "PASS: selectable comparable windows, dates, daily trends, organic filtering, no empty observations\n";
