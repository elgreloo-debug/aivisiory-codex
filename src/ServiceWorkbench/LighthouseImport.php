<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

require_once __DIR__.'/Input.php';
require_once __DIR__.'/../Google/OfflinePageSpeed.php';

use AIVisiory\Google\OfflinePageSpeed;

/** Only the reduced, explicitly imported lab record. No field samples or provider credentials. */
final class LighthouseImport
{
    public const VERSION='imported-lighthouse-page-v3';

    public static function read(array $data,?string $selected,string $lang):array
    {
        $lab=$data['lighthouse']??null;
        if(!is_array($lab)||($data['kind']??null)!=='lab'
            ||array_diff(array_keys($data),['observed_at','kind','lighthouse_performance','lighthouse','_input_origin'])
            ||array_diff(array_keys($lab),['url','device','version','throttling','metrics'])
            ||!is_array($lab['metrics']??null)||array_diff(array_keys($lab['metrics']),['LCP','FCP','TBT','CLS','response_ms']))
            throw new \InvalidArgumentException('INVALID_LAB_RECORD');
        if(!$selected||($lab['url']??null)!==$selected||Input::url($selected)!==$selected)
            throw new \InvalidArgumentException('SELECTED_PAGE_MISMATCH');
        $device=$lab['device']??null;
        $version=$lab['version']??null;
        $mode=$lab['throttling']??null;
        if(!in_array($device,['mobile','desktop'],true)||!is_string($version)
            ||!preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,4}){1,3}$/D',$version)
            ||!in_array($mode,['simulate','devtools','provided'],true)
            ||strtotime(Input::stamp($data['observed_at']??null))>time()+300)
            throw new \InvalidArgumentException('INVALID_LAB_CONTEXT');
        $score=round(Input::number($data['lighthouse_performance']??null,1)*100,2);
        $values=[];
        foreach($lab['metrics'] as $key=>$value)$values[$key]=Input::number($value,3600000);
        $lcp=OfflinePageSpeed::lcp($device,'lab','single',$values['LCP']??null);
        $extra=['fcp_ms'=>$values['FCP']??null,'tbt_ms'=>$values['TBT']??null,'cls'=>$values['CLS']??null];
        if(isset($values['response_ms']))$extra['response_ms']=$values['response_ms'];
        $record=['device'=>$device,'score_percent'=>$score,'lcp'=>$lcp,'lab_metrics'=>$extra,
            'version'=>$version,'throttling'=>$mode,'target_sha256'=>hash('sha256',$selected),'origin'=>'USER_IMPORTED'];
        return ['summary'=>self::summary($record,$lang)]+$record;
    }

    public static function summary(array $lab,string $lang):string
    {
        $device=$lab['device'];
        $version=$lab['version'];
        $score=$lab['score_percent'];
        $values=['LCP'=>$lab['lcp'][$device.'_lab_ms']??null,'FCP'=>$lab['lab_metrics']['fcp_ms']??null,
            'TBT'=>$lab['lab_metrics']['tbt_ms']??null,'CLS'=>$lab['lab_metrics']['cls']??null];
        [$label,$phone,$desktop,$unit]=match($lang){
            'ru'=>['Импортированный лабораторный замер','телефон','компьютер','мс'],
            'uk','ua'=>['Імпортований лабораторний вимір','телефон','комп’ютер','мс'],
            default=>['Imported lab run','mobile','desktop','ms']
        };
        $summary=$label.' · Lighthouse '.$version.' · '.($device==='mobile'?$phone:$desktop).' · '.$score.'/100';
        foreach(['LCP','FCP','TBT','CLS'] as $key){
            if(isset($values[$key]))$summary.=' · '.$key.' '.($key==='CLS'?round($values[$key],4):round($values[$key]).' '.$unit);
        }
        if(isset($lab['lab_metrics']['response_ms'])){
            $title=match($lang){'ru'=>'Ответ сервера','ua','uk'=>'Відповідь сервера',default=>'Server response'};
            $summary.=' · '.$title.' '.round($lab['lab_metrics']['response_ms']).' '.$unit;
        }
        return $summary;
    }
}
