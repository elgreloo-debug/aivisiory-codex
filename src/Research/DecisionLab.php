<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/ResearchImport.php';

/** Reproducible decisions on explicit observations. No network, payments or publication. */
final class DecisionLab
{
    public const NAMES=[
        22=>'Почему стало меньше заявок|Чому поменшало заявок|Why leads changed',
        23=>'Какие страницы исправить первыми|Які сторінки виправити першими|Pages to improve first',
        24=>'Помогло ли исправление|Чи допомогла зміна|Did the fix help?',
        25=>'Где ИИ рекомендует конкурента|Де ШІ радить конкурента|Competitor recommendations in AI',
        26=>'Какие товары требуют внимания|Які товари потребують уваги|Products needing attention',
        27=>'Как исправить страницу|Як виправити сторінку|Page change proposal',
        28=>'Какие страницы конкурируют|Які сторінки конкурують|Competing pages',
        29=>'Где конкурент обошёл нас|Де конкурент нас випередив|Competitor overtakes'
    ];
    public const HELP=[
        22=>'Сравните два соседних периода GA4. Укажите сеансы и заявки по каждой странице входа и каналу.|Порівняйте сусідні періоди GA4. Вкажіть сеанси й заявки за сторінками входу та каналами.|Compare adjacent GA4 periods by landing page and channel. Use sessions and leads.',
        23=>'Задайте показы, клики, диапазон целевого CTR и конверсию в процентах. Для прогноза в деньгах укажите маржу на заявку и цену правки в одной валюте.|Задайте покази, кліки, діапазон CTR та конверсію у відсотках. Вкажіть маржу за заявку й ціну зміни в одній валюті.|Enter impressions, clicks, target CTR range and conversion in percent. For money estimates use contribution per lead and fix cost in the same currency.',
        24=>'Сравните один показатель за равные периоды до и после изменения на выбранной и контрольной страницах. Больше означает лучше.|Порівняйте один показник за рівні періоди на зміненій та контрольній сторінках. Більше означає краще.|Compare one higher-is-better metric across equal periods on a changed page and an unchanged control.',
        25=>'Укажите вопрос, модель и рынок. Отметьте упоминание бренда и рекомендацию конкурента по сохранённому ответу. Цитату проверьте отдельно.|Вкажіть питання, модель і ринок. Позначте згадку бренду та рекомендацію конкурента. Перевірте цитату окремо.|Record the prompt, model and market. Mark brand mentions and rival recommendations from the saved answer. Check citations separately.',
        26=>'Сопоставьте вариант товара из Merchant Center с его адресом, наличием, кликами и покупками. Не смешивайте варианты.|Зіставте варіант Merchant Center з адресою, наявністю, кліками та покупками. Не змішуйте варіанти.|Match a Merchant Center item and variant to its URL, availability, clicks and orders. Keep variants separate.',
        27=>'Укажите текущий заголовок, тему, бренд и страницу для внутренней ссылки. Проверьте черновик до публикации.|Вкажіть заголовок, тему, бренд і сторінку для посилання. Перевірте чернетку до публікації.|Enter the existing title, topic, brand and internal link source. Review the draft before publishing.',
        28=>'Сравните клики GSC двух страниц по одному запросу при одинаковых фильтрах страны и устройства.|Порівняйте кліки GSC двох сторінок за одним запитом з однаковими фільтрами.|Compare two pages for one GSC query using the same market and device filters.',
        29=>'Сравните два снимка выдачи в одной стране и на одном устройстве. Позиция 1 — лучшая.|Порівняйте два знімки видачі для однієї країни та пристрою. Позиція 1 — найкраща.|Compare two SERP snapshots for one country and device. Position 1 is best.'
    ];
    public static function sample(int $type,string $host):array
    {
        $base='https://'.$host;
        $r=['url'=>$base.'/coffee','date'=>'2026-03-31']+match($type){
            22=>['days'=>28,'channel'=>'Organic Search','sessionsBefore'=>800,'sessionsAfter'=>600,'leadsBefore'=>40,'leadsAfter'=>18],
            23=>['impressions'=>10000,'clicks'=>200,'targetMinPct'=>3,'targetMaxPct'=>5,'conversionPct'=>2,'currency'=>'USD','marginPerLead'=>40,'fixCost'=>50],
            24=>['days'=>28,'metric'=>'GA4 leads','controlUrl'=>$base.'/tea','before'=>100,'after'=>122,'controlBefore'=>80,'controlAfter'=>88,'fixed'=>true],
            25=>['model'=>'Example AI','market'=>'DE','prompt'=>'Кофе для эспрессо','rival'=>'roaster.example','mentioned'=>false,'recommendedRival'=>true,'citation'=>'https://guide.example/beans','missingFact'=>'Сорт зерна'],
            26=>['item'=>'SKU-18','variant'=>'250g','approved'=>false,'inStock'=>true,'clicks'=>28,'orders'=>1,'issue'=>'GTIN'],
            27=>['title'=>'Кофе','topic'=>'Кофе для эспрессо','brand'=>'Roastery','linkFrom'=>$base.'/catalog'],
            28=>['query'=>'espresso','market'=>'DE','device'=>'mobile','days'=>28,'secondUrl'=>$base.'/espresso','before'=>71,'after'=>20,'secondBefore'=>9,'secondAfter'=>48],
            29=>['query'=>'espresso','market'=>'DE','device'=>'mobile','previousDate'=>'2026-03-03','rivalUrl'=>'https://roaster.example/beans','rankBefore'=>3,'rankAfter'=>6,'rivalBefore'=>8,'rivalAfter'=>2,'newLinks'=>5,'contentChanged'=>true],
            default=>throw new \InvalidArgumentException('TYPE')
        };
        if($type===22)return [$r,['channel'=>'Direct','sessionsBefore'=>200,'sessionsAfter'=>300,'leadsBefore'=>10,'leadsAfter'=>12]+$r];
        if($type===23)return [$r,['url'=>$base.'/tea','clicks'=>300,'fixCost'=>85]+$r];
        return [$r];
    }

