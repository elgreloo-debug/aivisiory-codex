<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
$html=DashboardView::render([['id'=>12,'hostname'=>'example.org','created_at'=>'2026-10-20']],'','member',str_repeat('a',64),'ru');
foreach(['SEO-отчёты и рекомендации','seo-reports?project_id=12&amp;lang=ru','example.org'] as $expected){if(!str_contains($html,$expected))throw new RuntimeException('Missing navigation: '.$expected);}
$xss=DashboardView::render([['id'=>7,'hostname'=>'<img src=x onerror=alert(1)>','created_at'=>'today']],'','member','token');
if(str_contains($xss,'<img'))throw new RuntimeException('XSS in report link');
$source=file_get_contents(__DIR__.'/../public/seo_reports.php');
foreach(['Security::requireIdentity','ProjectRepository::activeProject','RecentReports::pageForProject($db,$tenant,$user,$project,$requested,50,$controls->search,$actions?\'issues\':\'all\',\'\',\'\',$sort,$controls->blocks)','htmlspecialchars','project_id','url_id','check_id'] as $required){if(!str_contains($source,$required))throw new RuntimeException('Missing report security contract '.$required);}
$repository=file_get_contents(__DIR__."/../src/Dashboard/RecentReports.php");
foreach(["tenant_memberships","tm.revoked_at IS NULL","pm.revoked_at IS NULL","c.tenant_id=:t AND c.project_id=:p","LIMIT ","AND c.issues > 0"] as $required)if(!str_contains($repository,$required))throw new RuntimeException("Missing report query guard ".$required);
echo "SEO report navigation and security contracts passed\n";
