<?php
declare(strict_types=1);
// Read validated KPI JSON from stdin. No network, no acceptance writes.
if(PHP_SAPI!=='cli')exit(77);
chdir(dirname(__DIR__));
$kpi=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if(($kpi['errors']??null)!==[])throw new RuntimeException('Invalid proof');
$cfg=json_decode(file_get_contents('config/local_acceptance_overlay_20261116.json'),true,512,JSON_THROW_ON_ERROR);
if(hash_file('sha256',$cfg['baseline'])!==$cfg['baseline_sha256'])throw new RuntimeException('Changed inventory');
$inventory=array_column(json_decode(file_get_contents($cfg['baseline']),true,512,JSON_THROW_ON_ERROR)['criteria'],null,'id');
$labels=[];$notes=[];
foreach(file('docs/LAUNCH_REPORT_RU.md') as $line){
    $c=array_map('trim',explode('|',$line));
    if(count($c)!==9||!preg_match('/^\d+ %$/D',$c[4]))continue;
    $labels[$c[1]]=$c[2];
    $notes[$c[1]]=preg_replace('/^[\s·.]+|[\s·]+$/u','',preg_replace('/\[.*?\]\(.*?\)/u','',$c[7]));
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
 'accessibility_and_pdfua'=>'Доступность интерфейса и общая проверка экспорта',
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
if(count($rows)+$done!==count($inventory)||count($inventory)!==1779)throw new RuntimeException('Coverage mismatch');
if(($argv[1]??'')==='--csv'){
    echo "\xEF\xBB\xBF";
    foreach([['Приоритет','Очередь','Тип работы','Направление','ID критерия','Объект','Задача','Условие завершения'],...$rows] as $r)
        fputcsv(STDOUT,$r,';','"','');
    exit;
}
echo "# План работ · ".count($rows)." открытых критериев\n\n";
echo "См. [все 45 задач по порядку](LAUNCH_PRIORITY_PLAN_RU.md) и [статус каждой функции](LAUNCH_REPORT_RU.md). Здесь собраны только незакрытые критерии. У нескольких критериев может быть одно исправление. Например, [проверка PDF](PDF_RELEASE_RU.md) общая для 35 сервисов. Внешние и ручные проверки не задерживают локальную разработку.\n\n";
echo "Внутри P0 сначала устранять риски утраты данных и доступа. Следующий доступный пакет — действующие компоненты P03, H20, H26, J13, J19, K15, K16, K18, O05, O15, O16, O18. Для каждого начать с источника и контрольных чисел, затем сравнить сохранённый отчёт до и после исправления. Для остальных факторов — тот же порядок. При наличии разрешённых данных завершить M11, M18 и M22.\n\n";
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
