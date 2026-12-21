<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\SavedMetricComparison as History;

/** Matched observations, plus one changed and one missing identity for each service. */
final class SavedScopeCases {
    public static function next(string $service,array $data):array {
        switch($service){
            case 'cannibalization':
                $data['start']='2026-11-01';
                $data['end']='2026-11-26';
                $data['rows'][0]['date']='2026-11-20';
                $data['rows'][1]['date']='2026-11-21';
                break;
            case 'search_intent':
            case 'ai_page_analysis':
                $data['suggestions'][]=['problem'=>'Missing metadata','suggested_content'=>'Review the snippet before publication','fact_ids'=>['f1']];
                break;
            case 'pagespeed': $data['lcp_ms']=[900,1000,1800,2000];break;
            case 'mobile': $data['content_width']=375;break;
            case 'rank_tracking': $data['rows'][0]['position']=4;$data['observed_at']='2026-10-27T10:00:00Z';break;
            case 'competitor_analysis':
            case 'content_gaps': $data['pages'][0]['keywords'][]='brake pads';break;
            case 'ai_mentions': $data['responses'][0]['answer']='No matching entity';break;
            case 'backlinks': $data['rows'][0]['nofollow']=true;break;
            case 'keyword_research':
            case 'keyword_recommendations': $data['rows'][0]['volume']=120;break;
            case 'revenue_attribution': $data['orders'][0]['revenue_cents']=151;break;
            default: throw new LogicException('No case for '.$service);
        }
        return $data;
    }

    public static function check(array $before,array $after):int {
        $service=$before['service'];
        $d=$after['detail'];
        $field=match($service){
            'cannibalization'=>'query_page_summaries',
            'search_intent','ai_page_analysis'=>'facts',
            'pagespeed'=>'kind','mobile'=>'metrics',
            'rank_tracking'=>'location',
            'competitor_analysis','content_gaps'=>'pages',
            'ai_mentions'=>'observations',
            'backlinks'=>'target_url',
            'keyword_research','keyword_recommendations'=>'keywords',
            'revenue_attribution'=>'model'
        };
        $missing=$d;
        unset($missing[$field]);
        switch($field){
            case 'query_page_summaries':$d[$field][0]['query']='other';break;
            case 'facts':$d['facts']['f1']='Different fact';break;
            case 'kind':$d['kind']='lab';$d['metrics']=['lighthouse_performance'=>0.8];break;
            case 'metrics':$d['metrics']['viewport_width']=390;break;
            case 'location':$d[$field]='Paris';break;
            case 'pages':$d[$field]['https://different.example/']=['brake parts'];break;
            case 'observations':$d[$field][0]['model']='another';break;
            case 'target_url':$d[$field]='https://large.example/other';break;
            case 'keywords':$d[$field][0]['keyword']='other';break;
            case 'model':$d[$field]='last_touch';break;
        }
        $more=[$d,$missing];
        $original=$after['detail'];
        if(in_array($service,['mobile','pagespeed'],true)){
            $more[]=['observed_at'=>null]+$original;
            $more[]=['metrics'=>[]]+$original;
            if($service==='pagespeed'){
                $subset=$original;
                unset($subset['metrics']['inp_ms']);
                $more[]=$subset;
            }else{
                $invalid=$original;
                $invalid['metrics']['viewport_width']=0;
                $more[]=$invalid;
            }
        }
        if($field==='facts'){
            $more[]=['provider'=>'another provider']+$original;
            $more[]=['model'=>'another model']+$original;
            $more[]=['observed_at'=>null]+$original;
            $more[]=['facts'=>[]]+$original;
            $more[]=['suggestions'=>[]]+$original;
        }
        if($field==='location'){
            foreach([0,1001,4.5,'4',null] as $position){
                $bad=$original;
                $bad['observations'][0]['position']=$position;
                $more[]=$bad;
            }
            $more[]=['observed_at'=>null]+$original;
            $more[]=['observations'=>[]]+$original;
            $more[]=['observations'=>[['url'=>'https://large.example/other','position'=>4]]]+$original;
            $more[]=['observations'=>array_merge($original['observations'],$original['observations'])]+$original;
            $more[]=['keyword'=>'different']+$original;
            $more[]=['source_label'=>'other-source']+$original;
        }
        if($field==='model'){
            $more[]=['currency'=>'EUR']+$original;
            $altered=$original;
            $altered['allocations'][0]['channel']='different';
            $more[]=$altered;
        }
        if($field==='observations'){
            foreach(['provider'=>'another-provider','prompt_sha256'=>str_repeat('1',64)] as $name=>$value){
                $altered=$original;
                $altered['observations'][0][$name]=$value;
                $more[]=$altered;
            }
            $more[]=['observations'=>array_merge($original['observations'],$original['observations'])]+$original;
        }
        if($field==='keywords'){
            $altered=$original;
            $altered['keywords'][0]['target_url']='https://large.example/other';
            $more[]=$altered;
        }
        if(in_array($field,['keywords','pages'],true)){
            $reversed=[$field=>array_reverse($original[$field],$field==='pages')]+$original;
            if(History::compare($before,['detail'=>$reversed]+$after)['status']!=='COMPARABLE')
                throw new RuntimeException('Order mismatch '.$service);
        }
        foreach($more as $bad){
            $result=History::compare($before,['detail'=>$bad]+$after);
            if($result['status']!=='INCOMPARABLE'||$result['groups']||!$result['reason'])
                throw new RuntimeException('False comparison '.$service);
        }
        return count($more);
    }
}
