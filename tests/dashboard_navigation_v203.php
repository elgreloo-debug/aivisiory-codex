<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
$projects=[['id'=>7,'hostname'=>'example.org','created_at'=>'2026-10-22'],['id'=>8,'hostname'=>'<script>','created_at'=>'2026-10-22']];
foreach(['ru'=>'Список проектов','uk'=>'Проєкти','en'=>'Projects'] as $locale=>$label){
 $html=DashboardView::render($projects,'','member','csrf',$locale);
 foreach(['lang="'.$locale.'"','project_id=7','lang='.$locale,'/aivisiory/dashboard?lang='.$locale] as $needle){if(!str_contains($html,$needle))throw new RuntimeException('Missing '.$needle.' in '.$locale);}
 if(str_contains($html,'<script>'))throw new RuntimeException('XSS');
 if(!str_contains($html,'&lt;script&gt;'))throw new RuntimeException('Missing escaped hostname');
}
$empty=DashboardView::render([['hostname'=>'invalid-no-id']],'','member','csrf','uk');
if(str_contains($empty,'invalid-no-id'))throw new RuntimeException('Invalid project selectable');
if(!str_contains($empty,'Проєктів поки немає.'))throw new RuntimeException('Missing localized empty state');
echo "Dashboard navigation and locale tests passed\n";
