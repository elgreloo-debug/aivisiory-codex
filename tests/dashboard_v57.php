<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
$html=DashboardView::render([['id'=>1,'hostname'=>'example.org','created_at'=>'2026-10-20']], '', 'member', str_repeat('a',64));
foreach(['example.org','viewport','dashboard.css','Нет подтверждённого анализа'] as $needle){if(!str_contains($html,$needle))throw new RuntimeException('Missing: '.$needle);}
if(str_contains($html,'/aivisiory/account/admin'))throw new RuntimeException('Admin link leaked');
$owner=DashboardView::render([], '', 'owner', str_repeat('b',64));if(!str_contains($owner,'/aivisiory/account/admin'))throw new RuntimeException('Admin link missing');
$xss=DashboardView::render([['id'=>2,'hostname'=>'<script>alert(1)</script>','created_at'=>'today']], '', 'member', str_repeat('a',64));if(str_contains($xss,'<script>'))throw new RuntimeException('XSS');
echo "Dashboard view tests passed\n";
