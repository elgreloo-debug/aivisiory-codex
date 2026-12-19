<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
use AIVisiory\Dashboard\DashboardView;
$projects=[['id'=>7,'hostname'=>'example.org','created_at'=>'2026-10-22']];
$reflection=new ReflectionMethod(DashboardView::class,'render');
foreach($reflection->getParameters() as $param)if(preg_match("/mode|persona/i",$param->getName()))throw new RuntimeException('MODE_PARAMETER_STILL_PRESENT');
foreach(['en','ru','uk'] as $locale){
 $html=DashboardView::render($projects,'','member','csrf',$locale,7);
 foreach(['workspace-mode','Business Mode','Professional Mode','Agency Mode','data-workspace-mode'] as $forbidden)if(str_contains($html,$forbidden))throw new RuntimeException('PERSONA_MODE_UI_REMAINS: '.$forbidden);
 foreach(['growth-opportunities','/aivisiory/analysis-workspace?','project-seo-comparison','seo-reports','google-resources','project_id=7'] as $needle)if(!str_contains($html,$needle))throw new RuntimeException('SHARED_WORKSPACE_MISSING: '.$needle);
}
$html=DashboardView::render($projects,'','member','csrf','en',7);
foreach(['Workspaces','Growth opportunities','AI Page Optimizer','SEO &amp; AI visibility','Competitor intelligence','Results &amp; monitoring'] as $label)if(!str_contains($html,$label))throw new RuntimeException('SHARED_NAV_MISSING: '.$label);
echo "dashboard shared interface v458: OK\n";
