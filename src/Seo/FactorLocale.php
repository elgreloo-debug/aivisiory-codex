<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/FactorPresentation.php';

final class FactorLocale
{
    public static function names(string $lang):array
    {
        $locale=match($lang){'ru'=>'ru','uk','ua'=>'uk',default=>'en'};
        static $cache=[];
        return $cache[$locale]??=json_decode(file_get_contents(__DIR__."/../../config/factor_names_$locale.json"),true,8,JSON_THROW_ON_ERROR);
    }

    // Localize the view only. Evidence, identifiers and the saved snapshot remain unchanged.
    public static function coverage(?array $coverage,string $lang):?array
    {
        if(!$coverage||empty($coverage['factors']))return $coverage;
        $names=self::names($lang);
        $locale=match($lang){'ru'=>'ru','uk','ua'=>'uk',default=>'en'};
        $dictionary=FactorPresentation::dictionary($locale);
        $limits=match($locale){
            'ru'=>['Для этой проверки недостаточно данных.','Результат относится только к полученному HTML.','Проверен только сохранённый ответ сервера.'],
            'uk'=>['Для цієї перевірки бракує даних.','Результат стосується лише отриманого HTML.','Перевірено лише збережену відповідь сервера.'],
            default=>['Insufficient data for this check.','Based on captured HTML only.','Only the recorded HTTP response was checked.']
        };
        foreach($coverage['factors'] as &$row){
            $id=$row['factor_id'];
            $row['name']=$names[$id]??$id;
            if($locale==='en')continue;
            $status=$row['status'];
            $display=$status==='NOT_MEASURED'?[]:FactorPresentation::check([
                'code'=>$id,'status'=>$status,'source'=>$row['source'],'evidence'=>$row['evidence']
            ],$locale);
            $row['recommendation']=$display['recommendation']??$dictionary['recommendations'][$status];
            $row['limitation']=$display['limitation']??$limits[$status==='NOT_MEASURED'?0:($row['source']==='HTTP_CAPTURE'?2:1)];
        }
        return $coverage;
    }
}
