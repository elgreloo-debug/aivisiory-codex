<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Page.php';
use AIVisiory\Research\{AdviceEvidence,Reports,Requests,Page};
$catalog=json_decode(file_get_contents(__DIR__.'/../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
$count=0;
foreach (['ru','en','uk'] as $locale) {
    $s=new Reports('private-demo.example',0,0,1,1,10,$locale);
    foreach (range(81,92) as $id) {
        [$request]=Requests::plan($s,$id,$catalog);
        if (str_contains(json_encode($request),'private-demo.example')) throw new Exception('hostname');
        $body=$request['body'];
        $facts=json_decode($body['messages'][1]['content'],true,16,JSON_THROW_ON_ERROR);
        $answer=['action'=>$facts['actions'][0],'digest'=>$facts['digest'],'evidence'=>$facts['baseline']?[1]:[]];
        $wrap=static fn($v)=>['model'=>$body['model'],'choices'=>[['finish_reason'=>'stop',
            'message'=>['role'=>'assistant','content'=>json_encode($v,JSON_THROW_ON_ERROR)]]]];
        $selected=AdviceEvidence::resolve($request,$wrap($answer));
        if (($selected['rows'][1]??null)!==($facts['baseline'][0]??null)) throw new Exception('evidence');
        ob_start();
        Page::render(7,$s->host,$locale,['research'=>(string)$id]);
        $html=ob_get_clean();
        if (!str_contains($html,'research='.AdviceEvidence::guide($id)[0].'&amp;market=')) throw new Exception('missing link');
        foreach ([['action'=>'publish'],['evidence'=>[0]],['evidence'=>[1,1]],['evidence'=>[10000]],
            ['evidence'=>['1']],['digest'=>'other'],['url'=>'https://private.example']] as $bad) {
            try { AdviceEvidence::resolve($request,$wrap($bad+$answer)); throw new Exception('untrusted selection'); }
            catch (UnexpectedValueException) {}
        }
        $valid=$wrap($answer);
        $choice=$valid['choices'][0];
        $object=$valid;
        $object['choices'][0]['message']['content']=json_encode(['evidence'=>(object)[1]]+$answer,JSON_THROW_ON_ERROR);
        foreach ([
            ['error'=>['message'=>'invalid']]+$valid,
            ['choices'=>'bad']+$valid,
            ['choices'=>[['finish_reason'=>'length']+$choice]]+$valid,
            ['choices'=>[['message'=>['refusal'=>'no']+$choice['message']]+$choice]]+$valid,
            ['choices'=>[['message'=>['function_call'=>[]]+$choice['message']]+$choice]]+$valid,
            $object,
        ] as $bad) {
            try { AdviceEvidence::resolve($request,$bad); throw new Exception('invalid completion accepted'); }
            catch (UnexpectedValueException) {}
        }
        $changed=$request;
        $changed['body']['messages'][1]['content']=json_encode(['baseline'=>[['changed']]]+$facts,JSON_THROW_ON_ERROR);
        try { AdviceEvidence::resolve($changed,$valid); throw new Exception('mutated baseline'); }
        catch (UnexpectedValueException) {}
        if ($facts['baseline'] && (!str_contains($html,'href="#advice-row-1"')||!str_contains($html,'id="advice-row-1"')))
            throw new Exception('missing report row');
        $empty=$request;
        $empty['body']['messages'][1]['content']=json_encode(AdviceEvidence::facts($id,['baseline'=>[]]),JSON_THROW_ON_ERROR);
        if (AdviceEvidence::example($empty)!==['action'=>'insufficient','rows'=>[]]) throw new Exception('empty');
        $count++;
    }
}
echo "PASS $count localized advice contracts, evidence links and 504 rejected selections and envelopes, no model calls\n";
