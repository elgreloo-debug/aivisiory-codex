<?php
declare(strict_types=1);
namespace AIVisiory\Recommendations;

/** Deterministic, explainable findings. Never invent GSC metrics or AI citations. */
final class RecommendationEngine {
    private const SEVERITIES = ['critical'=>4,'high'=>3,'medium'=>2,'low'=>1];
    public static function create(array $input): array {
        foreach (['id','project_id','page_id','check_id','severity','title','problem','why','action','verification','evidence'] as $key) {
            if (!array_key_exists($key,$input)) throw new \InvalidArgumentException('Missing '.$key);
        }
        foreach (['id','check_id','title','problem','why','action','verification'] as $key) {
            if (!is_string($input[$key]) || trim($input[$key])==='') throw new \InvalidArgumentException('Invalid '.$key);
        }
        foreach (['project_id','page_id'] as $key) if (!is_int($input[$key]) || $input[$key]<1) throw new \InvalidArgumentException('Invalid '.$key);
        if (!isset(self::SEVERITIES[$input['severity']])) throw new \InvalidArgumentException('Invalid severity');
        if (!is_array($input['evidence']) || !$input['evidence']) throw new \InvalidArgumentException('Evidence required');
        foreach ($input['evidence'] as $e) {
            if (!is_array($e) || !isset($e['type'],$e['source'],$e['observed_at'],$e['value'])) throw new \InvalidArgumentException('Evidence provenance required');
            if (!in_array($e['type'],['FACT','INTERPRETATION'],true) || !is_string($e['source']) || $e['source']==='' || !is_string($e['observed_at']) || !preg_match('/^\d{4}-\d{2}-\d{2}T/', $e['observed_at'])) throw new \InvalidArgumentException('Invalid evidence');
            if (!is_scalar($e['value']) && $e['value']!==null) throw new \InvalidArgumentException('Invalid evidence value');
        }
        $effort=$input['effort']??'medium';
        if (!in_array($effort,['low','medium','high'],true)) throw new \InvalidArgumentException('Invalid effort');
        $status=$input['status']??'OPEN';
        if (!in_array($status,['OPEN','IN_PROGRESS','USER_MARKED_FIXED','VERIFIED_FIXED','STILL_PRESENT','NOT_APPLICABLE'],true)) throw new \InvalidArgumentException('Invalid status');
        $category=$input['category']??null;$factor=$input['factor']??null;$service=$input['service']??null;
        foreach(['category'=>$category,'factor'=>$factor,'service'=>$service] as $field=>$value){
            if($value!==null&&(!is_string($value)||trim($value)===''||strlen($value)>120))throw new \InvalidArgumentException('Invalid '.$field);
        }
        $steps=$input['implementation_steps']??[];
        if(!is_array($steps)||!array_is_list($steps)||count($steps)>30)throw new \InvalidArgumentException('Invalid implementation_steps');
        foreach($steps as $step)if(!is_string($step)||trim($step)===''||strlen($step)>2000)throw new \InvalidArgumentException('Invalid implementation_step');
        $draft=$input['suggested_code_or_content']??null;
        if($draft!==null&&(!is_string($draft)||strlen($draft)>20000))throw new \InvalidArgumentException('Invalid suggested_code_or_content');
        $confidence=$input['confidence']??null;
        if($confidence!==null&&((!is_int($confidence)&&!is_float($confidence))||!is_finite((float)$confidence)||$confidence<0||$confidence>1))throw new \InvalidArgumentException('Invalid confidence');
        $expectedEffect=$input['expected_effect']??null;
        if($expectedEffect!==null&&(!is_array($expectedEffect)||($expectedEffect['type']??null)!=='FORECAST'||array_diff(array_keys($expectedEffect),['type','value','note'])||isset($expectedEffect['value'])&&(!is_int($expectedEffect['value'])&&!is_float($expectedEffect['value'])&&!is_string($expectedEffect['value'])&&$expectedEffect['value']!==null)||isset($expectedEffect['note'])&&!is_string($expectedEffect['note'])))throw new \InvalidArgumentException('Invalid expected_effect');
        $version=$input['analysis_version']??null;
        if($version!==null&&(!is_string($version)||strlen($version)>80||!preg_match('/^[A-Za-z0-9._-]+$/D',$version)))throw new \InvalidArgumentException('Invalid analysis_version');
        $dataSource=$input['data_source']??null;
        if($dataSource!==null&&(!is_string($dataSource)||trim($dataSource)===''||strlen($dataSource)>120))throw new \InvalidArgumentException('Invalid data_source');
        $impact=$input['business_impact']??null;
        if($impact!==null&&(!is_array($impact)||array_diff(array_keys($impact),['traffic','conversion','revenue','ai_visibility','note','status'])||isset($impact['note'])&&!is_string($impact['note'])||isset($impact['status'])&&!in_array($impact['status'],['NOT_ESTIMATED','USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED','PRODUCER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED'],true)))throw new \InvalidArgumentException('Invalid business_impact');
        $score=self::SEVERITIES[$input['severity']]*10+(['low'=>3,'medium'=>2,'high'=>1][$effort]);
        $unquantified=['type'=>'FORECAST','value'=>null,'note'=>'Not quantified without a defensible baseline; no outcome is guaranteed.'];
        $source=$dataSource??($input['evidence'][0]['source']??null);
        $impactRecord=$impact??['traffic'=>null,'conversion'=>null,'revenue'=>null,'ai_visibility'=>null,'note'=>'No business impact estimate supplied.'];
        $impactRecord['status']??='NOT_ESTIMATED';
        $result=['id'=>$input['id'],'recommendation_id'=>$input['id'],'project_id'=>$input['project_id'],'page_id'=>$input['page_id'],'check_id'=>$input['check_id'],'severity'=>$input['severity'],'priority_score'=>$score,'priority_model'=>'SEVERITY_AND_EFFORT_V1','priority_breakdown'=>['severity_points'=>self::SEVERITIES[$input['severity']]*10,'effort_points'=>['low'=>3,'medium'=>2,'high'=>1][$effort],'unscored_dimensions'=>['traffic_impact','conversion_impact','revenue_impact','ai_visibility','confidence','data_quality','dependencies','estimated_cost']],'effort'=>$effort,'estimated_effort'=>['level'=>$effort,'status'=>'USER_SUPPLIED_OR_DEFAULTED_NOT_INDEPENDENTLY_VERIFIED'],'title'=>$input['title'],'problem'=>$input['problem'],'why'=>$input['why'],'action'=>$input['action'],'verification'=>$input['verification'],'verification_method'=>$input['verification'],'evidence'=>$input['evidence'],'evidence_source'=>['source'=>$source,'observed_at'=>$input['evidence'][0]['observed_at']??null,'scope'=>'RECOMMENDATION_ENGINE_EVIDENCE'],'data_source'=>$source,'business_impact'=>$impactRecord,'implementation_steps'=>$steps,'suggested_code_or_content'=>$draft,'auto_apply'=>false,'confidence'=>$confidence,'confidence_status'=>$confidence===null?'NOT_ASSESSED':'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED','factor'=>$factor,'category'=>$category,'service'=>$service,'status'=>$status,'current_status'=>$status,'expected_effect'=>$expectedEffect??$unquantified,'observed_impact'=>null,'priority_inputs'=>['severity'=>$input['severity'],'effort'=>$effort,'confidence'=>$confidence,'dependencies'=>['status'=>'NOT_ASSESSED','items'=>[]],'estimated_cost'=>null],'cost_basis'=>['status'=>'UNKNOWN_NOT_ZERO','currency'=>null,'amount'=>null,'source'=>null],'analysis_version'=>$version,'created_at'=>$input['created_at']??null,'updated_at'=>$input['updated_at']??null,'recommendation_contract_version'=>'recommendation-contract-v505-static'];
        // Keep source-specific names while exposing the common customer contract.
        $result['recommended_fix']=$result['action'];
        $result['evidence_source']=['source'=>$source,'observed_at'=>$input['evidence'][0]['observed_at']??null,'scope'=>'RECOMMENDATION_ENGINE_EVIDENCE'];
        $result['priority_inputs']['dependencies_status']='NOT_ASSESSED';
        $result['priority_inputs']['estimated_cost_status']='NOT_ASSESSED';
        foreach(['created_at','updated_at'] as $timestamp)if($result[$timestamp]!==null&&(!is_string($result[$timestamp])||!preg_match('/^\d{4}-\d{2}-\d{2}(?:T| )/', $result[$timestamp])))throw new \InvalidArgumentException('Invalid '.$timestamp);
        return $result;
    }
    public static function prioritize(array $items): array {
        usort($items,static fn(array $a,array $b):int=>($b['priority_score']<=>$a['priority_score']) ?: strcmp($a['id'],$b['id']));
        return $items;
    }
    public static function recheck(array $item,bool $checkPassed,string $observedAt,array $newEvidence):array {
        if (!in_array($item['status'],['OPEN','IN_PROGRESS','USER_MARKED_FIXED','STILL_PRESENT','VERIFIED_FIXED'],true)) throw new \DomainException('Cannot recheck');
        if (!$newEvidence) throw new \InvalidArgumentException('New evidence required');
        $probe=self::create(array_merge($item,['evidence'=>$newEvidence]));
        $item['status']=$checkPassed?'VERIFIED_FIXED':'STILL_PRESENT';
        $item['last_checked_at']=$observedAt;
        $item['verification_evidence']=$probe['evidence'];
        return $item;
    }
}
