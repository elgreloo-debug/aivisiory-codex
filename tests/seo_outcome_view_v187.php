<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SeoOutcomeView.php';
use AIVisiory\Seo\SeoOutcomeView;
$report=['technical'=>['fixed'=>2,'new'=>1,'remaining'=>3],'business_metrics'=>[['source'=>'GSC','metric'=>'<script>alert(1)</script>','status'=>'OBSERVED_CHANGE','before'=>10,'after'=>12,'delta'=>2,'relative_pct'=>20]]];
foreach(['en','ru','ua'] as $lang){$html=SeoOutcomeView::render($report,$lang);if(!str_contains($html,'table-responsive')||str_contains($html,'<script>')||!str_contains($html,'&lt;script&gt;'))throw new RuntimeException('VIEW_INVALID_'.$lang);}
if(!str_contains(SeoOutcomeView::render(['technical'=>[],'business_metrics'=>[]],'ru'),'Подключите Google'))throw new RuntimeException('NO_DATA_INVALID');
echo "PASS localized safe SEO outcome view\n";
require_once __DIR__.'/../src/Seo/SeoOutcomeReport.php';
$before=['source'=>'LIVE_HTML','checks'=>[['id'=>'h1','status'=>'PASS']]];
$after=['source'=>'LIVE_HTML','checks'=>[['id'=>'h1','status'=>'ISSUE']]];
$real=\AIVisiory\Seo\SeoOutcomeReport::build($before,$after,[
 ['source'=>'GSC','metric'=>'ctr','comparison'=>['status'=>'OBSERVED_CHANGE','before'=>.04,'after'=>.05]],
 ['source'=>'GA4','metric'=>'revenue','currency'=>'UAH','comparison'=>['status'=>'OBSERVED_CHANGE','before'=>0,'after'=>257.25]]
]);
foreach(['ru'=>['Новые проблемы','Показатель','1,00 п. п.','5,00%','Доход'],
         'uk'=>['Нові проблеми','Показник','1,00 в. п.','5,00%','Дохід'],
         'en'=>['New issues','Metric','1.00 pp','5.00%','Revenue']] as $locale=>[$issue,$metric,$delta,$ctr,$money]){
 $out=SeoOutcomeView::render($real,$locale);
 foreach([$issue.'</div><strong>1</strong>',$metric,$delta,$ctr,$money.' · UAH'] as $expect)
  if(!str_contains($out,$expect))throw new RuntimeException("OUTCOME $locale $expect");
}
$invalid=$real;
unset($invalid['business_metrics'][0]['after']);
if(!str_contains(SeoOutcomeView::render($invalid,'ru'),'Недостаточно сопоставимых данных'))throw new RuntimeException('MISSING_AS_ZERO');
if(SeoOutcomeView::render($real,'uk')!==SeoOutcomeView::render($real,'ua'))throw new RuntimeException('LOCALE_ALIAS');
echo "PASS actual diff, new issues, localized CTR units, revenue, absent values and Ukrainian locale alias\n";
