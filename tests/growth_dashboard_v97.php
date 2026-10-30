<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/DashboardView.php';
require_once __DIR__.'/../src/Growth/ActionTracker.php';
use AIVisiory\Dashboard\DashboardView;
use AIVisiory\Growth\ActionTracker;
$html=DashboardView::render([['id'=>1,'hostname'=>'example.com','created_at'=>'2026-10-21']],'','owner','csrf-test');
foreach(['growth-actions-form','growth-actions-results','growth-actions-more','growth-actions.js','/aivisiory/api/growth/opportunities'] as $part)if(!str_contains($html,$part))throw new RuntimeException('DASHBOARD_MISSING: '.$part);
$endpoint=file_get_contents(__DIR__.'/../public/growth_actions.php');
foreach(['requireCsrf','requireIdentity','ActionTracker::save','ActionTracker::changeStatus','ActionTracker::list','FILTER_VALIDATE_INT'] as $part)if(!str_contains($endpoint,$part))throw new RuntimeException('ENDPOINT_GUARD_MISSING: '.$part);
if(ActionTracker::transition('SUGGESTED','IMPLEMENTED'))throw new RuntimeException('INVALID_TRANSITION');
$js=file_get_contents(__DIR__.'/../public/assets/js/growth-opportunities.js');if(!str_contains($js,'AIVisioryGrowthSave'))throw new RuntimeException('SAVE_BUTTON_MISSING');
echo "growth dashboard v97: OK\n";
