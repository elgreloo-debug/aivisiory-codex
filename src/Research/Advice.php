<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** Deterministic baseline. No model output or client credentials. */
final class Advice {
    public const PAGE_COST_CENTS=7500;
    public static function build(Reports $s,int $id):array {
        $t=$s->t(...);$a=$s->ideas;$q=$s->q;$gaps=$s->gaps();$rows=[];$note='';
        $term='Запрос|Запит|Keyword';$topic='Тема|Тема|Topic';$act='Действие|Дія|Action';
        $top=array_key_first($gaps);
        switch($id){
            case 81:
                $head=[$term,'Намерение|Намір|Intent','Маркер|Маркер|Signal'];
                foreach($a as $r){
                    $text=strtolower(trim(preg_replace('/\s+/u',' ',$r['keyword'])));
                    preg_match_all('/\b(?:near me|buy|how|guide|best|vs|cost)\b/u',$text,$matches);
                    $signals=array_unique($matches[0]);
                    $intents=[];
                    foreach($signals as $signal){
                        $intent=match($signal){
                            'near me'=>'Локальное|Локальний|Local','buy'=>'Покупка|Купівля|Transaction',
                            'best','vs','cost'=>'Выбор|Вибір|Commercial','how','guide'=>'Информация|Інформація|Information'
                        };
                        $intents[$intent]=true;
                    }
                    $rows[]=[$r['keyword'],count($intents)===1?$t(array_key_first($intents)):'—',$signals?implode(', ',$signals):'—'];
                }
                $note=$t('Правила для английских фраз. Прочерк означает отсутствие или конфликт признаков.|Правила для англійських фраз. Риска означає відсутність або конфлікт ознак.|English keyword rules. A dash means missing or conflicting signals.');
                break;
            case 82:
                $head=['URL','Формат|Формат|Format','TOP 10','Gap',$term,$s->competitor,'Проект|Проєкт|Project'];
                $formats=[$t('Статья|Стаття|Guide'),$t('Каталог|Каталог|Catalog')];
                $hits=$counts=[0,0];
                foreach($s->report(50)[1] as $i=>[$keyword,$rank,$own]){
                    $path=Sample::PATHS[$i];
                    $type=str_starts_with($path,'/guide/')?0:1;
                    $known=is_int($rank);
                    $topTen=$known&&$rank<=10;
                    if($known)++$counts[$type];
                    if($topTen)++$hits[$type];
                    $rows[]=['https://'.$s->competitor.$path,$formats[$type],$topTen?'✓':($known?'×':'—'),
                        isset($gaps[$i])?'✓':'—',$keyword,$rank,$own];
                }
                $note=$s->competitor.' · '.Sample::MARKETS[$s->market].' · '.Sample::DEVICES[$s->device].
                    ' · TOP 10 · '.$formats[0].' '.$hits[0].'/'.$counts[0].' · '.$formats[1].' '.$hits[1].'/'.$counts[1].
                    ' · '.count($gaps).' × gap';
                break;
            case 83:
                $head=['Дата аудита|Дата аудиту|Audit date',$topic,$term,'URL','Спрос / мес.|Попит / міс.|Volume / mo',
                    'Позиция сайта|Позиція сайту|Site rank',$s->competitor];
                $start=new \DateTimeImmutable('2026-12-01',new \DateTimeZone('UTC'));
                foreach($gaps as $i=>$volume){
                    $date=$start->modify('+'.(3*count($rows)).' days')->format('Y-m-d');
                    $rows[]=[$date,Sample::TERMS[$i][1],$a[$i]['keyword'],Sample::PATHS[$i],$volume,
                        $s->ranks[$s->host][$i],$s->ranks[$s->competitor][$i]];
                }
                $note=$t('Демо. Аудит каждые три дня по убыванию спроса. Дата не означает публикацию.|Демо. Аудит кожні три дні за спаданням попиту. Дата не означає публікацію.|Demo. Audit every three days in descending demand order. These are not publication dates.');
                break;
            case 84:case 85:
                $head=['Блок|Блок|Section','Содержание|Зміст|Content'];
                $rows=[['H1',ucfirst($a[$q]['keyword'])],['URL',Sample::PATHS[$q]],
                    ['H2',$t(match(Sample::TERMS[$q][1]){
                        'city'=>'Выбор рамы и посадки|Вибір рами та посадки|Choosing a frame and fit',
                        'repair'=>'Диагностика и стоимость работ|Діагностика та вартість робіт|Diagnosis and repair costs',
                        'safety'=>'Размер и сертификация|Розмір і сертифікація|Sizing and certification'
                    })],['H2',$t('Сравнение вариантов|Порівняння варіантів|Compare options')],
                    ['QA',$t('Сверить цены и характеристики с первоисточником. Указать дату.|Звірити ціни й характеристики з першоджерелом. Вказати дату.|Check pricing and specifications against dated primary sources.')]];
                break;
            case 86:
                $head=[$topic,'TOP 10','%','> 10','Замеры|Виміри|Measured','Нет замера|Немає виміру|Unmeasured'];
                foreach(array_unique(array_column(Sample::TERMS,1)) as $group){
                    $outside=$unknown=[];
                    $hits=0;
                    foreach(Sample::TERMS as $i=>[$keyword,$cluster]){
                        if($cluster!==$group)continue;
                        $rank=$s->ranks[$s->host][$i]??null;
                        if(!is_int($rank)||$rank<1||$rank>100)$unknown[]=$keyword;
                        elseif($rank>10)$outside[]=$keyword;
                        else ++$hits;
                    }
                    $measured=$hits+count($outside);
                    $rows[]=[$group,$hits,$measured?round(100*$hits/$measured,1):'—',implode(', ',$outside)?:'—',
                        $measured.'/'.($measured+count($unknown)),implode(', ',$unknown)?:'—'];
                }
                $note=Sample::MARKETS[$s->market].' · '.Sample::DEVICES[$s->device].' · '.
                    $t('Доля фраз в TOP 10 среди измеренных. Пропуски исключены.|Частка фраз у TOP 10 серед виміряних. Пропуски виключено.|TOP 10 share among measured queries only. Missing ranks excluded.');
                break;
            case 87:
                $head=[$term,'Месяц|Місяць|Month','Позиция|Позиція|Rank','Клики ≈|Кліки ≈|Est. clicks','−10%','+10%'];
                $rank=$s->ranks[$s->host][$q]??null;
                $note=Sample::MARKETS[$s->market].' · '.Sample::DEVICES[$s->device].' · ';
                $series=MonthlyDemand::ordered($a[$q]['trend']??[]);
                $recent=array_slice($series,-6,null,true);
                if(!is_int($rank)||$rank<1||$rank>100||count($recent)!==6
                    ||array_key_last($recent)-array_key_first($recent)!==5
                    ||in_array(null,array_column($recent,'search_volume'),true)){
                    $note.=$t('Нужны позиция и шесть месяцев спроса подряд.|Потрібні позиція і шість місяців попиту поспіль.|A rank and six consecutive months of demand are required.');
                    break;
                }
                $last=end($recent);
                $next=sprintf('%04d-%02d',$last['year']+(int)($last['month']===12),$last['month']%12+1);
                $history=[];
                foreach($recent as $month)$history[]=Reports::estimate($month['search_volume'],$rank);
                $v=max(0,(int)round($history[5]+($history[5]-$history[0])/5));
                $rows[]=[$a[$q]['keyword'],$next,$rank,$v,(int)round(.9*$v),(int)round(1.1*$v)];
                $note.=$t('Модель при неизменной позиции. Последняя оценка плюс средний прирост за пять интервалов. ±10% — сценарии без гарантии.|Модель за незмінної позиції. Остання оцінка плюс середній приріст за п’ять інтервалів. ±10% — сценарії без гарантії.|Fixed rank model. Latest estimate plus average change over five intervals. ±10% scenarios are not guarantees.').
                    ' round(volume × 0.30 / rank) · '.implode(' → ',$history);
                break;
            case 88:
                $head=['URL','Текст|Текст|Text','Тон|Тон|Tone'];
                [, $mentions]=$s->report(74);
                foreach($mentions as [, $url,$text])$rows[]=[$url,$text,ContentSample::tone($text)];
                $note=$t('Словарная оценка. Знак ? означает, что нужно проверить контекст.|Словникова оцінка. Знак ? означає, що потрібно перевірити контекст.|Lexicon estimate. Review the context of quotes marked ?.');
                break;
            case 90:
                // Use the exact comparison behind the selected query, including ranks outside the top ten.
                [$head,$comparison]=$s->report(50);
                $rows=[$comparison[$q]];
                break;
            case 89:
                $head=[$term,'URL',$s->host,$s->competitor,'Спрос / мес.|Попит / міс.|Volume / mo',$act,'Проверка|Перевірка|Check'];
                if($top===null){
                    $note=$t('Нет подтверждённых пробелов.|Немає підтверджених прогалин.|No confirmed gaps.');
                    break;
                }
                $intent=$s->report(81)[1][$top][1];
                $action=$gaps[$top]===0
                    ?$t('Проверьте спрос до правки страницы.|Перевірте попит до зміни сторінки.|Verify demand before editing the page.')
                    :$t('Сверьте содержание страницы с намерением запроса|Зіставте зміст сторінки з наміром запиту|Check page content against query intent').' · '.$intent;
                $rows[]=[$a[$top]['keyword'],'https://'.$s->host.Sample::PATHS[$top],$s->ranks[$s->host][$top],$s->ranks[$s->competitor][$top],$gaps[$top],$action,
                    $t('Позиция через 30 дней|Позиція через 30 днів|Rank in 30 days')];
                $note=$t('Максимальный спрос среди запросов, где конкурент в первой десятке, а проект ниже.|Найбільший попит серед запитів, де конкурент у першій десятці, а проєкт нижче.|Highest demand where the competitor ranks in the top ten and the project ranks lower.');
                break;
            case 91:
                $head=[$term,'URL','Позиция|Позиція|Rank','Спрос|Попит|Volume',
                    'Клики сейчас ≈|Кліки зараз ≈|Current clicks ≈','Клики №3 ≈|Кліки №3 ≈|Clicks at #3 ≈',
                    'Δ','Прибыль, USD ≈|Прибуток, USD ≈|Profit, USD ≈','Сценарий|Сценарій|Scenario'];
                // Compare in hundredths of a cent, without truncating fractional click values.
                $marginCents=3500;$ratePercent=2;$costCents=self::PAGE_COST_CENTS;
                $value=$marginCents*$ratePercent;
                $threshold=intdiv($costCents*100+$value-1,$value);
                foreach($gaps as $i=>$v){
                    $current=Reports::estimate($v,$s->ranks[$s->host][$i]);
                    $target=Reports::estimate($v,3);
                    $gain=$target-$current;
                    $net=$gain*$value-$costCents*100;
                    $rows[]=[$a[$i]['keyword'],Sample::PATHS[$i],$s->ranks[$s->host][$i],$v,$current,$target,$gain,round($net/10000,2),
                        $t(match($net<=>0){
                            -1=>'Убыток|Збиток|Loss',0=>'Безубыточность|Беззбитковість|Break-even',1=>'Прибыль|Прибуток|Profit'
                        })];
                }
                usort($rows,static fn($a,$b)=>$b[7]<=>$a[7]?:strcmp($a[0],$b[0]));
                $note=$t('Оценка за месяц, без гарантии. Клики|Оцінка за місяць, без гарантії. Кліки|Monthly estimate, not guaranteed. Clicks').
                    ' ≈ round(volume × 0.30 / rank) · Δ clicks × '.$ratePercent.'% × $'.($marginCents/100).' − $'.($costCents/100).' · '.
                    $t('Чтобы покрыть расходы, нужно дополнительных кликов|Щоб покрити витрати, потрібно додаткових кліків|Additional clicks to break even').' ≥ '.$threshold;
                break;
            case 92:
                $head=['Дни|Дні|Days','Срок|Термін|Due',$term,'URL','Исходная позиция|Початкова позиція|Initial rank',$act,
                    'Критерий проверки|Критерій перевірки|Verification'];
                $stages=[
                    ['1–30',$t('Проверить страницу|Перевірити сторінку|Audit page'),'HTTP 200'],
                    ['31–60',$t('Обновить материал|Оновити матеріал|Revise content'),$t('Проверены факты и источники|Перевірено факти й джерела|Facts and sources checked')],
                    ['61–90',$t('Повторить замер|Повторити вимірювання|Measure again'),$t('Сравнить позицию с исходной и целью TOP 10|Порівняти позицію з початковою та ціллю TOP 10|Compare rank with baseline and TOP 10 target')]
                ];
                $plan=$s->report(83)[1];
                foreach($stages as $index=>[$days,$action,$criterion]){
                    foreach($plan as [$date,,$keyword,$url,,$rank]){
                        $due=(new \DateTimeImmutable($date,new \DateTimeZone('UTC')))->modify('+'.(30*$index).' days');
                        $rows[]=[$days,$due->format('Y-m-d'),$keyword,$url,$rank,$action,$criterion];
                    }
                }
                $note=$t('Демо с 01.12.2026. Повторите замер в том же городе и на том же устройстве. TOP 10 — цель без гарантии.|Демо з 01.12.2026. Повторіть вимірювання в тому самому місті на тому самому пристрої. TOP 10 — ціль без гарантії.|Demo from 2026-12-01. Measure again in the same city on the same device. TOP 10 is a target, not a guarantee.');
                break;
            default:throw new \InvalidArgumentException('Unknown service');
        }
        return [$head,$rows,$note];
    }
}
