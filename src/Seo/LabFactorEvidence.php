<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** One URL-bound Lighthouse run. No field percentiles or ranking conclusions. */
final class LabFactorEvidence
{
    public const VERSION='single-lighthouse-v1';

    public static function observations(array $lab,string $at):array
    {
        $device=$lab['device'];
        $lcp=$lab['lcp'][$device.'_lab_ms']??null;
        $values=[
            'C01'=>['lcp_ms',$lcp],
            'C03'=>['cls',$lab['lab_metrics']['cls']],
            'C05'=>['fcp_ms',$lab['lab_metrics']['fcp_ms']],
            'C22'=>['response_ms',$lab['lab_metrics']['response_ms']??null],
            'C21'=>['tbt_ms',$lab['lab_metrics']['tbt_ms']],
        ];
        if($device==='mobile')$values['C17']=['lcp_ms',$lcp];
        $out=[];
        foreach($values as $id=>[$key,$value]){
            if($value===null)continue;
            $out[$id]=[
                $key=>$value,'measurement_version'=>self::VERSION,'kind'=>'lab','statistic'=>'single',
                'metric'=>$key,'unit'=>$key==='cls'?'unitless':'ms','device'=>$device,
                'throttling'=>$lab['throttling'],'lighthouse_version'=>$lab['version'],
                'target_sha256'=>$lab['target_sha256'],'observed_at'=>$at,
            ];
        }
        return $out;
    }

    public static function labels(string $lang):array
    {
        $i=match($lang){'ru'=>0,'uk','ua'=>1,default=>2};
        $text=[
            'limit'=>['Один импортированный замер Lighthouse. Он не показывает p75 реальных посетителей.',
                'Один імпортований вимір Lighthouse. Він не показує p75 реальних відвідувачів.',
                'One imported Lighthouse run. This does not measure field p75.'],
            'C01'=>['Проверьте, когда начинается загрузка крупнейшего видимого элемента.',
                'Перевірте, коли починається завантаження найбільшого видимого елемента.',
                'Check when loading starts for the largest visible element.'],
            'C03'=>['Проверьте смещения блоков при загрузке изображений и шрифтов.',
                'Перевірте зміщення блоків під час завантаження зображень і шрифтів.',
                'Check layout shifts as images and fonts load.'],
            'C05'=>['Проверьте стили и скрипты, задерживающие первую отрисовку.',
                'Перевірте стилі та скрипти, які затримують перше відображення.',
                'Check styles and scripts that delay first contentful paint.'],
            'C17'=>['Сравните мобильный LCP при тех же настройках замедления. Это тот же замер, что в C01.',
                'Порівняйте мобільний LCP за тих самих налаштувань уповільнення. Це той самий вимір, що у C01.',
                'Compare mobile LCP under the same throttling settings. This is the same measurement as C01.'],
            'response'=>['Ответ сервера','Відповідь сервера','Server response'],
            'C22'=>['Сравните время ответа основного документа при повторной загрузке. Это один запрос Lighthouse.',
                'Порівняйте час відповіді основного документа під час повторного завантаження. Це один запит Lighthouse.',
                'Compare the main document response time on reload. This measures one Lighthouse request.'],
            'C21'=>['Проверьте долгие задачи в основном потоке. TBT отражает суммарное время блокировки, а не INP.',
                'Перевірте довгі завдання в основному потоці. TBT показує сумарний час блокування, а не INP.',
                'Inspect long main-thread tasks. TBT measures total blocking time and cannot establish INP.'],
        ];
        $out=['version'=>self::VERSION,'ms'=>['мс','мс','ms'][$i]];
        foreach($text as $key=>$values)$out[$key]=$values[$i];
        return $out;
    }
}
