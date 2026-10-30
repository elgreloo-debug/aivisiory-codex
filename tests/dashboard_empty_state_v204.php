<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
foreach(['ru'=>['Добавить сайт','Проекты'],'uk'=>['Додати сайт','Проєкти'],'en'=>['Add website','Projects']] as $locale=>$terms){
 $empty=DashboardView::render([['hostname'=>'invalid'],['id'=>0,'hostname'=>'invalid-zero']],'','member','token',$locale);
 foreach($terms as $term){if(!str_contains($empty,$term))throw new RuntimeException('Localization missing '.$locale.' '.$term);}
 if(!str_contains($empty,'<strong>0</strong>'))throw new RuntimeException('Invalid project counted');
 if(str_contains($empty,'invalid-zero')||str_contains($empty,'project_id=0'))throw new RuntimeException('Invalid project exposed');
 if(substr_count($empty,'<button type="submit" disabled')<6)throw new RuntimeException('Project actions not disabled');
 $valid=DashboardView::render([['id'=>4,'hostname'=>'example.com']],'','member','token',$locale);
 if(!str_contains($valid,'project_id=4')||!str_contains($valid,'<strong>1</strong>'))throw new RuntimeException('Valid project missing');
 if(substr_count($valid,'<button type="submit" disabled')>0)throw new RuntimeException('Valid actions disabled');
}
echo "Dashboard empty state and project action guard passed\n";
