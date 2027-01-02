<?php
declare(strict_types=1);
// Read validated KPI JSON from stdin. No network, no acceptance writes.
if(PHP_SAPI!=='cli')exit(77);
chdir(dirname(__DIR__));
$kpi=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$staleFactorRecords=[];$unclassifiedErrors=[];
foreach(($kpi['errors']??[]) as $object=>$reason){
    if(str_starts_with((string)$object,'factor/')&&str_starts_with((string)$reason,'changed file '))$staleFactorRecords[$object]=$reason;
    else $unclassifiedErrors[$object]=$reason;
}
if($unclassifiedErrors!==[])throw new RuntimeException('Invalid proof: '.implode(', ',array_keys($unclassifiedErrors)));
$cfg=json_decode(file_get_contents('config/local_acceptance_overlay_20261116.json'),true,512,JSON_THROW_ON_ERROR);
if(hash_file('sha256',$cfg['baseline'])!==$cfg['baseline_sha256'])throw new RuntimeException('Changed inventory');
$inventory=array_column(json_decode(file_get_contents($cfg['baseline']),true,512,JSON_THROW_ON_ERROR)['criteria'],null,'id');
$expectedFactorGates=[];
foreach($inventory as $criterionId=>$_){
    $parts=explode(':',$criterionId);
    if(count($parts)===3&&$parts[0]==='factor')$expectedFactorGates['factor/'.$parts[1]][]=$parts[2];
}
$historicalFactorGates=[];$historicalFactorComplete=0;$staleFactorGateTotal=0;$staleSources=[];
foreach($staleFactorRecords as $object=>$reason){
    $recordPath='verification/full-acceptance/'.$object.'.json';
    if(!is_file($recordPath))throw new RuntimeException("Missing stale factor record $object");
    $record=json_decode(file_get_contents($recordPath),true,512,JSON_THROW_ON_ERROR);
    $gates=array_keys($record['gates']??[]);
    $historicalFactorGates[$object]=$gates;
    $expected=$expectedFactorGates[$object]??[];
    $staleFactorGateTotal+=count($expected);
    if(count(array_intersect($expected,$gates))===count($expected))$historicalFactorComplete++;
    foreach(($record['sources']??[]) as $source=>$sha){
        if(is_file($source)&&hash_file('sha256',$source)!==$sha)$staleSources[$source]=true;
    }
}
$labels=[];$notes=[];
foreach(file('docs/LAUNCH_REPORT_RU.md') as $line){
    $c=array_map('trim',explode('|',$line));
    if(count($c)!==9||!preg_match('/^\d+ %$/D',$c[4]))continue;
    $labels[$c[1]]=$c[2];
    // Keep descriptive link text. Numeric progress badges belong in the KPI table.
    $plain=preg_replace('/\[([^\]]+)\]\([^)]+\)/u','$1',$c[7]);
    $notes[$c[1]]=preg_replace('~^(?:\d+/\d+\s*·\s*|[\s·.]+)|[\s·]+$~u','',$plain);
}
$groups=[];$plan=[];
foreach(file('docs/LAUNCH_PRIORITY_PLAN_RU.md') as $line){
    if(preg_match('/^## (P[0-4]) /',$line,$m))$priority=$m[1];
    if(preg_match('/^\|(\d+)\|№/u',$line,$m))$plan[(int)$m[1]]=[$priority,trim(explode('|',$line)[2])];
    if(preg_match('/^\| ([^|]+) \| ([A-Z]\d\d(?: [A-Z]\d\d)*) \| ([^|]+) \|/u',$line,$m)){
        foreach(explode(' ',$m[2]) as $id)$groups[$id]=[$m[1],$m[3]];
    }
}
if(count($plan)!==34)throw new RuntimeException('Missing plan');
$common=[
 'data:retention-approval'=>[6,'Решение владельца'],'data:cleanup'=>[6,'Разработка'],'data:account'=>[6,'Разработка'],
 'backup:recovery'=>[7,'Тест восстановления'],'backup:offsite'=>[7,'BLOCKED_EXTERNAL'],
 'production:local'=>[8,'Локальный аудит'],'production:infrastructure'=>[8,'BLOCKED_EXTERNAL'],
 'imports:real-examples'=>[9,'BLOCKED_EXTERNAL'],'imports:schemas'=>[10,'Разработка'],'imports:factor-chain'=>[10,'Разработка'],
 'integration:google'=>[11,'BLOCKED_EXTERNAL'],'ui:pages'=>[15,'Разработка'],'ui:states'=>[15,'Разработка'],
 'ui:manual'=>[16,'MANUAL_REQUIRED'],'ui:accessibility'=>[16,'Разработка'],'pdf:visual'=>[17,'MANUAL_REQUIRED'],
 'pdf:ua'=>[17,'MANUAL_REQUIRED'],'operators:archives'=>[18,'Разработка'],'operators:finance'=>[18,'Разработка'],
 'operators:refund-policy'=>[18,'Решение владельца'],'payments:commercial'=>[20,'Решение владельца'],
 'payments:sandbox'=>[23,'BLOCKED_EXTERNAL'],'history:presentation'=>[25,'Разработка'],'pilot:real'=>[34,'BLOCKED_EXTERNAL']
];
$actions=[
 'source_contract'=>'Источник, дата, полнота и область данных',
 'algorithm_and_counterexamples'=>'Независимый расчёт и контрпримеры',
 'recommendation_ui_pdf_reanalysis'=>'Рекомендация, сохранение, экспорт и повторный анализ',
 'browser_all_locales'=>'Все режимы и состояния в целевых браузерах, EN/RU/UA',
 'accessibility_and_pdfua'=>'Общая ручная матрица: проверить скринридером интерфейс каждого сервиса и связанный отчёт; PDF/UA-1 машинно PASS по общему протоколу',
 'specification'=>'Смысл, единицы и границы вывода'
];
$rows=[];
foreach($inventory as $id=>$row){
    $parts=explode(':',$id);
    if(count($parts)===2){
        if(($cfg['overrides'][$id]['status']??'')==='COMPLETE_LOCAL')continue;
        if(!isset($common[$id]))throw new RuntimeException($id);
        [$order,$status]=$common[$id];
        $name=$labels[$id];$group=$plan[$order][1];$task=$notes[$id]?:$row['criterion'];
    }else{
        [$kind,$code,$gate]=$parts;
        if($kind==='factor'&&isset($historicalFactorGates['factor/'.$code])){
            if(in_array($gate,$historicalFactorGates['factor/'.$code],true))continue;
        }
        if(!in_array($gate,$kpi['missing']["$kind/$code"]??[],true))continue;
        $name=$labels[$code];$task=$actions[$gate];
        if($kind==='service'){
            $order=1;$group='Сервисы';$status='MANUAL_REQUIRED';
        }else{
            $order=2;
            if(!isset($groups[$code]))throw new RuntimeException("Missing scope $code");
            [$group,$check]=$groups[$code];
            $status=in_array($code,['M11','M18','M22'],true)?'BLOCKED_EXTERNAL':'Разработка и проверка';
            $task.='. '.($status==='BLOCKED_EXTERNAL'?$notes[$code]:$check);
        }
    }
    if(!preg_match('//u',$task.$group.$name.$row['criterion']))throw new RuntimeException("Invalid UTF-8 $id");
    $rows[]=[$plan[$order][0],$order,$status,$group,$id,$name,$task,$row['criterion']];
}
usort($rows,static fn($a,$b)=>[$a[1],$a[2]==='BLOCKED_EXTERNAL',$a[3],explode(':',$a[4])[1]]<=>[$b[1],$b[2]==='BLOCKED_EXTERNAL',$b[3],explode(':',$b[4])[1]]);
$done=$kpi['service']['verified_gates']+$kpi['factor']['verified_gates'];
foreach($inventory as $id=>$_)if(substr_count($id,':')===1&&($cfg['overrides'][$id]['status']??'')==='COMPLETE_LOCAL')$done++;
$staleFactorRows=0;
foreach($rows as $r){
    $parts=explode(':',$r[4]);
    if(($parts[0]??null)==='factor'&&isset($staleFactorRecords['factor/'.($parts[1]??'')]))$staleFactorRows++;
}
if(count($rows)+$done+($staleFactorGateTotal-$staleFactorRows)!==count($inventory)||count($inventory)!==1779)throw new RuntimeException('Coverage mismatch');
if(($argv[1]??'')==='--csv'){
    echo "\xEF\xBB\xBF";
    foreach([['Приоритет','Очередь','Тип работы','Направление','ID критерия','Объект','Задача','Условие завершения'],...$rows] as $r)
        fputcsv(STDOUT,$r,';','"','');
    exit;
}
echo "# План работ · ".count($rows)." открытых критериев".($staleFactorRecords?' · '.count($staleFactorRecords).' факторных записей на переаттестации':'')."\n\n";
echo "См. [все 45 задач по порядку](LAUNCH_PRIORITY_PLAN_RU.md) и [статус каждой функции](LAUNCH_REPORT_RU.md). Здесь собраны незакрытые критерии из реестра; несколько критериев могут использовать одно общее доказательство. Например, [машинная проверка PDF](PDF_RELEASE_RU.md) общая для 35 сервисов.\n\n";
echo "Внутри P0 сначала проверить жизненный цикл данных, доступ и восстановление. Для M11, M18 и M22 нужны разрешённые обезличенные выгрузки.\n\n";
echo "**Состояние подтверждений.** Браузерный прогон всех 35 сервисов в Chromium, Firefox и WebKit прошёл на `58496015` для EN/RU/UK и ширины 390/1280 px; axe нарушений — 0. Полный PDF/UA workflow на `d4142ad0` подтвердил 322 файла через veraPDF; протокол проверки зависимостей — [d4142ad0](../verification/rechecks/d4142ad0eae7772298be34d8fdc39a7aeafe117e.json). Сейчас {$kpi['service']['verified_gates']}/{$kpi['service']['total_gates']} условий сервиса и {$kpi['service']['accepted']}/{$kpi['service']['total']} полностью принятых сервисов; {$kpi['factor']['verified_gates']}/{$kpi['factor']['total_gates']} факторных условий и {$kpi['factor']['accepted']}/{$kpi['factor']['total']} полностью принятых факторов. Сервисам нужен ручной скринридерный критерий; VoiceOver/Orca и физический iPhone не проверены. M11/M18/M22 требуют подтверждённых данных Merchant Center, остатков и воронки покупок.\n\n";
echo "**Как объединяем работу без потери возможностей.** 35 сервисных записей остаются отдельными для честной приёмки, но ручную проверку можно выполнить одной матрицей по всем сервисам и языкам. `ui:manual` и `ui:accessibility` можно проверить в той же сессии. PDF/UA и визуальный просмотр идут в одном пакете документов с отдельными отметками для порядка чтения и внешнего вида. M11/M18/M22 остаются в каталоге: для проекта без магазина показывать «не применимо» или «нет данных», а не ложный PASS; для магазина сохранять исходные проверки. VPS, внешнее восстановление и платежи выполнять на заключительном этапе.\n\n";
if($staleFactorRecords){
    $sources=array_keys($staleSources);sort($sources);
    echo "**Переаттестация факторов.** Текущий KPI показывает {$kpi['factor']['accepted']}/{$kpi['factor']['total']}: {$staleFactorGateTotal} подтверждений не засчитываются из-за изменений общих зависимостей ".implode(', ',$sources).". Это блокировка доказательств, а не зарегистрированные дефекты. Исторически полностью принятых факторов: {$historicalFactorComplete}/{$kpi['factor']['total']}. M11/M18/M22 дополнительно требуют реальных исходных данных.\n\n";
}
echo "| Приоритет | Очередь | Направление | Критериев |\n|---|---|---|---:|\n";
foreach(array_count_values(array_column($rows,1)) as $n=>$count)echo "| {$plan[$n][0]} | $n | {$plan[$n][1]} | $count |\n";
$last=null;
foreach($rows as [$p,$order,$status,$group,$id,$name,$task]){
    if($last!==$group){
        $last=$group;
        echo "\n## $p · $order · $group\n\n| ID | Объект | Тип работы | Что проверить |\n|---|---|---|---|\n";
    }
    echo "| `$id` | $name | $status | $task |\n";
}
