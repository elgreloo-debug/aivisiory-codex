<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/SiteMetrics.php';

/** Read-only breakdown of the complete filtered result before SQL pagination. */
final class ReportOverview
{
    // Label and measure columns are explicit. Never treat dates, HTTP codes or IDs as amounts.
    private const MEASURES = [
        44=>[0,1],47=>[0,2],48=>[0,1],49=>[0,2],50=>[0,3],51=>[0,3],
        52=>[0,2],53=>[0,1],54=>[0,1],55=>[0,1],56=>[0,1],57=>[0,1],58=>[0,2],
        59=>[0,2],62=>[0,1],63=>[0,1],69=>[0,2],70=>[0,2],71=>[2,3],72=>[0,3],
        75=>[0,1],76=>[0,1],78=>[1,2],83=>[2,4],86=>[0,2],87=>[0,3],89=>[0,4],
        90=>[0,3],91=>[0,7],
    ];
    private const GROUPS = [
        60=>2,61=>0,64=>4,65=>1,66=>1,67=>2,73=>1,74=>3,77=>1,80=>0,
        81=>1,82=>1,84=>0,85=>0,88=>2,92=>0,
    ];

    public static function sample(int $id,array $headers,array $rows,callable $t,?string $tip):string
    {
        if(!$rows)return '';
        $items=[];
        $caption=$t('Строк в выборке|Рядків у вибірці|Rows in sample');
        if($id===45){
            $title=$t('Позиции по устройствам · меньше лучше|Позиції за пристроями · менше краще|Rank by device · lower is better');
            foreach($rows as $row)foreach([1,2] as $i){
                if(is_numeric($row[$i]))$items[]=[$row[0].' · '.$headers[$i],$row[$i]];
            }
        }elseif(isset(self::MEASURES[$id])){
            [$key,$measure]=self::MEASURES[$id];
            $title=$t($headers[$measure]).' · '.$t($headers[$key]);
            if($id===47)$title=$t('Общие запросы в ТОП-10, %|Спільні запити в ТОП-10, %|Shared top 10 queries, %');
            foreach($rows as $row){
                if(is_numeric($row[$measure]))$items[]=[$row[$key],$row[$measure]];
            }
            if(!in_array($id,[44,56,57],true)){
                $direction=$id===76?1:-1;
                usort($items,static fn($a,$b)=>$direction*($a[1]<=>$b[1]));
            }
            if(in_array($id,[44,57,76],true))$title.=' · '.$t('меньше лучше|менше краще|lower is better');
        }elseif($id===68){
            $title=$t('Количество ссылок|Кількість посилань|Link count');
            foreach([0,1] as $col)$items[]=[$t($headers[$col]),$rows[0][$col]];
        }elseif($id===79){
            $title=$t('Средняя позиция по рядам карты|Середня позиція за рядами карти|Mean position per map row');
            foreach($rows as $row){
                $ranks=array_filter(array_slice($row,1),'is_numeric');
                if($ranks)$items[]=[$row[0],round(array_sum($ranks)/count($ranks),1)];
            }
        }else{
            $group=self::GROUPS[$id]??null;
            if($group===null&&$id!==46)return '';
            $title=($id===46?$t('Домен|Домен|Domain'):$t($headers[$group])).' · '.$t('число строк|кількість рядків|row count');
            $counts=[];
            foreach($rows as $row){
                $label=$id===46?parse_url($row[1],PHP_URL_HOST):$row[$group];
                $counts[(string)($label??'—')]=($counts[(string)($label??'—')]??0)+1;
            }
            arsort($counts);
            foreach($counts as $label=>$number)$items[]=[$label,$number];
        }
        $tip??=$t(match($id){
            47=>'Откройте общие запросы у лидеров. Сравните страницы, которые попали в десятку вместе с вашим сайтом.|Відкрийте спільні запити лідерів. Порівняйте сторінки, що потрапили в десятку з вашим сайтом.|Check the top overlapping domains and compare the pages ranking alongside yours.',
            45=>'Проверьте, где мобильная позиция хуже, и сравните выдачу в том же городе.|Перевірте, де мобільна позиція гірша, і порівняйте видачу в тому самому місті.|Check where mobile ranks lower and compare results within the same city.',
            52,81,83=>'Сгруппируйте запросы по цели поиска и выберите одну основную страницу для каждой группы.|Згрупуйте запити за метою пошуку й виберіть одну основну сторінку для кожної групи.|Group keywords by intent and choose one primary page per group.',
            60,63=>'Проверьте страницы назначения и естественность текста ссылок.|Перевірте цільові сторінки й природність тексту посилань.|Check the destination pages and anchor wording.',
            87=>'Сравните прогноз с фактическими кликами за тот же месяц и запрос.|Порівняйте прогноз із фактичними кліками за той самий місяць і запит.|Compare the forecast with actual clicks for the same month and query.',
            89,90,92=>'Зафиксируйте исходную позицию, дату правки и срок повторного замера по тому же запросу.|Запишіть початкову позицію, дату зміни та термін повторної перевірки запиту.|Record the initial rank, change date and next check for the same query.',
            default=>SiteMetrics::guide($id)[1]
        });
        return self::panel($t,'DEMO · '.$title,$items,$caption,count($rows),$tip,'report-table',in_array($id,[47,54,58,59,69,70,86],true)?100:null);
    }

