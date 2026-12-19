<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Analytics.php';
require_once __DIR__.'/KeywordDemand.php';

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

    public static function review(array $input,string $locale):array
    {
        $rules=self::CUES[$locale==='uk'?'ua':$locale]??throw new \InvalidArgumentException('INVALID_LOCALE');
        $analysis=Analytics::keywords($input);
        $rows=[];
        $demand=[];
        $end=$analysis['period']['end'];
        $lastYear=(int)substr($end,0,4)-(substr($end,5)==='12-31'?0:1);
        foreach($input['rows'] as $original){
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
            $rows[]=$entry;
        }
        return ['scope'=>$demand?'IMPORTED_DEMAND_AND_LEXICAL_REVIEW':'LEXICAL_REVIEW_ONLY','provider_verified'=>false,'period'=>$analysis['period'],'rows'=>$rows];
    }
}
