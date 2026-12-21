<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** Deterministic baseline. No model output or client credentials. */
final class Advice {
    public static function build(Reports $s,int $id):array {
        $t=$s->t(...);$a=$s->ideas;$q=$s->q;$gaps=$s->gaps();$rows=[];$note='';
        $term='Запрос|Запит|Keyword';$topic='Тема|Тема|Topic';$act='Действие|Дія|Action';
        $top=array_key_first($gaps);
        switch($id){
            case 81:
                $head=[$term,'Намерение|Намір|Intent','Маркер|Маркер|Signal'];
                foreach($a as $r){
                    preg_match('/near me|^buy|^how|guide|best|vs|cost/',$r['keyword'],$m);
                    $rows[]=[$r['keyword'],$t(match($m[0]??''){
                        'near me'=>'Локальное|Локальний|Local','buy'=>'Покупка|Купівля|Transaction',
                        'best','vs','cost'=>'Выбор|Вибір|Commercial','how','guide'=>'Информация|Інформація|Information',default=>'—'
                    }),$m[0]??'—'];
                }
                break;
            case 82:
                $head=['URL','Формат|Формат|Format','TOP 10','Gap'];
                foreach($a as $i=>$r){
                    $path=Sample::PATHS[$i];
                    $rows[]=[$s->competitor.$path,$t(str_starts_with($path,'/guide/')?'Статья|Стаття|Guide':'Каталог|Каталог|Catalog'),$s->ranks[$s->competitor][$i]<=10?'✓':'—',isset($gaps[$i])?'✓':'—'];
                }
                $note=$s->competitor.' · '.count($gaps).' × gap';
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
                $head=[$topic,'TOP 10','%','> 10'];
                foreach(array_unique(array_column(Sample::TERMS,1)) as $group){
                    $missing=[];$n=0;
                    foreach($a as $i=>$r)if(Sample::TERMS[$i][1]===$group){
                        $n++;if($s->ranks[$s->host][$i]>10)$missing[]=$r['keyword'];
                    }
                    $rows[]=[$group,$n-count($missing),round(100*(1-count($missing)/$n),1),implode(', ',$missing)?:'—'];
                }
                break;
            case 87:
                $head=['01.12 – 31.12','−10%','+10%'];
                $history=[10220,11140,11070,11560,12000,12480];
                $v=round(end($history)+(end($history)-$history[0])/5);
                $rows[]=[$v,round(.9*$v),round(1.1*$v)];
                $note=$t('Клики за июнь–ноябрь. Последний месяц плюс средний прирост. Сценарии, без гарантии.|Кліки за червень–листопад. Останній місяць плюс середній приріст. Сценарії без гарантії.|June–November clicks. Last month plus mean increment. Scenarios only.').' '.implode(' → ',$history);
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
                $head=[$term,'URL',$s->host,$s->competitor];
                if($top!==null)$rows[]=[$a[$top]['keyword'],Sample::PATHS[$top],$s->ranks[$s->host][$top],$s->ranks[$s->competitor][$top]];
                $note=$t('Сначала проверьте соответствие страницы запросу с наибольшим спросом среди пробелов. Сравните позиции через 30 дней.|Перевірте сторінку для найбільшого попиту серед прогалин. Порівняйте позиції через 30 днів.|Review intent for the highest volume gap. Compare rankings after 30 days.');
                break;
            case 91:
                $head=[$term,'URL','Позиция|Позиція|Rank','Спрос|Попит|Volume',
                    'Клики сейчас ≈|Кліки зараз ≈|Current clicks ≈','Клики №3 ≈|Кліки №3 ≈|Clicks at #3 ≈',
                    'Δ','Прибыль, USD ≈|Прибуток, USD ≈|Profit, USD ≈','Сценарий|Сценарій|Scenario'];
                // Compare in hundredths of a cent, without truncating fractional click values.
                $marginCents=3500;$ratePercent=2;$costCents=7500;
                $value=$marginCents*$ratePercent;
                $threshold=intdiv($costCents*100+$value-1,$value);
                foreach($gaps as $i=>$v){
                    $current=$s->clicks[$s->host][$i];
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