    private static function valid(bool $ok):void
    {
        if(!$ok)throw new \InvalidArgumentException('INVALID_OBSERVATION');
    }

    // Compare validated URLs without changing case-sensitive paths or query values.
    private static function pageKey(string $url):string
    {
        $p=parse_url($url);
        return $p['scheme'].'://'.strtolower($p['host']).($p['path']??'/')
            .(isset($p['query'])?'?'.$p['query']:'');
    }

    public static function run(int $type,string $host,array $rows,string $lang):array
    {
        $tr=static fn($s)=>explode('|',$s)[match($lang){'ru'=>0,'ua','uk'=>1,default=>2}];
        $shape=self::sample($type,$host)[0];
        self::valid(array_is_list($rows)&&count($rows)>0&&count($rows)<=100);
        $results=$seen=[];$context=null;$total=0;
        foreach($rows as $index=>$row){
            self::valid(is_array($row)&&count($row)===count($shape));
            foreach($shape as $k=>$value){
                self::valid(array_key_exists($k,$row));
                $v=$row[$k];
                if($k==='issue'&&$type===26&&$row['approved']===true&&$v==='')continue;
                if($k==='citation'&&$type===25&&$v==='')continue;
                if($v===null&&$type===23&&in_array($k,['marginPerLead','fixCost','conversionPct'],true))continue;
                if(is_string($value)){
                    $v=$row[$k]=ResearchImport::text($v,512);
                    if(in_array($k,['url','secondUrl','controlUrl','linkFrom','citation','rivalUrl'],true)){
                        $external=in_array($k,['citation','rivalUrl'],true);
                        try{
                            ResearchImport::url($v,$external?null:$host);
                            self::valid(!str_contains($v,'#'));
                        }catch(\InvalidArgumentException){
                            throw new \InvalidArgumentException($external?'EXTERNAL_URL':'PROJECT_URL',$index+1);
                        }
                        if($k!=='url'&&self::pageKey($v)===self::pageKey($row['url']))
                            throw new \InvalidArgumentException('SAME_PAGE',$index+1);
                        if($k==='rivalUrl')self::valid(strtolower(parse_url($v,PHP_URL_HOST))!==$host);
                    }
                    if($k==='date'||$k==='previousDate')self::valid(preg_match('/^20\d\d-\d\d-\d\d$/D',$v)===1&&gmdate('Y-m-d',strtotime($v.' UTC')?:0)===$v);
                }elseif(is_bool($value))self::valid(is_bool($v));
                else{
                    $decimal=str_ends_with($k,'Pct')||in_array($k,['marginPerLead','fixCost'],true);
                    self::valid((is_int($v)||($decimal&&is_float($v)))&&$v>=0&&$v<=1000000000);
                    if(str_ends_with($k,'Pct'))self::valid($v<=100);
                    if($k==='days')self::valid($v>=1&&$v<=366);
                }
            }
            $scope=[$row['date'],$row['days']??null,$row['currency']??null,$row['metric']??null,$row['previousDate']??null];
            if($type===23)$scope[]=isset($row['conversionPct'])?(isset($row['marginPerLead'],$row['fixCost'])?'money':'leads'):'clicks';
            $context??=$scope;
            self::valid($scope===$context);
            $keys=match($type){
                22=>['url','channel'],25=>['model','market','prompt','rival'],26=>['item','variant'],
                28=>['query','market','device'],29=>['query','market','device','rivalUrl'],default=>['url']
            };
            $key=json_encode(array_map(fn($k)=>in_array($k,['url','rivalUrl'],true)?self::pageKey($row[$k]):$row[$k],$keys),JSON_THROW_ON_ERROR);
            if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_ROW',$index+1);
            $seen[$key]=true;
            [$score,$fact,$action]=self::evaluate($type,$row,$tr);
            if($type===22)$total+=$score;
            $entry=['url'=>$row['url'],'score'=>$score,'fact'=>$fact,'action'=>$action];
            if($type===27){
                $entry['schema']=json_encode(['@context'=>'https://schema.org','@type'=>'WebPage',
                    'name'=>$row['topic'].' — '.$row['brand'],'url'=>$row['url']],
                    JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_THROW_ON_ERROR);
            }
            $results[]=$entry;
        }
        usort($results,fn($a,$b)=>$type===22?$a['score']<=>$b['score']:$b['score']<=>$a['score']);
        $periods=null;
        if($context[1]){
            $end=strtotime($context[0].' UTC');
            $span=$context[1]*86400;
            $periods=[gmdate('Y-m-d',$end-2*$span+86400).' – '.gmdate('Y-m-d',$end-$span),
                gmdate('Y-m-d',$end-$span+86400).' – '.$context[0]];
        }
        return ['items'=>$results,'total'=>$type===22?$total:null,'date'=>$context[0],'periods'=>$periods];
    }

