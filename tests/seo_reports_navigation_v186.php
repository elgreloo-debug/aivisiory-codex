<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
$html=DashboardView::render([['id'=>12,'hostname'=>'example.org','created_at'=>'2026-10-20']],'','member',str_repeat('a',64),'ru');
foreach(['SEO-отчёты и рекомендации','seo-reports?project_id=12&amp;lang=ru','example.org'] as $expected){if(!str_contains($html,$expected))throw new RuntimeException('Missing navigation: '.$expected);}
$xss=DashboardView::render([['id'=>7,'hostname'=>'<img src=x onerror=alert(1)>','created_at'=>'today']],'','member','token');
if(str_contains($xss,'<img'))throw new RuntimeException('XSS in report link');
$source=file_get_contents(__DIR__.'/../public/seo_reports.php');
foreach(['Security::requireIdentity','Security::projectAccess','tenant_memberships','LIMIT 50','htmlspecialchars','project_id','url_id','check_id'] as $required){if(!str_contains($source,$required))throw new RuntimeException('Missing report security contract '.$required);}
echo "SEO report navigation and security contracts passed\n";
