<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Recommendations/HtmlRecommendationBridge.php';
require_once __DIR__.'/../src/Recommendations/UnifiedRecommendationView.php';
use AIVisiory\Recommendations\HtmlRecommendationBridge;
use AIVisiory\Recommendations\UnifiedRecommendationView;
$s=['source'=>'HTML_ONLY','on_page'=>['title_count'=>0,'h1_count'=>0]];
$items=HtmlRecommendationBridge::fromSignals($s,1,2,'2026-10-26T09:00:00+00:00');
$view=UnifiedRecommendationView::build($items);
if($view['total']!==2||$view['pending']!==2||$view['next_action']['priority']!=='high'||$view['priorities']['high']!==1)throw new RuntimeException('Unexpected unified view');
if(UnifiedRecommendationView::build([])['next_action']!==null)throw new RuntimeException('Empty view');
$items[0]['status']='VERIFIED_FIXED';$view=UnifiedRecommendationView::build($items);
if($view['pending']!==1||$view['next_action']['id']===$items[0]['id'])throw new RuntimeException('Closed finding included in next action');
try{UnifiedRecommendationView::build([$items[0],$items[0]]);throw new RuntimeException('Expected duplicate rejection');}catch(InvalidArgumentException $e){}
echo "PASS unified recommendation view v296\n";
