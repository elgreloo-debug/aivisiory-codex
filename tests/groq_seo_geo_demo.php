<?php
declare(strict_types=1);
require_once __DIR__.'/../scripts/groq_seo_geo_demo.php';
use AIVisiory\AI\GroqTransport;
function demoCheck(bool $ok):void {
    if(!$ok)throw new RuntimeException('DEMO_CONTRACT_CHANGED');
}
demoCheck(GroqSeoGeoDemo::TASKS===['content','geo_readiness']);
foreach(GroqSeoGeoDemo::TASKS as $service){
    $body=GroqTransport::wireBody(GroqSeoGeoDemo::template($service));
    demoCheck($body['model']==='openai/gpt-oss-120b'&&$body['max_completion_tokens']===512);
    $evidence=json_decode($body['messages'][1]['content'],true,32,JSON_THROW_ON_ERROR)['evidence'];
    demoCheck(array_column($evidence,'value','field')===($service==='content'
        ? ['page_title'=>''] : ['brand_name'=>'Atlas Cycles','visible_entity_name'=>'']));
    try{GroqTransport::operatorDemo($service);throw new RuntimeException('WRONG_ENTRYPOINT');}
    catch(LogicException $e){demoCheck($e->getMessage()==='DEMO_AUTHORIZATION_REQUIRED');}
}
try{GroqSeoGeoDemo::template('unknown');throw new RuntimeException('UNSCOPED_TASK');}
catch(LogicException $e){demoCheck($e->getMessage()==='DEMO_TASK_REQUIRED');}
echo "PASS fixed SEO/GEO tasks, evidence, model, caps and CLI isolation\n";
