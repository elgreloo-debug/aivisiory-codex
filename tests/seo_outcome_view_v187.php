<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SeoOutcomeView.php';
use AIVisiory\Seo\SeoOutcomeView;
$report=['technical'=>['fixed'=>2,'new'=>1,'remaining'=>3],'business_metrics'=>[['source'=>'GSC','metric'=>'<script>alert(1)</script>','status'=>'OBSERVED_CHANGE','before'=>10,'after'=>12,'delta'=>2,'relative_pct'=>20]]];
foreach(['en','ru','ua'] as $lang){$html=SeoOutcomeView::render($report,$lang);if(!str_contains($html,'table-responsive')||str_contains($html,'<script>')||!str_contains($html,'&lt;script&gt;'))throw new RuntimeException('VIEW_INVALID_'.$lang);}
if(!str_contains(SeoOutcomeView::render(['technical'=>[],'business_metrics'=>[]],'ru'),'Подключите Google'))throw new RuntimeException('NO_DATA_INVALID');
echo "PASS localized safe SEO outcome view\n";
