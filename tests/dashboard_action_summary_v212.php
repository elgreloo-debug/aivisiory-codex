<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/RecentReports.php';
use AIVisiory\Dashboard\RecentReports;
foreach(['ru','uk','en'] as $lang){
 $html=RecentReports::render([['check_id'=>2,'url_id'=>3,'url'=>'https://example.org/','checked_at'=>'2026-10-22','issues'=>4,'passed'=>2,'in_progress'=>1,'marked_done'=>3]],1,$lang);
 if(!str_contains($html,'<td>1</td><td>3</td>')||!str_contains($html,'seo-action-workspace')||!str_contains($html,'<small>'))throw new RuntimeException('ACTION_SUMMARY_RENDER_'.$lang);
}
$source=file_get_contents(__DIR__.'/../src/Dashboard/RecentReports.php');
foreach(['ap.tenant_id=c.tenant_id','ap.project_id=c.project_id','ap.url_id=c.url_id','ap.user_id=:progress_user','ap.user_id=:progress_user2'] as $needle){if(!str_contains($source,$needle))throw new RuntimeException('ACTION_SUMMARY_SCOPE');}
echo "PASS dashboard_action_summary_v212\n";
