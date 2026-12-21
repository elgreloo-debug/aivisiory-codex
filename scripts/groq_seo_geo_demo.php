<?php
declare(strict_types=1);

use AIVisiory\AI\{GroqTransport,GroqTaskPrompts,ProviderRequestBuilder};

require_once __DIR__.'/groq_quality_bridge_20261110.php';
require_once __DIR__.'/../src/AI/GroqRuntimeSecret.php';
require_once __DIR__.'/../src/AI/GroqTransport.php';
require_once __DIR__.'/../src/AI/GroqTaskPrompts.php';

final class GroqSeoGeoDemo {
    public const TASKS=['content','geo_readiness'];

    public static function template(string $service):array {
        if(!in_array($service,self::TASKS,true))throw new LogicException('DEMO_TASK_REQUIRED');
        $prepared=GroqQualityProbe::prepare($service,'ru','positive')['prepared'];
        $request=ProviderRequestBuilder::build($prepared,[
            'status'=>'OFFLINE_PREFLIGHT_ONLY','can_execute'=>false,'service_id'=>$service,
            'provider'=>'groq','model'=>'openai/gpt-oss-120b','max_output_tokens'=>512,
        ]);
        $request=GroqTaskPrompts::apply($request,$service,'ru');
        $body=&$request['body'];
        unset($body['temperature']);
        $body['reasoning_effort']='low';
        $body['stream']=false;
        $body['messages'][0]['content'].=' Start recommendation with exactly Проверьте. Cite every supplied fact_N once in evidence_refs. Keep both Russian sentences short.';
        if(strlen(json_encode(GroqTransport::wireBody($request),JSON_THROW_ON_ERROR))>4096)
            throw new LengthException('DEMO_REQUEST_OVERSIZE');
        return $request;
    }
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==2||!in_array($argv[1],['--dry-run','--authorized-pair'],true))exit(2);
// Preflight both templates before sending either. At the reviewed standard rates
// ($0.33 / $0.71 per million), even 8192 input tokens and 512 output per
// request fit the operator limit. Recheck pricing before each authorization.
foreach(GroqSeoGeoDemo::TASKS as $service)GroqSeoGeoDemo::template($service);
if($argv[1]==='--dry-run'){
    echo "PASS two fixed demo templates, no network\n";
    exit;
}
$failed=false;
foreach(GroqSeoGeoDemo::TASKS as $service){
    try{
        $response=GroqTransport::operatorDemo($service);
        $envelope=json_decode($response['raw'],true,32,JSON_THROW_ON_ERROR);
        $checked=GroqQualityProbe::evaluateClient($service,'ru','positive',$envelope);
        echo json_encode(['task'=>$service,'model'=>$envelope['model'],'input'=>$envelope['usage']['prompt_tokens'],
            'output'=>$envelope['usage']['completion_tokens'],'findings'=>$checked['findings'],
            'review'=>$checked['client_chain']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
    }catch(Throwable $e){
        $failed=true;
        $code=preg_match('/^(GROQ_|DEMO_)[A-Z_]+$/D',$e->getMessage())?$e->getMessage():GroqQualityProbe::reason($e);
        fwrite(STDERR,$service.' '.$code."\n");
        if(str_starts_with($code,'GROQ_')||str_starts_with($code,'DEMO_'))break;
    }
}
exit($failed?1:0);
