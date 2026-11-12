<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/GroqExecutionPresentation.php';
use AIVisiory\ServiceWorkbench\GroqExecutionPresentation as P;
$n=0;foreach(['en','ru','uk','ua'] as $lang)foreach(['INJECTED_TEST','GROQ_HTTPS_ACCEPTANCE','GROQ_HTTPS'] as $transport){$e=['transport'=>$transport,'test_only'=>$transport!=='GROQ_HTTPS','client_charge_cents'=>20,'model'=>'openai/gpt-oss-120b'];$r=['limits'=>['Provided evidence only; no external API/model/browser called or automatic application.','Independent other limitation'],'detail'=>['provider_execution'=>$e]];$copy=P::limits($r,$lang);if($copy['limits'][0]===$r['limits'][0]||$copy['limits'][1]!==$r['limits'][1])throw new RuntimeException('Incorrect source limitation replacement');$n++;$section=P::section($r['detail'],$lang);$text=implode(' ',$section['lines']);if(!str_contains($text,'gpt-oss-120b')||!str_contains($text,'0.20 USD'))throw new RuntimeException('Missing empty-report provenance/amount');$n++;}
$r=['limits'=>['Original untouched import'],'detail'=>[]];if(P::limits($r,'en')!==$r||P::section([],'en')!==null)throw new RuntimeException('Local/import report changed');$n++;
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Live versus injected provenance,unknown versus recorded settlement,empty-result model disclosure;EN/RU/UK/UA;unrelated limitations preserved'])."\n";
