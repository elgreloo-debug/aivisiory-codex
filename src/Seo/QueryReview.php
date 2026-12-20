<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

use AIVisiory\ServiceWorkbench\Input;

/** Literal, language-specific cues. A conflict is unknown, never an inferred conversion. */
final class QueryReview
{
    private const CUES=[
        'en'=>['how to|what is|instructions for','compare|comparison|review|vs|best','buy|order|book now','sign in|log in|login|official site','near me|nearby|near','not|never|without|no|don’t|do not',"don't"],
        'ru'=>['как|что такое|инструкция','сравнить|сравнение|обзор|лучшие','купить|заказать|забронировать','войти|личный кабинет|официальный сайт','рядом со мной|поблизости|рядом','не|без|нет'],
        'uk'=>['як|що таке|інструкція','порівняти|порівняння|огляд|найкращі','купити|замовити|забронювати','увійти|особистий кабінет|офіційний сайт','поруч зі мною|поблизу|поруч','не|без|ні']
    ];
    public static function contains(string $text,string $term):bool
    {
        $pattern='~(?<![\p{L}\p{M}\p{N}_])'.preg_quote($term,'~').'(?![\p{L}\p{M}\p{N}_])~u';
        $result=preg_match($pattern,$text);
        if($result===false)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
        return $result===1;
    }

    public static function classify(mixed $input,callable $add):void
    {
        if(!is_array($input)||count($input)!==2)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
        $query=Input::key(Input::text($input['query']??null,240));
        $lang=Input::key(Input::text($input['language']??null,2));
        $dictionary=self::CUES[$lang==='ua'?'uk':$lang]??null;
        if(!$dictionary)throw new \InvalidArgumentException('INVALID_HTML_INPUT');
        $matches=[];
        foreach($dictionary as $i=>$terms){
            foreach(explode('|',$terms) as $term){
                if(self::contains($query,$term)){$matches[$i]=$term;break;}
            }
        }
        $negated=isset($matches[5])||isset($matches[6]);
        $hits=array_intersect_key($matches,array_flip([0,1,2,3]));
        $categories=['informational','commercial','transactional','navigational'];
        $intent=!$negated&&count($hits)===1?$categories[array_key_first($hits)]:null;
        $proof=['language'=>$lang,'query'=>$query,'cues'=>array_values($matches),'negation'=>$negated];
        $add('B07',$intent,$proof,$intent===null);
        foreach($categories as $i=>$name){
            $add('J0'.($i+1),$intent===null?null:$intent===$name,$proof+['category'=>$name],false);
        }
        $add('J05',$negated?null:isset($matches[4]),$proof,false);
    }
}
