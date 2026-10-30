<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
require_once __DIR__.'/../src/Google/PageMetricsScope.php';
use AIVisiory\Google\PageMetricsScope;
$all=PageMetricsScope::ga4('https://example.com/path','2026-09-01','2026-09-28');
$organic=PageMetricsScope::ga4('https://example.com/path','2026-09-01','2026-09-28',true);
$filters=$organic['dimensionFilter']['andGroup']['expressions'];
if(count($all['dimensionFilter']['andGroup']['expressions'])!==2||count($filters)!==3||$filters[2]['filter']['fieldName']!=='sessionDefaultChannelGroup'||$filters[2]['filter']['stringFilter']['value']!=='Organic Search')throw new RuntimeException('Organic channel filter incorrect');
$ui=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
if(!str_contains($ui,"body.set('organic_only','1')")||!str_contains($ui,'impact-grid')||!str_contains($ui,'data.scope'))throw new RuntimeException('Impact UI not wired');
echo "PASS organic page-scoped GA4 filtering and impact UI contract\n";
