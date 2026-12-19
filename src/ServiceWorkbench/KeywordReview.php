<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Analytics.php';
require_once __DIR__.'/KeywordDemand.php';
require_once __DIR__.'/TopicLinks.php';
require_once __DIR__.'/Analyses.php';

/** Textual cues for editorial review only. Never overwrite an imported classification. */
final class KeywordReview
{
    private const CUES=[
        'en'=>[
            'informational'=>'how to|what is|tutorial|manual|history|instructions',
            'commercial'=>'compare|comparison|versus|vs|reviews',
            'transactional'=>'buy|order|book now|add to cart',
            'navigational'=>'sign in|log in|login|official website',
            'local'=>'near me|nearby|near (?!future\b|term\b|miss\b)[\p{L}]+|closest',
            'negative'=>'not|never|without|don[\x27’]t|no',
        ],
        'ru'=>[
            'informational'=>'как|что такое|руководство|история|инструкция',
            'commercial'=>'сравнить|сравнение|отзывы|обзор',
            'transactional'=>'купить|приобрести|заказать|забронировать|в корзину',
            'navigational'=>'личный кабинет|войти|вход|официальный сайт',
            'local'=>'рядом|поблизости|ближайший|недалеко от',
            'negative'=>'не|без|никогда',
        ],
        'ua'=>[
            'informational'=>'як|що таке|посібник|історія|інструкція',
            'commercial'=>'порівняти|порівняння|відгуки|огляд',
            'transactional'=>'купити|придбати|замовити|забронювати|у кошик',
            'navigational'=>'особистий кабінет|увійти|вхід|офіційний сайт',
            'local'=>'поруч|поблизу|найближчий|неподалік',
            'negative'=>'не|без|ніколи',
        ],
    ];

    /** Exact declared tokens, including single-character brands. No entity inference. */
    public static function coverage(mixed $sample):array
    {
        if(!is_array($sample)||array_diff(array_keys($sample),['text','targets']))
            throw new \InvalidArgumentException('INVALID_TERM_SAMPLE');
        $text=Input::text($sample['text']??null,65536,true);
        $targets=$sample['targets']??null;
        if(!is_array($targets)||!array_is_list($targets)||!$targets||count($targets)>200)
            throw new \InvalidArgumentException('INVALID_TARGETS');
        $terms=[];
        foreach($targets as $target){
            $token=mb_strtolower(Input::text($target,150),'UTF-8');
            if(!preg_match('/^[\p{L}\p{N}][\p{L}\p{M}\p{N}]*$/uD',$token)||isset($terms['t:'.$token]))
                throw new \InvalidArgumentException('AMBIGUOUS_TARGET');
            $terms['t:'.$token]=false;
        }
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*/u',mb_strtolower($text,'UTF-8'),$tokens);
        foreach($tokens[0] as $token)if(isset($terms['t:'.$token]))$terms['t:'.$token]=true;
        $matched=count(array_filter($terms));
        return ['scope'=>'LITERAL_TOKENS_ONLY','requested'=>count($terms),'matched'=>$matched,
            'coverage_percent'=>round(100*$matched/count($terms),4),'missing_indexes'=>array_keys(array_values($terms),false,true)];
    }

    private static function observation(mixed $sample,string $keyword,array $period):array
    {
        if(!is_array($sample)||array_diff(array_keys($sample),['observed_at','location','description','result']))
            throw new \InvalidArgumentException('INVALID_OBSERVATION');
        $row=$sample['result']??null;
        if(!is_array($row)||array_diff(array_keys($row),['url','position','features','snippet']))
            throw new \InvalidArgumentException('INVALID_SEARCH_RESULT');
        $snapshot=Analyses::run('rank_tracking',['keyword'=>$keyword,'location'=>$sample['location']??null,
            'observed_at'=>$sample['observed_at']??null,'rows'=>[$row]]);
        $date=substr($snapshot['observed_at'],0,10);
        if($date<$period['start']||$date>$period['end'])throw new \InvalidArgumentException('OBSERVATION_OUTSIDE_PERIOD');
        $result=$snapshot['observations'][0];
        $description=array_key_exists('description',$sample)?Input::text($sample['description'],3000):null;
        $snippet=$result['snippet']??'';
        return ['observed_at'=>$snapshot['observed_at'],'location'=>$snapshot['location'],'position'=>$result['position'],
            'snippet_observed'=>$snippet!=='','description_match'=>$description===null||$snippet===''?null:$description===$snippet,
            'product_result_reported'=>isset($result['features'])?in_array('product-result',$result['features'],true):null];
    }

    public static function review(array $input,string $locale):array
    {
        $rules=self::CUES[$locale==='uk'?'ua':$locale]??throw new \InvalidArgumentException('INVALID_LOCALE');
        $analysis=Analytics::keywords($input);
        $rows=[];
        $demand=[];
        $observations=[];
        $coverage=[];
        $end=$analysis['period']['end'];
        $lastYear=(int)substr($end,0,4)-(substr($end,5)==='12-31'?0:1);
        foreach($input['rows'] as $original){
            if(array_key_exists("coverage",$original))$coverage[Input::key($original["keyword"])]=self::coverage($original["coverage"]);
            if(array_key_exists('observation',$original))
                $observations[Input::key($original['keyword'])]=self::observation($original['observation'],$original['keyword'],$analysis['period']);
            if(!array_key_exists('demand',$original))continue;
            if(!is_array($original['demand']))throw new \InvalidArgumentException('INVALID_DEMAND');
            $demand[Input::key($original['keyword'])]=KeywordDemand::analyze($original['demand'],$lastYear);
        }
        foreach($analysis['keywords'] as $item){
            $query=Input::key($item['keyword']);
            $hits=[];
            foreach($rules as $intent=>$pattern){
                if(preg_match('~(?<![\p{L}\p{N}_])(?:'.$pattern.')(?![\p{L}\p{N}_])~u',$query,$match))
                    $hits[$intent]=$match[0];
            }
            $negative=isset($hits['negative']);
            unset($hits['negative']);
            $local=isset($hits['local']);
            $primary=$hits;
            unset($primary['local']);
            // A login page may be the subject of a comparison, not the destination.
            if(isset($primary['commercial'],$primary['navigational']))unset($primary['navigational']);
            $suggestion=match(true){
                $negative||count($primary)>1=>'unknown',
                count($primary)===1=>array_key_first($primary),
                $local=>'local',
                default=>'unknown',
            };
            $entry=['keyword'=>$item['keyword'],'imported'=>$item['intent'],'suggestion'=>$suggestion,
                'local_cue'=>$local&&!$negative,'cues'=>$hits,'negation'=>$negative,
                'conflict'=>$suggestion!=='unknown'&&$item['intent']!=='unknown'&&$suggestion!==$item['intent']];
            if(isset($demand[$query]))$entry['demand']=$demand[$query];
            if(isset($observations[$query]))$entry['observation']=$observations[$query];
            if(isset($coverage[$query]))$entry["coverage"]=$coverage[$query];
            $rows[]=$entry;
        }
        $map=array_key_exists('topic_map',$input)?['topic_map'=>TopicLinks::review($input['topic_map'])]:[];
        $scope=($observations||$coverage||$map)?'IMPORTED_KEYWORD_REVIEW':($demand?'IMPORTED_DEMAND_AND_LEXICAL_REVIEW':'LEXICAL_REVIEW_ONLY');
        return ['scope'=>$scope,'provider_verified'=>false,'period'=>$analysis['period'],'rows'=>$rows]+$map;
    }
}
