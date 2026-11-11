<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqUsageCost.php';
use AIVisiory\AI\GroqUsageCost as C;
$root=dirname(__DIR__);$obs=json_decode(file_get_contents($root.'/verification/groq-cost-2026-11-11/model-pricing-observation.json'),true,32,JSON_THROW_ON_ERROR);
// Public reference for estimates only. This metadata never enters a wallet or production registry.
if(($obs['http_status']??null)!==200||$obs['url']!=='https://console.groq.com/docs/model/openai/gpt-oss-120b')throw new RuntimeException('PUBLIC_REFERENCE_MISSING');
$text=implode(' ',$obs['excerpts']);if(!str_contains($text,'Input $0.15')||!str_contains($text,'Output $0.60'))throw new RuntimeException('PUBLIC_REFERENCE_RATES_CHANGED');
$p=['provider'=>'groq','model'=>'openai/gpt-oss-120b','currency'=>'USD','status'=>'VERIFIED','verified_at'=>$obs['observed_at'],'source_url'=>$obs['url'],'input_per_million_micro_usd'=>150000,'output_per_million_micro_usd'=>600000];$now=new DateTimeImmutable($obs['observed_at']);
$paths=glob($root.'/verification/groq-scoped-acceptance-2026-11-11/reports/*.json');$paths[]=$root.'/verification/groq-mentions-r2-2026-11-11/report.json';$calls=0;$tokens=0;$cost=0;$rows=[];
foreach($paths as $path){$report=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);if(!$report['execution_complete'])throw new RuntimeException('INCOMPLETE_REPORT');foreach($report['checks'] as $row){$u=$row['usage'];$review=C::reviewUsage($p,$p['model'],$u,100000,512,$now);if($review['status']!=='REPORTED_USAGE_WITHIN_CAP'||$review['customer_charge_allowed']||$review['provider_invoice_verified'])throw new RuntimeException('COST_REVIEW_ERROR');$calls++;$tokens+=$u['total_tokens'];$cost+=$review['calculated_micro_usd'];$rows[]=['run_report'=>basename($path),'service'=>$row['service'],'language'=>$row['language'],'scenario'=>$row['scenario'],'usage'=>$u,'reference_estimate_micro_usd'=>$review['calculated_micro_usd']];}}
if($calls!==90||$tokens!==47860)throw new RuntimeException('RECORDED_USAGE_COVERAGE');
echo json_encode(['status'=>'PASS','calls'=>$calls,'reported_tokens'=>$tokens,'reference_estimate_micro_usd'=>$cost,'currency'=>'USD','invoice_reconciled'=>false,'cache_discount_applied'=>false,'customer_charged_cents'=>0,'scope'=>'90 recorded scoped requests incl6 historical failures;current public standard rates,ceil each line to microUSD;cache discounts not applied;not historical invoice reconciliation','rows'=>$rows],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
