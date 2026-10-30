<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Dashboard/ProjectComparisonView.php';
use AIVisiory\Dashboard\ProjectComparisonView;
$projects=[['id'=>4,'hostname'=>'safe.example']];
$pages=[['id'=>9,'url'=>'https://safe.example/a?x="<script>alert(1)</script>','check_id'=>22],['id'=>10,'url'=>'https://safe.example/b','check_id'=>23]];
$report=['id'=>77,'comparison_mode'=>'links','source'=>'USER_SUPPLIED_PROJECT_PAGE_LINKS','report'=>[
 'canonical_factor_report'=>['factors'=>['A19'=>['status'=>'NEEDS_REVIEW','evidence'=>['selected_sample_incoming_links'=>0]]]],
 'actionable_summary'=>['findings'=>[['id'=>'factor_A19','evidence'=>'incoming_links=0','recommendation'=>'Review links']]],
]];
$history=[['id'=>77,'comparison_mode'=>'links','target_url'=>'https://safe.example/<img src=x onerror=alert(1)>','created_at'=>'2026-10-28 09:00:00']];
$previous=['id'=>70,'comparison_mode'=>'links','report'=>['canonical_factor_report'=>['factors'=>['A19'=>['status'=>'OBSERVED','evidence'=>['selected_sample_incoming_links'=>2]]]]]];
$html=ProjectComparisonView::render($projects,$pages,str_repeat('a',64),'en',4,$report,false,$history,$previous);
$ru=ProjectComparisonView::render($projects,$pages,str_repeat('a',64),'ru',4,$report,false,$history,$previous);
$uk=ProjectComparisonView::render($projects,$pages,str_repeat('a',64),'uk',4,$report,false,$history,$previous);
$checks=[
 'localized html language'=>str_contains($html,'<html lang="en">'),
 'page selection and saved report visible'=>str_contains($html,'comparison-target')&&str_contains($html,'Saved comparison #77'),
 'saved report can be reopened by scoped report ID'=>str_contains($html,'name="report_id"')&&str_contains($html,'Open saved report'),
 'A19 evidence and recommendation visible'=>str_contains($html,'selected sample')&&str_contains($html,'Incoming internal links in sample')&&str_contains($html,'<strong>0</strong>')&&str_contains($html,'Review links'),
 'sample-only disclaimer visible'=>str_contains($html,'does not prove a site-wide orphan'),
 'untrusted URL escaped'=>!str_contains($html,'<script>alert(1)</script>')&&str_contains($html,'&lt;script&gt;'),
 'CSRF and client-side selection hooks present'=>str_contains($html,'name="csrf"')&&str_contains($html,'project-comparison.js'),
 'post result redirects to reopenable report'=>str_contains(file_get_contents(dirname(__DIR__).'/public/project_seo_comparison.php'),'response_format')&&str_contains(file_get_contents(dirname(__DIR__).'/public/project_seo_comparison.php'),'report_id'),
 'recent report history is visible and safe'=>str_contains($html,'Recent comparisons')&&str_contains($html,'#77 — Internal links')&&!str_contains($html,'<img src=x onerror=alert(1)>'),
 'history link preserves selected project and locale'=>str_contains($html,'report_id=77')&&str_contains($html,'lang=en'),
 'recent report history is localized in Russian and Ukrainian'=>str_contains($ru,'Последние сравнения')&&str_contains($uk,'Останні порівняння'),
 'A19 delta shows previous and current values'=>str_contains($html,'Change since previous comparison')&&str_contains($html,'#70')&&str_contains($html,'OBSERVED → NEEDS_REVIEW')&&str_contains($html,'2 → 0'),
 'A19 delta labels are localized'=>str_contains($ru,'Изменение относительно прошлой проверки')&&str_contains($uk,'Зміна відносно попередньої перевірки'),
];
foreach($checks as $name=>$ok)if(!$ok)throw new RuntimeException('FAILED: '.$name);
echo 'PASS project comparison client view v481: '.count($checks).' checks'.PHP_EOL;
