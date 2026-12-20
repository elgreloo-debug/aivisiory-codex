<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{View,Pdf,ReportComparison,ComparisonPresentation,MetricText};

$count=0;
foreach (explode(' ','USD EUR UAH GBP CAD AUD CHF CNY JPY KRW KWD BHD') as $iso) {
    $context=['property'=>'properties/123','timezone'=>'UTC','filters'=>[],'sampled'=>false,'complete'=>true];
    $metric=['unit'=>'minor_currency_units','currency'=>$iso,'source'=>'USER_IMPORTED','reliability'=>'USER_SUPPLIED',
        'value'=>1200,'period'=>['kind'=>'SUPPLIED_DATE_RANGE','start'=>'2026-10-01','end'=>'2026-10-07'],
        'sample_scope'=>['source_context'=>$context]];
    $before=['service'=>'ga4','project_id'=>7,'scope'=>'SUPPLIED_DATASET','source'=>'USER_IMPORTED',
        'version'=>'v514','url'=>null,'metrics'=>['revenue_cents'=>1200],'metric_provenance'=>['revenue_cents'=>$metric]];
    $after=$before;
    $after['metrics']['revenue_cents']=$after['metric_provenance']['revenue_cents']['value']=-125;
    $comparison=ReportComparison::compare($before,$after);
    if (($comparison['changes'][0]['currency']??null)!==$iso) throw new RuntimeException('MISSING_CURRENCY');
    $saved=['id'=>1,'created_at'=>'2026-11-15 00:00:00','result'=>['service'=>'ga4','status'=>'PARTIAL',
        'source'=>'USER_SUPPLIED_DATA','observed_at'=>null,'url'=>null,'metric_provenance'=>[],
        'detail'=>['metric_comparison'=>$comparison],'checks'=>[],'recommendations'=>[],'limits'=>[]]];
    $original=serialize($saved);
    foreach (['ru','en','uk','ua'] as $lang) {
        $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES,'UTF-8');
        $pdf=Pdf::render($saved,$lang);
        $unit=MetricText::labels($lang)['minor_currency_units'];
        foreach (['HTML'=>$html,'PDF'=>PdfUnicodeText::extract($pdf)] as $type=>$text) {
            $plain=preg_replace('/\s+/u','',$text);
            $expected=preg_replace('/\s+/u','',"-125 $unit $iso");
            $label=match($lang){'ru'=>'Импортпользователя','uk','ua'=>'Імпорткористувача',default=>'Userimport'};
            if (!str_contains($plain,$expected.'·'.$label)||!str_contains($plain,'1200'))
                throw new RuntimeException("Missing $type comparison currency $iso $lang");
        }
        if (serialize($saved)!==$original) throw new RuntimeException('MUTATED');
        ++$count;
    }
    $after['metric_provenance']['revenue_cents']['currency']=$iso==='EUR'?'USD':'EUR';
    if (ReportComparison::compare($before,$after)['changes']) throw new RuntimeException('CROSS_CURRENCY');
}
foreach (['usd','USD extra',null,[]] as $invalid) {
    $line=ComparisonPresentation::measurement(['unit'=>'minor_currency_units','currency'=>$invalid,'metric'=>'revenue_cents'],'en');
    if (!str_contains($line,'minor currency units —')) throw new RuntimeException('UNKNOWN_CURRENCY');
}
echo "PASS $count currency displays in HTML and PDF, 12 cross-currency refusals and no data mutation\n";