    public static function study(int $type,array $results,array $priority,callable $t,string $tip,bool $demo):string
    {
        if(!$results)return '';
        $total=count($results);
        $items=[];
        if($type===21){
            $title=$t('Записи по филиалам|Записи за філіями|Rows by branch');
            $counts=array_count_values(array_map('strval',array_column($results,'branch')));
            arsort($counts);
            foreach($counts as $key=>$value)$items[]=[$key,$value];
        }else{
            $title=$t('Приоритет проверки|Пріоритет перевірки|Review priority');
            $items=[[$t('Проверить сначала|Перевірити спочатку|Review first'),count($priority)],
                    [$t('Другие строки|Інші рядки|Other rows'),$total-count($priority)]];
        }
        $next=null;
        if($priority&&$tip!==''){
            $key=[10=>'query',11=>'engine',12=>'url',13=>'domain',14=>'query',15=>'url',16=>'date',17=>'metric',18=>'branch',19=>'branch',20=>'business'][$type];
            $target=reset($priority)[$key]??'';
            $next=($target!==''?$target.' · ':'').$t($tip);
        }
        return self::panel($t,($demo?'DEMO · ':'').$title,$items,
            $t('Всего результатов|Усього результатів|Total results'),$total,
            $next,'results',$total);
    }

    public static function plan(array $counts,callable $t):string
    {
        $open=$counts['open'];
        if(!$open)return '';
        $items=[
            [$t('Ещё не начаты|Ще не розпочато|Not started'),$open-$counts['IN_PROGRESS']-$counts['retry']],
            [$t('В работе|У роботі|In progress'),$counts['IN_PROGRESS']],
            [$t('Проблема повторилась|Проблема повторилася|Reopened'),$counts['retry']],
        ];
        $tip=$counts['late']?$t('Сначала проверьте задачи с истёкшим сроком в плане проекта.|Спочатку перевірте прострочені завдання у плані проєкту.|Review overdue tasks in the project plan first.'):
            $t('После исправления повторите проверку страницы для подтверждения результата.|Після виправлення перевірте сторінку для підтвердження результату.|Recheck the page after editing to verify the outcome.');
        return self::panel($t,$t('Все открытые задачи проекта|Усі відкриті завдання проєкту|All open project tasks'),
            $items,$t('Просрочено|Прострочено|Overdue'),$counts['late'].' / '.$open,$tip,'tasks-link',$open);
    }

    public static function site(array $report,callable $t,int $risk,string $metric,array $first):string
    {
        $total=count($report['rows']);
        if(!$total)return '';
        $measured=$report['measured'];
        $items=$risk?[
            [$t('Улучшение|Покращення|Improved'),$report['improved']],
            [$t('Ухудшение|Погіршення|Worse'),$report['worse']],
            [$t('Без изменений|Без змін|Unchanged'),$measured-$report['improved']-$report['worse']]
        ]:[[$t('Есть сравнение|Є порівняння|Comparable'),$measured]];
        $items[]=[$t('Без сравнения|Без порівняння|No comparison'),$total-$measured];
        $context=$first[1].($first[2]!==''&&$first[2]!==$first[1]?' · '.$first[2]:'');
        $measurement=($first[6]!==null?$first[6].' → ':'').$first[4].' · '.$first[3].' · '.$first[10];
        return self::panel($t,$metric,$items,$t('Можно сравнить|Можна порівняти|Comparable'),
            $measured.' / '.$total,$first[9],'site-table',$total,[$context,$measurement],$risk!==0);
    }

    private static function panel(callable $t,string $title,array $items,string $caption,int|string $value,
                                  ?string $tip,string $anchor,?int $scale=null,array $focus=[],bool $directional=false):string
    {
        if(!$items)return '';
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $max=max(1,$scale??max(array_map(static fn($n)=>abs((float)$n),array_column($items,1))));
        $output='<div class="report-overview"><div class="overview-plot"><h2>'.$e($title).'</h2>';
        foreach(array_slice($items,0,7) as $index=>[$label,$number]){
            $tone=$directional?([' better',' worse',' stable',' unknown'][$index]??''):'';
            $output.='<div class="overview-line'.$tone.'"><span>'.$e($label).'</span><progress aria-hidden="true" max="'.$e($max).'" value="'.$e(abs((float)$number)).'"></progress><b>'.$e($number).'</b></div>';
        }
        if(count($items)>7)$output.='<small>'.$e($t('Показано|Показано|Showing')).' 7 / '.count($items).'</small>';
        if(min(array_column($items,1))<0)$output.='<small>'.$e($t('Длина полосы показывает модуль числа.|Довжина смуги показує модуль числа.|Bar length shows absolute value.')).'</small>';
        $output.='</div><div class="overview-tip"><div>'.$e($caption).'<strong>'.$e($value).'</strong></div>';
        if($focus)$output.='<div class="study-focus"><b>'.$e($focus[0]).'</b><br>'.$e($focus[1]).'</div>';
        if($tip!==null&&$tip!=='')$output.='<p>'.$e($tip).'</p>';
        $label=$anchor==='tasks-link'?'К плану проекта|До плану проєкту|Project plan':'Проверить в таблице|Перевірити в таблиці|Check the table';
        return $output.'<a href="#'.$anchor.'">'.$e($t($label)).' ↓</a></div></div>';
    }
}
