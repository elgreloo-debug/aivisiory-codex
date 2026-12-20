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
                $head=['Срок|Термін|Due',$topic,$term,'URL'];
                foreach($gaps as $i=>$v)$rows[]=[(1+count($rows)*4).'.12',Sample::TERMS[$i][1],$a[$i]['keyword'],Sample::PATHS[$i]];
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
                foreach(Sample::ARTICLES as [$url,,$text]){
                    if(!str_contains($text,'Velo'))continue;
                    $rows[]=[$url,$text,preg_match('/slow|bad/i',$text)?'−':(preg_match('/excellent|good/i',$text)?'+':'?')];
                }
                $note=$t('Словарная оценка. Проверьте контекст.|Словникова оцінка. Перевірте контекст.|Lexicon estimate. Review context.');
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
                $head=[$term,'Δ TOP 3','USD ≈'];
                foreach($gaps as $i=>$v){
                    $gain=Reports::estimate($v,3)-$s->clicks[$s->host][$i];
                    $rows[]=[$a[$i]['keyword'],$gain,round($gain*.02*35-75,2)];
                }
                usort($rows,fn($a,$b)=>$b[2]<=>$a[2]);
                $note=$t('Сценарий выхода в ТОП-3|Сценарій виходу в ТОП-3|Rank 3 scenario').' · Δ clicks × 2% × $35 − $75';
                break;
            case 92:
                $head=['Дни|Дні|Days',$act,'KPI'];
                if($top!==null){
                    $rows[]=['1–30',$t('Проверить страницу|Перевірити сторінку|Audit page').' '.Sample::PATHS[$top],'HTTP 200'];
                    $rows[]=['31–60',$t('Обновить материал|Оновити матеріал|Revise content').' · '.$a[$top]['keyword'],'TOP 10'];
                    $rows[]=['61–90',$t('Повторить замер|Повторити вимірювання|Measure again'),'Gap < '.count($gaps)];
                }
                break;
            default:throw new \InvalidArgumentException('Unknown service');
        }
        return [$head,$rows,$note];
    }
}
