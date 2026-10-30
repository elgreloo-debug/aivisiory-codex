<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
foreach(['ru','uk','en'] as $lang){
 $html=DashboardView::render([['id'=>3,'hostname'=>'example.com','created_at'=>'2026-10-22']],'','member','csrf',$lang);
 if(!str_contains($html,'lang="'.$lang.'"')||!str_contains($html,'project_id=3'))throw new RuntimeException('Locale or project link broken: '.$lang);
 if($lang==='en'&&(!str_contains($html,'Add URLs to a project')||str_contains($html,'Подключить Google')))throw new RuntimeException('EN localization incomplete');
 if($lang==='uk'&&(!str_contains($html,'Додати URL до проєкту')||str_contains($html,'Подключить Google')))throw new RuntimeException('UK localization incomplete');
}
echo "PASS dashboard localization v206\n";
