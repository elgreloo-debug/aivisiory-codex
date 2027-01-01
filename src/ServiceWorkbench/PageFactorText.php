<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

final class PageFactorText
{
    private const TIPS=[
        'P05'=>['Check whether clicks fell at least 20% over five days, with declines on at least three of four transitions.',
            'Проверьте, упали ли клики за пять дней минимум на 20% со снижением хотя бы в трёх из четырёх переходов.',
            'Перевірте, чи впали кліки за п’ять днів щонайменше на 20% зі зниженням хоча б у трьох із чотирьох переходів.'],
        'O01'=>['Check the property, query and date.','Проверьте ресурс, запрос и дату.','Перевірте ресурс, запит і дату.'],
        'O02'=>['Check property sessions and time zone.','Сверьте сеансы и часовой пояс ресурса.','Звірте сеанси й часовий пояс ресурсу.'],
        'O14'=>['Check closed periods, filters and metrics.','Сверьте завершённые интервалы, фильтры и метрики.','Звірте завершені періоди, фільтри й метрики.'],
        'O17'=>['Check this response and retry after rate limits.','Проверьте ответ и повторите запрос после снятия лимита.','Перевірте відповідь і повторіть запит після зняття ліміту.'],
        'P14'=>['Compare one campaign and goal. A change does not prove causality.','Сравните одну кампанию и цель. Изменение не доказывает причину.','Порівняйте одну кампанію й ціль. Зміна не доводить причину.'],
        'K09'=>['Check CTR at stable positions. Title impact is unproven.','Сверьте CTR при стабильной позиции. Влияние заголовка не доказано.','Звірте CTR за стабільної позиції. Вплив заголовка не доведено.'],
        'P03'=>['Compare goal sessions with the same channel and period.','Сравните долю целевых сеансов за равные периоды в одном канале.','Порівняйте частку цільових сеансів за рівні періоди в одному каналі.'],
        'H20'=>['Check the landing page and selected goal.','Проверьте срез по странице входа и выбранную цель.','Перевірте зріз за сторінкою входу та обрану ціль.'],
        'H26'=>['Count each session with a lead once.','Считайте каждый сеанс с заявкой один раз.','Рахуйте кожен сеанс із заявкою один раз.'],
        'O18'=>['Supply converted sessions separately from event counts.','Укажите целевые сеансы отдельно от числа событий.','Укажіть цільові сеанси окремо від кількості подій.'],
        'O15'=>['Check the UTC export time and maximum age.','Сверьте время выгрузки в UTC и допустимый возраст.','Звірте час експорту в UTC і допустимий вік.'],
        'O16'=>['Compare expected minus received rows with the export log.','Сверьте разность ожидаемого и полученного числа строк с журналом.','Звірте різницю очікуваної та отриманої кількості рядків із журналом.'],
        'O05'=>['Verify link pairs against the selected URL.','Сверьте пары ссылок с выбранным URL.','Звірте пари посилань з обраним URL.'],
        'J13'=>['Check distinct referring hosts for the rival at the same time.','Сверьте уникальные ссылающиеся хосты конкурента на тот же момент.','Звірте унікальні хости посилань конкурента на той самий час.'],
        'K15'=>['Positive means CTR fell. Check comparable search windows.','Плюс означает снижение CTR. Проверьте сопоставимость периодов.','Плюс означає падіння CTR. Перевірте порівнянність періодів.'],
        'K16'=>['Positive means a worse position. Check the query mix.','Плюс означает ухудшение позиции. Проверьте состав запросов.','Плюс означає погіршення позиції. Перевірте склад запитів.'],
        'K18'=>['Review snippets only at stable positions 4–20 and CTR below 5%.','Проверьте сниппет при стабильной позиции 4–20 и CTR ниже 5%.','Перевірте сніпет за стабільної позиції 4–20 і CTR нижче 5%.'],
        'J19'=>['Check relevance at positions above 10 through 30 after CTR review.','Проверьте релевантность при позиции больше 10 и до 30 после проверки CTR.','Перевірте релевантність за позиції понад 10 і до 30 після перевірки CTR.']
    ];

    public static function row(string $id,mixed $value,string $unit,array $evidence,bool $review,string $lang):array
    {
        $i=match($lang){'ru'=>1,'ua','uk'=>2,default=>0};
        $tip=self::TIPS[$id][$i];
        $limit=['Supplied sample only. Verify source and coverage.','Только переданный срез. Проверьте источник и полноту.','Лише наданий зріз. Перевірте джерело й повноту.'][$i];
        $suffix=match($unit){
            'flag'=>'','pp'=>['pp','п. п.','в. п.'][$i],'%'=>'%',
            'sessions'=>['sessions','сеансов','сеансів'][$i],'rows'=>['rows','строк','рядків'][$i],
            'hosts'=>['hosts','хостов','хостів'][$i],'positions'=>['positions','поз.','поз.'][$i]
        };
        $label=match($value){
            null=>['No estimate','Нет оценки','Немає оцінки'][$i],
            true=>['Yes','Да','Так'][$i],false=>['No','Нет','Ні'][$i],
            default=>(string)$value.' '.$suffix
        };
        return ['code'=>$id,'status'=>$value===null?'NOT_MEASURED':($review?'NEEDS_REVIEW':'OBSERVED'),
            'source'=>'USER_IMPORTED_DATA','severity'=>'low','evidence'=>['value'=>$value,'unit'=>$unit]+$evidence,
            'recommendation'=>"$id · $label. $tip",'verification_method'=>$tip,'limitation'=>$limit];
    }
}
