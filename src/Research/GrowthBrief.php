<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** A handoff based exclusively on one observation in the open report. */
final class GrowthBrief
{
    private const FIELDS=[
        10=>'query,target,url,pages,clicks',11=>'engine,prompt,url,claim,approved,citation,suggestion',
        12=>'url,source,referrer,agent,status,sessions,events,quality',13=>'domain,source,target,code,gained,lost',
        14=>'query,country,device,rank,competitor,rivalRank',15=>'url,segment,amount,currency',
        16=>'lowVisits,visits,highVisits,cost,lowProfit,forecast,highProfit,currency',
        17=>'metric,test n,control n,test Δ,control Δ,effect',18=>'branch,directory,address,listedAddress,name,listedName',
        19=>'branch,source,rating,review,draft',20=>'query,business,lat,lon,rank,gap',21=>'branch,name,address,url'
    ];

    private const VERIFY=[
        10=>'Сравните клики и число страниц по этому запросу за равные периоды.|Зіставте кліки й кількість сторінок за цим запитом за рівні періоди.|Compare clicks and page counts for this query over equal periods.',
        11=>'Повторите вопрос в той же модели. Сверьте факт и откройте ссылку на источник.|Повторіть запит у тій самій моделі. Звірте факт і відкрийте джерело.|Repeat the prompt in the same model. Check the claim and open the citation.',
        12=>'Сверьте переходы и события по этой странице с GA4, запросы роботов с логами.|Звірте переходи та події з GA4, запити роботів із журналом.|Check visits and events against GA4 and crawlers against server logs.',
        13=>'Откройте источник и проверьте адрес ссылки и ответ целевой страницы.|Відкрийте джерело й перевірте адресу посилання та відповідь сторінки.|Open the source and check the link target and response.',
        14=>'Повторите замер и сравните разрыв позиций по тому же запросу.|Повторіть вимір і порівняйте розрив позицій за тим самим запитом.|Repeat the measurement and compare the ranking gap for this query.',
        15=>'Сверьте сумму заказов за вычетом возвратов с учётом магазина. Для расчёта прибыли вычтите затраты.|Звірте суму замовлень після повернень з обліком магазину. Для прибутку відніміть витрати.|Reconcile orders net of refunds with store records. Deduct costs for profit.',
        16=>'Сверьте прогноз с фактической прибылью после завершения периода. Оба сценария зависят от заданной конверсии и затрат.|Звірте прогноз із прибутком після завершення періоду. Сценарії залежать від конверсії та витрат.|Compare with actual profit after the period ends. Scenarios depend on assumed conversion and costs.',
        17=>'Повторите сравнение без изменения состава групп. Проверьте размер выборки.|Повторіть порівняння за сталого складу груп. Перевірте розмір вибірки.|Repeat with unchanged groups and check sample size.',
        18=>'После публикации сверьте карточку с данными филиала.|Після публікації звірте картку з даними філії.|After publishing, recheck the listing against branch records.',
        19=>'Согласуйте текст ответа с филиалом до публикации.|Погодьте відповідь із філією до публікації.|Get branch approval before publishing the reply.',
        20=>'Сравните разрыв позиций на тех же координатах по тому же запросу.|Порівняйте розрив позицій за тими самими координатами та запитом.|Compare rank gaps at the same coordinates for the same query.',
        21=>'Откройте URL и сверьте название и адрес с карточкой филиала.|Відкрийте URL і звірте назву й адресу з карткою філії.|Open the URL and check the name and address against the branch listing.'
    ];

    public static function render(int $type,array $rows,array $priority,callable $tr,string $tip,bool $demo,array $labels):string
    {
        $item=null;
        foreach ($priority ?: $rows as $row) {
            if ($type===15 && $row['model']!=='net') continue;
            if (!$item || $row['date']>$item['date'] ||
                ($type===19 && $row['date']===$item['date'] && $row['rating']<$item['rating'])) $item=$row;
        }
        if (!$item || !isset(self::FIELDS[$type])) return '';
        $header=($demo?'DEMO · ':'').$tr($priority?'Задание по последнему сигналу|Завдання за останнім сигналом|Latest flagged observation':'План контрольной проверки|План контрольної перевірки|Follow-up plan');
        $lines=[$header.' · '.$item['date']];
        if ($priority && $tip!=='') $lines[]=$tr($tip);
        foreach (explode(',',self::FIELDS[$type]) as $key) {
            $value=$item[$key]??null;
            if (!is_scalar($value)||is_bool($value)||$value==='') continue;
            $lines[]=(isset($labels[$key])?$tr($labels[$key]):$key).' — '.preg_replace('/[[:cntrl:]]+/u',' ',(string)$value);
        }
        $lines[]=$tr('Как проверить|Як перевірити|How to verify').' — '.$tr(self::VERIFY[$type]);
        $esc=static fn(string $text)=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return '<details class="panel" id="growth-brief"><summary>'.$esc($header).'</summary>'
            .'<textarea readonly rows="9" aria-label="'.$esc($header).'">'.$esc(implode("\n",$lines)).'</textarea>'
            .'<button type="button" hidden data-copy-brief>'.$tr('Скопировать задание|Скопіювати завдання|Copy brief').'</button>'
            .'<span role="status" data-success="'.$tr('Скопировано|Скопійовано|Copied').'" data-manual="'
            .$tr('Скопируйте выделенный текст|Скопіюйте виділений текст|Copy the selected text').'"></span></details>';
    }
}