    private static function evaluate(int $type,array $r,callable $t):array
    {
        $n=static fn($v)=>round($v,2);
        $question=static fn($v)=>$v?'✓':'×';
        switch($type){
            case 22:
                $a=$r['sessionsBefore'];$b=$r['sessionsAfter'];$x=$r['leadsBefore'];$y=$r['leadsAfter'];
                self::valid(($a||!$x)&&($b||!$y));
                $fact=$r['channel'].' · '.$t('Сеансы|Сеанси|Sessions')." $a → $b · ".$t('Заявки|Заявки|Leads')." $x → $y (Δ ".($y-$x).")";
                if(!$a||!$b)return [$y-$x,$fact,$t('Нет сеансов в одном периоде. Проверьте сбор данных.|Немає сеансів за один період. Перевірте збір даних.|Missing sessions in one period. Check tracking.')];
                $volume=($b-$a)*$x/$a;
                $rate=$y-$x-$volume;
                return [$y-$x,$fact.' · '.$t('Вклад трафика|Внесок трафіку|Traffic effect').' '.$n($volume).' · '.$t('Конверсии|Конверсії|Conversion effect').' '.$n($rate),
                    $rate<$volume&&$rate<0?$t('Проверьте форму и событие заявки на этой странице.|Перевірте форму та подію заявки.|Check the form and lead event on this page.'):
                    ($volume<0?$t('Сверьте снижение сеансов с источником трафика.|Звірте спад сеансів із джерелом трафіку.|Check falling sessions against the channel source.'):$t('Сверьте события с CRM.|Звірте події з CRM.|Reconcile events with CRM.'))];
            case 23:
                self::valid($r['impressions']>0&&$r['clicks']<=$r['impressions']&&$r['targetMinPct']<=$r['targetMaxPct']&&preg_match('/^[A-Z]{3}$/D',$r['currency'])===1);
                $lead=$r['conversionPct']!==null;
                $cash=$lead&&isset($r['marginPerLead'],$r['fixCost']);
                $estimate=static function($pct)use($r,$lead,$cash){
                    $v=max(0,$r['impressions']*$pct/100-$r['clicks']);
                    if($lead)$v*=$r['conversionPct']/100;
                    return $cash?$v*$r['marginPerLead']-$r['fixCost']:$v;
                };
                $low=$estimate($r['targetMinPct']);$high=$estimate($r['targetMaxPct']);
                return [$low,$t('Сценарий|Сценарій|Scenario').' '.$n($low).' … '.$n($high).' '.($cash?$r['currency']:($lead?$t('заявок|заявок|leads'):$t('кликов|кліків|clicks'))),
                    $low<=0?$t('Проверьте допущения до вложений.|Перевірте припущення до інвестицій.|Review assumptions before investing.'):$t('Проверьте заголовок в выдаче и повторите замер CTR.|Перевірте заголовок і повторіть замір CTR.|Review the search title and remeasure CTR.')];
            case 24:
                $fact=$r['metric'].' · '.$t('Исправлено|Виправлено|Fixed').' '.$question($r['fixed']).' · '.$r['before'].' → '.$r['after'].' · '.$r['controlUrl'].' · '.$r['controlBefore'].' → '.$r['controlAfter'];
                if(!$r['before']||!$r['controlBefore'])return [0,$fact,$t('Нет базы для сравнения. Соберите ещё один период.|Немає бази. Зберіть ще один період.|No baseline. Collect another period.')];
                $delta=100*($r['after']/$r['before']-$r['controlAfter']/$r['controlBefore']);
                return [$delta,$fact.' · Δ '.$n($delta).$t(' п. п.| в. п.| pp'),
                    !$r['fixed']?$t('Сначала подтвердите исправление.|Спершу підтвердьте виправлення.|Verify the fix first.'):$t('Разница темпов роста не доказывает причину. Проверьте сезонность и объём выборки.|Різниця темпів не доводить причину. Перевірте сезонність та обсяг вибірки.|Growth difference does not establish cause. Check seasonality and sample size.')];
            case 25:
                $gap=$r['recommendedRival']&&!$r['mentioned'];
                return [(int)$gap,implode(' · ',[$r['model'],$r['market'],$r['prompt'],$t('Наш бренд|Наш бренд|Our brand').' '.$question($r['mentioned']),$r['rival'].' '.$question($r['recommendedRival']),$r['citation']?:$t('Источник не указан|Джерело не вказано|No citation recorded')]),
                    ($gap?$t('Проверьте источник и дополните страницу подтверждённым фактом|Перевірте джерело й додайте підтверджений факт|Check the source and add the verified fact').' — '.$r['missingFact'].'. ':'').$t('Повторите вопрос в этой модели.|Повторіть питання в цій моделі.|Repeat the prompt in this model.')];
            case 26:
                [$score,$action]=match(true){
                    !$r['approved']=>[3,$t('Устраните причину отклонения в фиде|Усуньте причину відхилення у фіді|Fix the feed rejection').' — '.$r['issue']],
                    !$r['inStock']=>[2,$t('Сверьте остаток в фиде и на сайте.|Звірте залишок у фіді й на сайті.|Reconcile stock on the site and feed.')],
                    $r['clicks']>0&&!$r['orders']=>[1,$t('Проверьте цену, доставку и отслеживание покупок.|Перевірте ціну, доставку й облік покупок.|Review pricing, delivery and purchase tracking.')],
                    default=>[0,$t('Сверьте покупки с магазином.|Звірте покупки з магазином.|Check orders against store records.')]
                };
                return [$score,$r['item'].' · '.$r['variant'].' · '.$t('Допуск|Допуск|Approval').' '.$question($r['approved']).' · '.$t('Наличие|Наявність|Stock').' '.$question($r['inStock']).' · '.$t('Клики / заказы|Кліки / замовлення|Clicks / orders').' '.$r['clicks'].' / '.$r['orders'],$action];
            case 27:
                $title=$r['topic'].' — '.$r['brand'];
                return [(int)($title!==$r['title']),$r['title'].' → '.$title,
                    $t('Проверьте соответствие содержанию. Добавьте ссылку со страницы|Перевірте відповідність змісту. Додайте посилання зі сторінки|Verify the title matches the content. Link from').' '.$r['linkFrom'].' · '.$t('Текст ссылки|Текст посилання|Anchor').' «'.$r['topic'].'».'];
            case 28:
                $swapped=($r['before']<=>$r['secondBefore'])*($r['after']<=>$r['secondAfter'])<0;
                $delta=$r['after']+$r['secondAfter']-$r['before']-$r['secondBefore'];
                return [(int)$swapped,$r['query'].' · '.$r['market'].' · '.$r['device'].' · '.$r['before'].' → '.$r['after'].' · '.$r['secondUrl'].' · '.$r['secondBefore'].' → '.$r['secondAfter'].' · Δ '.$t('кликов|кліків|clicks').' '.$delta,
                    $swapped?$t('Сменился лидер. Сравните намерения и внутренние ссылки обеих страниц.|Змінився лідер. Зіставте наміри й посилання обох сторінок.|Leader switched. Compare intent and internal links on both pages.'):$t('Смены лидера нет. Проверьте суммарные клики.|Лідер не змінився. Перевірте сумарні кліки.|No reversal. Review total clicks.')];
            case 29:
                self::valid($r['previousDate']<$r['date']);
                foreach(['rankBefore','rankAfter','rivalBefore','rivalAfter'] as $k)self::valid($r[$k]>=1&&$r[$k]<=1000);
                $pass=$r['rankBefore']<$r['rivalBefore']&&$r['rankAfter']>$r['rivalAfter'];
                return [(int)$pass,implode(' · ',[$r['query'],$r['market'],$r['device'],$r['rankBefore'].' → '.$r['rankAfter'],$r['rivalUrl'],$r['rivalBefore'].' → '.$r['rivalAfter'],$t('Новые ссылки|Нові посилання|New links').' '.$r['newLinks']]),
                    ($pass?$t('Конкурент обошёл страницу.|Конкурент обійшов сторінку.|Rival moved ahead.'):$t('Обгон не зафиксирован.|Випередження не зафіксовано.|No overtake.')).' '.
                    ($r['contentChanged']?$t('Сравните изменения текста. Проверьте гипотезу повторным замером.|Порівняйте зміни тексту. Повторіть замір.|Compare content changes and remeasure.'):$t('Проверьте источники ссылок и повторите замер.|Перевірте джерела посилань і повторіть замір.|Review link sources and remeasure.'))];
        }
    }
}
