<?php
declare(strict_types=1);
function sampleCommand(string $name,array $args,array $payload,int $code=0):array
{
    $input=json_encode($payload,JSON_THROW_ON_ERROR);
    $process=proc_open([PHP_BINARY,__DIR__."/../scripts/$name.php",...$args],
        [['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('No PHP subprocess');
    if(fwrite($pipes[0],$input)!==strlen($input))throw new RuntimeException('Input truncated');
    fclose($pipes[0]);
    $out=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if(proc_close($process)!==$code||str_contains($out.$err,'DO_NOT_ECHO'))
        throw new RuntimeException("Unexpected status or disclosed input for $name");
    if($code===1){
        if($out!==''||!preg_match('/^INVALID_[A-Z_]+\n$/D',$err))throw new RuntimeException('Unsafe error');
        return [];
    }
    $result=json_decode($out,true,32,JSON_THROW_ON_ERROR);
    if($err!==''||$result['provider_verified']!==false)throw new RuntimeException('Incorrect origin');
    return $result;
}
$url='https://shop.test/DO_NOT_ECHO';
$psi=['lighthouseResult'=>['requestedUrl'=>$url,'finalUrl'=>$url,'configSettings'=>['formFactor'=>'mobile'],
    'fetchTime'=>'2026-01-01T00:00:00Z','categories'=>['performance'=>['score'=>0.9]]]];
$r=sampleCommand('pagespeed_import',[$url,'mobile','200'],$psi);
if($r['score_percent']!==90||$r['workbench']['kind']!=='lab')throw new RuntimeException('PSI output');
sampleCommand('pagespeed_import',[$url,'desktop','200'],$psi,1);
sampleCommand('pagespeed_import',[$url,'mobile','429'],$psi,2);
$ai=['target'=>$url,'entity'=>'Acme','prompts'=>['DO_NOT_ECHO'],'attempts'=>[['surface'=>'overview','model'=>'test',
    'prompt'=>'DO_NOT_ECHO','state'=>'reply','answer'=>'Acme','citations'=>[$url],'observed_at'=>'2026-01-01T00:00:00Z']]];
if(sampleCommand('ai_visibility_sample',[],$ai)['sources']['G03']['cited']!==true)throw new RuntimeException('AI output');
sampleCommand('ai_visibility_sample',[],['prompts'=>[]]+$ai,1);
$orders=['start'=>'2026-01-01','end'=>'2026-01-01','currency'=>'USD','orders'=>[['id'=>'DO_NOT_ECHO',
    'occurred_at'=>'2026-01-01T00:00:00Z','paid_cents'=>1200,'refund_cents'=>150,'currency'=>'USD',
    'touchpoints'=>[['id'=>'first','occurred_at'=>'2026-01-01T00:00:00Z','url'=>$url,'channel'=>'organic']]]]];
if(sampleCommand('review_orders',[],$orders)['net_cents']!==1050)throw new RuntimeException('Order output');
sampleCommand('review_orders',[],['currency'=>'EUR']+$orders,1);
$orders['orders'][0]+=['price_parts_cents'=>[1000,200],'costs_cents'=>[1100]];
$r=sampleCommand('review_orders',[],$orders);
if($r['price_reconciled']!==1||$r['net_less_costs_cents']!==-50)throw new RuntimeException('Order reconciliation');
$traffic=['dimensionHeaders'=>[['name'=>'sessionSource'],['name'=>'sessionMedium']],
    'metricHeaders'=>[['name'=>'sessions','type'=>'TYPE_INTEGER']],'rowCount'=>1,
    'rows'=>[['dimensionValues'=>[['value'=>'DO_NOT_ECHO'],['value'=>'cpc']],'metricValues'=>[['value'=>'8']]]]];
if(sampleCommand('review_traffic',[],$traffic)['channels']['paid']!==8)throw new RuntimeException('Traffic output');
sampleCommand('review_traffic',[],['rowCount'=>2]+$traffic,1);
echo "PASS CLI paths including traffic, safe errors and aggregate-only output\n";
$layout=['observed_at'=>'2026-01-01T12:00:00Z','viewport_width'=>320,'viewport_height'=>700,
    'content_width'=>321,'form_operable'=>true,'button_right'=>320.1,'offer_top'=>-1,'offer_bottom'=>100,
    'navigation_names'=>['DO_NOT_ECHO',"\u{a0}"],'before_y'=>120,'after_y'=>117.5];
$r=sampleCommand('review_layout',[],$layout);
if($r['form_without_horizontal_scroll']!==false||$r['offer_inside_vertical_bounds']!==false||
    $r['unnamed_controls']!==1||$r['narrow_button_overflow']!==true||$r['displacement_px']!==-2.5)
    throw new RuntimeException('Layout boundaries');
foreach([['form_operable'=>1],['content_width'=>0],['viewport_width'=>0],['offer_top'=>100],
    ['navigation_names'=>[]],['button_right'=>'320'],['observed_at'=>''],['arbitrary'=>'DO_NOT_ECHO']] as $bad)
    sampleCommand('review_layout',[],$bad+$layout,1);
echo "PASS layout bounds, unnamed controls, fractional displacement and malformed samples\n";
