<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
$p=[['id'=>11,'hostname'=>'one.example','created_at'=>'2026-01-01'],['id'=>22,'hostname'=>'two.example','created_at'=>'2026-01-02']];
$a=DashboardView::render($p,'','member','csrf','en',22);
if(!str_contains($a,'id="active-project"')||!str_contains($a,'name="project_id"')||!str_contains($a,'value="22" selected')||!str_contains($a,'google-resources?project_id=22'))throw new RuntimeException('selected project not preserved');
$b=DashboardView::render($p,'','member','csrf','en',999);
if(!str_contains($b,'google-resources?project_id=11')||str_contains($b,'google-resources?project_id=999'))throw new RuntimeException('unauthorized selection accepted');
$c=DashboardView::render([],'','member','csrf','en',22);
if(str_contains($c,'google-resources?project_id=')||!str_contains($c,'id="active-project" name="project_id" disabled'))throw new RuntimeException('empty project selection');
echo "PASS dashboard project switcher v207\n";
