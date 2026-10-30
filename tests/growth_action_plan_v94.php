<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Growth/ActionPlan.php';
use AIVisiory\Growth\ActionPlan;
$items=[['type'=>'CTR_REVIEW','url'=>'https://example.com/a','priority'=>200,'evidence'=>['source'=>'GSC','impressions'=>100,'clicks'=>2,'average_position'=>7.5]],['type'=>'CTR_REVIEW','url'=>'https://example.com/a','priority'=>200,'evidence'=>['source'=>'GSC','impressions'=>100,'clicks'=>2,'average_position'=>7.5]],['type'=>'NEAR_PAGE_ONE','url'=>'https://example.com/b','priority'=>100,'evidence'=>['source'=>'GSC','impressions'=>100,'clicks'=>10,'average_position'=>14.0]]];
$p=ActionPlan::build($items);if(count($p)!==2||$p[0]['verification']['status']!=='NOT_VERIFIED'||$p[0]['estimated_revenue_gain']!==null||count($p[0]['steps'])!==4)throw new RuntimeException('ACTION_PLAN_FAILED');
if(ActionPlan::build([['type'=>'CTR_REVIEW','url'=>'javascript:alert(1)','evidence'=>['source'=>'GSC','impressions'=>1,'clicks'=>0,'average_position'=>1]]])!==[])throw new RuntimeException('URL_GUARD_FAILED');
echo "growth action plan v94: OK\n";
