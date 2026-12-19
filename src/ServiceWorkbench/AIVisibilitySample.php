<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/Analyses.php';

/** Offline sample only. A supplied citation is not proof of live ranking or endorsement. */
final class AIVisibilitySample
{
    private const SOURCES = [
        'overview'=>['G03','page'], 'mode'=>['G04','host'], 'chatgpt'=>['G05','host'],
        'perplexity'=>['G06','page'], 'copilot'=>['G07','page'],
    ];

    public static function report(array $input): array
    {
        $url=Input::url($input['target']??null);
        $host=parse_url($url,PHP_URL_HOST);
        $entity=Input::text($input['entity']??null,200);
        $plan=$input['prompts']??null;
        if(!is_array($plan)||!array_is_list($plan)||!$plan||count($plan)>100)
            throw new \InvalidArgumentException('INVALID_PLAN');
        $planned=[];
        foreach($plan as $prompt){
            $hash=hash('sha256',Input::text($prompt,2000));
            if(isset($planned[$hash]))throw new \InvalidArgumentException('DUPLICATE_PROMPT');
            $planned[$hash]=true;
        }
        $sources=[];
        foreach(self::SOURCES as $name=>[$factor,$scope]){
            $sources[$factor]=['surface'=>$name,'scope'=>$scope,'replies'=>0,'citing_replies'=>0,'entity_matches'=>0];
        }
        $answers=$tested=$seen=[];
        $excluded=$timeouts=$empty=$simulated=$unsupported=0;
        $origins=['live'=>0,'unspecified'=>0];
        foreach(Input::rows($input['attempts']??null,100,true) as $row){
            $surface=Input::text($row['surface']??null,40);
            if(in_array($surface,['bing','organic','prompt'],true)){
                ++$excluded;
                continue;
            }
            if(!isset(self::SOURCES[$surface]))throw new \InvalidArgumentException('UNKNOWN_SURFACE');
            // Declarations are supplied by the importer and never establish live verification.
            $origin=array_key_exists('origin',$row)?$row['origin']:'unspecified';
            if(!in_array($origin,['live','simulation','unspecified'],true))
                throw new \InvalidArgumentException('UNKNOWN_OBSERVATION_ORIGIN');
            if($origin==='simulation'){
                ++$simulated;
                ++$excluded;
                continue;
            }
            if(array_key_exists('locale_supported',$row)){
                if(!is_bool($row['locale_supported']))throw new \InvalidArgumentException('INVALID_LOCALE_SUPPORT');
                if(!$row['locale_supported']){
                    ++$unsupported;
                    ++$excluded;
                    continue;
                }
            }
            $prompt=Input::text($row['prompt']??null,2000);
            $hash=hash('sha256',$prompt);
            if(!isset($planned[$hash]))throw new \InvalidArgumentException('UNPLANNED_PROMPT');
            $at=Input::stamp($row['observed_at']??null);
            $model=Input::text($row['model']??null,100);
            $key=hash('sha256',json_encode([$surface,$model,$at,$hash],JSON_THROW_ON_ERROR));
            if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_ATTEMPT');
            $seen[$key]=true;
            $state=$row['state']??null;
            if($state==='reply'){
                if(!isset($row['citations']))throw new \InvalidArgumentException('MISSING_CITATIONS');
                ++$origins[$origin];
                $answers[]=['prompt'=>$prompt,'observed_at'=>$at,'provider'=>$surface,'model'=>$model,
                    'answer'=>$row['answer']??null,'citations'=>$row['citations']];
            }else{
                if(!in_array($state,['empty','timeout'],true)||($row['answer']??'')!==''||($row['citations']??[])!==[])
                    throw new \InvalidArgumentException('INVALID_ATTEMPT');
                if($state==='timeout'){
                    ++$timeouts;
                    continue;
                }
                ++$empty;
            }
            $tested[$hash]=true;
        }
        $sample=Analyses::run('ai_mentions',['entity'=>$entity,'responses'=>$answers]);
        foreach($sample['observations'] as $observation){
            [$factor,$scope]=self::SOURCES[$observation['provider']];
            ++$sources[$factor]['replies'];
            if($observation['entity_text_match'])++$sources[$factor]['entity_matches'];
            $hit=$scope==='page'?in_array($url,$observation['citations'],true)
                :in_array($host,$observation['citation_hosts'],true);
            if($hit)++$sources[$factor]['citing_replies'];
        }
        foreach($sources as $id=>$source){
            $sources[$id]['entity_mentioned']=$source['replies']>0?$source['entity_matches']>0:null;
            $sources[$id]['cited']=$source['replies']>0?$source['citing_replies']>0:null;
        }
        $complete=count($answers)+$empty;
        return ['scope'=>'IMPORTED_SAMPLE_ONLY','provider_verified'=>false,'sources'=>$sources,
            'G22'=>['tested'=>count($tested),'planned'=>count($plan),'percent'=>round(100*count($tested)/count($plan),2)],
            'G28'=>['replies'=>count($answers),'completed'=>$complete,'percent'=>$complete?round(100*count($answers)/$complete,2):null],
            'declared_live_replies'=>$origins['live'],'unlabelled_replies'=>$origins['unspecified'],
            'excluded_simulations'=>$simulated,'excluded_unsupported_locales'=>$unsupported,
            'excluded'=>$excluded,'timeouts'=>$timeouts,'entity_matches'=>$sample['metrics']['entity_matches']];
    }
}
