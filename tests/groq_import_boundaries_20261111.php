<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/GroqWorkbenchAdapter.php';
use AIVisiory\AI\GroqWorkbenchAdapter as A;use AIVisiory\ServiceWorkbench\Executor;
$n=0;function ib(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}function ibReject(callable $fn):void{try{$fn();throw new LogicException('mixed branch accepted');}catch(InvalidArgumentException $e){ib(true,'invalid import rejected');}}
$f=[['source'=>'USER_INPUT','observed_at'=>'2026-11-11T00:00:00Z','field'=>'page_description','value'=>'Supplied observation']];$envelope=['id'=>'chatcmpl-fixture-1','object'=>'chat.completion','model'=>A::MODEL,'choices'=>[['index'=>0,'finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>'{"findings":[]}']]],'usage'=>['prompt_tokens'=>100,'completion_tokens'=>10,'total_tokens'=>110]];
foreach(A::SERVICES as $s){$r=A::fromEnvelope($s,$f,'2026-11-11T01:00:00Z',json_encode($envelope),A::inputDigest($s,$f));ib($r['data']['_groq_import']['provider_request_id_sha256']===hash('sha256','chatcmpl-fixture-1'),'request id retained only hashed');$out=Executor::run($s,$r['data'],7);ib($out['metrics']['reviewable_suggestions']===0&&$out['source']==='USER_IMPORTED_AI_OBSERVATIONS','empty imported findings do not fabricate native results');ib(!isset($out['detail']['dataset_factor_observations']),'no native factor derivation from imported advice');
 foreach(['html'=>'<p>Mix</p>','rows'=>[],'topic'=>'mix'] as $k=>$v){$mixed=$r['data'];$mixed[$k]=$v;ibReject(fn()=>Executor::run($s,$mixed,7));}
 $other=$r['data'];$other['model']='other-model';$other['_groq_import']['model']='other-model';$other['_groq_import']['payload_sha256']=AIVisiory\AI\GroqImportReceipt::payloadDigest($other);ibReject(fn()=>Executor::run($s,$other,7));
 ibReject(fn()=>Executor::run('metadata',$r['data'],7));$bad=$envelope;$bad['id']='unsafe/request/id';ibReject(fn()=>A::fromEnvelope($s,$f,'2026-11-11T01:00:00Z',json_encode($bad),A::inputDigest($s,$f)));
}
echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Nine explicit imported advice branches;native conflict rejection,empty replies,unsupported service and hashed provider request ID;no network'])."\n";
