<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/RecentReports.php';
use AIVisiory\Dashboard\RecentReports;
$sorts=['newest'=>'c.checked_at DESC,c.id DESC','oldest'=>'c.checked_at ASC,c.id ASC','most_issues'=>'c.issues DESC,c.id DESC','fewest_issues'=>'c.issues ASC,c.id DESC'];
foreach($sorts as $key=>$sql){if(RecentReports::sortSql($key)!==$sql)throw new RuntimeException('BAD_SORT');}
if(RecentReports::sortSql('c.id; DROP TABLE')!==$sorts['newest'])throw new RuntimeException('SQL_SORT_INJECTION');
foreach(['ru','uk','en'] as $lang){$html=RecentReports::render([['check_id'=>2,'url_id'=>1,'url'=>'https://example.org/?x=<script>','issues'=>5,'passed'=>1,'checked_at'=>'2026-10-22 11:00:00']],1,$lang,'','all',32,2,3,'','','most_issues');if(!str_contains($html,'report_sort=most_issues')||!str_contains($html,'name="report_sort"')||str_contains($html,'<script>'))throw new RuntimeException('RENDER_SORT');}
echo 'PASS dashboard report sorting';
