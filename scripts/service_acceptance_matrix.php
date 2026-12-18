<?php
declare(strict_types=1);
// php scripts/service_acceptance_matrix.php < kpi.json
if(PHP_SAPI!=='cli')exit(77);
$kpi=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if(($kpi['errors']??null)!==[])throw new RuntimeException('Stale acceptance evidence');
$gates=[
    'complete_specification'=>'Контракт',
    'all_branch_oracles'=>'Расчёты',
    'invalid_empty_boundary'=>'Входы',
    'row_size_time_limits'=>'Лимиты',
    'repeat_cancel_retry'=>'Повтор и отмена',
    'recommendation_chain'=>'Рекомендации',
    'persistence_and_access'=>'Доступ и история',
    'browser_all_locales'=>'Браузеры',
    'visual_pdf_and_reading_order'=>'Вид PDF',
    'accessibility_and_pdfua'=>'Доступность'
];
$catalog=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,64,JSON_THROW_ON_ERROR);
$services=array_column($catalog,'title_ru','id');
$counts=array_fill_keys(array_keys($gates),0);
$lines=[];
$complete=0;
foreach($services as $id=>$title){
    $key='service/'.$id;
    $missing=$kpi['missing'][$key]??[];
    if(in_array($key,$kpi['service']['ids'],true)!==($missing===[])||array_diff($missing,array_keys($gates))||count($missing)!==count(array_unique($missing)))
        throw new RuntimeException("Missing or inconsistent gate inventory for $id");
    $cells=[];
    foreach($gates as $name=>$label){
        $passed=!in_array($name,$missing,true);
        if($passed)$counts[$name]++;
        $cells[]=$passed?'✓':'—';
    }
    $score=count($gates)-count($missing);
    if(!$missing)$complete++;
    $link=$score?"[$title](../verification/full-acceptance/service/$id.json)":$title;
    $lines[$id]=[$score,"| $link | $score/10 | ".implode(' | ',$cells).' |'];
}
if(count($services)!==$kpi['service']['total']||count($services)*count($gates)!==$kpi['service']['total_gates']
    ||$complete!==$kpi['service']['accepted']||array_sum($counts)!==$kpi['service']['verified_gates'])
    throw new RuntimeException('Service totals disagree with the verified records');
uasort($lines,static fn($a,$b)=>$b[0]<=>$a[0]);
echo "# №32 · Приёмка сервисов\n\n";
echo "Принято $complete из ".count($services)." сервисов. Подтверждено ".array_sum($counts)." из ".$kpi['service']['total_gates']." условий.\n\n";
echo "✓ — условие подтверждено. Прочерк — полного подтверждения нет. Первыми показаны ближайшие к приёмке сервисы. [План и следующие проверки](LAUNCH_REPORT_RU.md).\n\n";
echo '| Сервис | Зачтено | '.implode(' | ',$gates)." |\n";
echo '|---|---:|'.str_repeat(':---:|',count($gates))."\n";
foreach($lines as [, $line])echo $line."\n";
echo '| **Всего** | **'.array_sum($counts).'** | '.implode(' | ',$counts)." |\n";
