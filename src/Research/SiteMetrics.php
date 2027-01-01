<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** A series keeps the page and all identifying dimensions together. Values are observations, not synthetic scores. */
final class SiteMetrics
{
    public static function source(int $id):int
    {
        return match($id){
            44,45,47,57,58,59=>14,46=>107,48,49,50,51=>101,
            52,53,56,71,81,83,84,85,86=>10,54,55,72=>102,
            60,61,62,63,64,67,68=>13,65,66=>103,69,70=>106,
            73=>11,74,88=>105,75,76,77=>104,78,79=>20,80=>19,82=>101,
            87=>109,89,90,92=>0,91=>108,
            default=>throw new \InvalidArgumentException()
        };
    }

    // label, action, whether an increase warrants review (-1 for a decline, 0 for context)
    public static function guide(int $id):array
    {
        return match($id){
            44,45,46,57,78,79=>['Позиция|Позиція|Rank','Сравните лидеров выдачи и полноту ответа на запрос в том же регионе.|Порівняйте лідерів видачі та повноту відповіді в тому ж регіоні.|Compare top results and answer coverage in the same market.',1],
            47=>['Отставание в позициях|Відставання в позиціях|Rank gap','При положительном разрыве сравните заголовок и формат страницы конкурента.|За додатного розриву порівняйте заголовок і формат конкурента.|For a positive gap compare the competitor’s title and format.',1],
            48,49,50,51,82=>['Визиты конкурента|Візити конкурента|Competitor visits','Проверьте цель запроса и дополните свою страницу недостающими фактами.|Перевірте намір запиту й доповніть сторінку фактами.|Check intent and fill evidence gaps on your page.',0],
            53,56=>['Спрос|Попит|Volume','Сверьте сезонность спроса перед обновлением контента.|Звірте сезонність попиту перед оновленням.|Check seasonality before refreshing content.',0],
            54=>['Сложность /100|Складність /100|Difficulty /100','Сопоставьте сложность с целевыми переходами и сравните узкие запросы.|Зіставте складність із переходами та порівняйте вузькі запити.|Compare difficulty and qualified visits with more specific terms.',0],
            55,72=>[$id===55?'CPC':'CPC × clicks','Сопоставьте со стоимостью привлечения. Это не прибыль.|Порівняйте з вартістю залучення. Це не прибуток.|Compare with acquisition costs. This does not measure profit.',0],
            58,59=>[$id===58?'100 / rank · %':'Доля против одного соперника, %|Частка проти одного суперника, %|Two-site share, %','Проверьте позиции по тому же запросу. Оценка по обратным позициям, без данных о кликах.|Звірте позиції за запитом. Оцінка за оберненими позиціями, без кліків.|Check ranks for this query. Based on reciprocal rank, without click data.',-1],
            60,61,63,64,67=>['Активна · 1/0|Активне · 1/0|Live · 1/0','При потере проверьте ответ страницы и адрес ссылки. Подтвердите вручную до изменения.|Якщо втрачено, перевірте відповідь сторінки та адресу посилання.|For lost links confirm response status and destination before editing.',-1],
            62,68=>['Домены|Домени|Domains','Сверьте полноту индекса и восстановите ценные потерянные ссылки.|Звірте повноту індексу й відновіть цінні посилання.|Check index coverage and recover valuable lost links.',-1],
            65,66=>['Есть ссылка · 1/0|Є посилання · 1/0|Linked · 1/0','Оцените уместность упоминания на площадке конкурента.|Оцініть доречність згадки на сайті конкурента.|Check editorial fit on the referring site before outreach.',-1],
            69,70=>['Оценка источника /100|Оцінка джерела /100|Provider score /100','Проверьте новые и потерянные домены у того же поставщика.|Перевірте нові й втрачені домени того ж джерела.|Check gained and lost domains from the same provider.',-1],
            73=>['Цитата URL · 1/0|Цитата URL · 1/0|URL cited · 1/0','Сверьте факт с эталоном, опубликуйте источник и повторите запрос.|Звірте факт, додайте джерело та повторіть запит.|Verify the claim, cite a primary source and repeat the prompt.',-1],
            74,88=>['Упоминание · 1/0|Згадка · 1/0|Mention · 1/0','Проверьте контекст упоминания по первоисточнику.|Перевірте контекст згадки за першоджерелом.|Read the original context before responding.',-1],
            75,76,77=>['Позиция рекламы|Позиція реклами|Ad position','Сравните обещание объявления с ответом на своей странице.|Зіставте обіцянку оголошення з відповіддю на своїй сторінці.|Compare the ad promise with what your page delivers.',0],
            80=>['Оценка /5|Оцінка /5|Rating /5','Проверьте жалобу и подготовьте ответ до публикации.|Перевірте скаргу й підготуйте відповідь.|Verify the complaint before publishing a reply.',-1],
            87=>['Визиты|Візити|Visits','Базовый прогноз следующего дня равен последнему наблюдению. Проверьте ошибку на истории.|Базовий прогноз наступного дня дорівнює останньому спостереженню. Перевірте похибку.|The next-day baseline repeats the latest observation. Review historical error.',-1],
            91=>['Выручка − расходы|Виторг − витрати|Revenue − costs','При отрицательном результате проверьте расходы и конверсию этой страницы.|За від’ємного результату перевірте витрати та конверсію сторінки.|If negative, review costs and conversions on this page.',-1],
            86=>['Страницы|Сторінки|Pages','Сравните намерения до объединения конкурирующих страниц.|Зіставте наміри до об’єднання сторінок.|Check intent before consolidating competing URLs.',1],
            default=>['Клики|Кліки|Clicks','Проверьте соответствие H1 запросу и дайте прямой ответ в начале страницы.|Перевірте відповідність H1 запиту й дайте відповідь на початку сторінки.|Align the H1 with the query and answer it near the top.',-1]
        };
    }

    private static function point(int $id,array $r):?array
    {
        $key=static fn(string $keys)=>array_map(fn($k)=>$r[$k]??null,explode(' ',$keys));
        $url=$r['target']??$r['url']??'';
        $market=$r['market']??'';
        $note='';
        $flag=false;
        switch(self::source($id)){
        case 14:
            $keys=$key('engine query country language device competitor screen video channel');
            $v=$r['rank']; $other=$r['rivalRank'];
            if(!$v)return null;
            if($id===45)$keys=$key('country device language engine query competitor screen video channel');
            if($id===47||$id===59){
                if(!$other)return null;
                $v=$id===47?$v-$other:round(100*$other/($v+$other),2);
            }elseif($id===58)$v=round(100/$v,2);
            $note=$r['block'].' · #'.$r['rank'].' / '.($other?'#'.$other:'—');
            $flag=$r['rank']>10||($other&&$other<$r['rank']);
            break;
        case 10:
            $keys=$key('query country language source tag');
            $url=$r['url']??$r['target']??'';
            if($r['target']&&$r['target']!==$url)$keys[]=$r['target'];
            $v=match($id){53,56=>$r['volume'],86=>$r['pages'],default=>$r['clicks']};
            $note=implode(' · ',array_filter([$r['related'],$r['question']?'?':'']));
            $flag=$r['conflict']||$r['pages']>1||$v===0;
            break;
        case 11:
            if($r['conflict']===null||!preg_match('/^(?:Google(?: AI)? Overviews?|AI Overviews?|Google AIO|AIO)$/iD',$r['engine']))return null;
            $keys=$key('engine prompt fact');
            $v=(int)$r['cited'];
            $note=$r['claim'].' → '.$r['approved'].' · '.($r['citation']??'—');
            $flag=$r['conflict']||!$v;
            break;
        case 13:
            if(in_array($id,[62,68],true)){
                $url=''; $keys=[$r['index']]; $v=$r['domains'];
                $note='+'.($r['gained']??'—').' / −'.($r['lost']??'—');
                $flag=$r['lost']>0;
            }else{
                $keys=$key('index source');
                $v=$r['score']===null?null:(int)$r['live'];
                $note=$r['anchor'].' · HTTP '.$r['code'].' · '.$r['rel'].' · '.$r['action'];
                $flag=!$r['live']||$r['signal']||$r['changed'];
            }
            break;
        case 19:
            $keys=$key('branch source'); $v=$r['rating']; $note=$r['review']; $flag=$r['stage']!=='reviewed';break;
        case 20:
            $keys=$key('query language lat lon radius business'); $v=$r['rank']; $note='Δ '.($r['gap']??'—'); $flag=$r['gap']>0;break;
        case 101:
            $keys=$key('market competitor query landing');$v=$r['visits'];
            $note='#'.$r['rank'].' / '.($r['ownRank']?'#'.$r['ownRank']:'—');
            $flag=!$r['ownRank']||$r['rank']<$r['ownRank'];break;
        case 102:
            $keys=$key('market query currency');
            $v=match($id){54=>$r['difficulty'],55=>$r['cpc'],72=>round($r['clicks']*$r['cpc'],4)};
            $note=$r['clicks'].' × '.$r['cpc'].' '.$r['currency'];break;
        case 103:
            $keys=$key('market competitor referrer');$v=$r['linked'];$flag=!$v&&$r['topic'];$note='Topic · '.$r['topic'];break;
        case 104:
            $keys=$key('market advertiser query ad'); $v=$r['position'];$note=$r['ad'];break;
        case 105:
            $keys=$key('market engine query');$v=$r['mentioned'];$note=$r['tone'].' · '.$r['evidence'];$flag=!$v||$r['tone']==='negative';break;
        case 106:
            if($r['scope']!==($id===69?'domain':'page'))return null;
            $keys=$key('market provider scope');$v=$r['score'];break;
        case 107:
            $keys=$key('market query landing');$v=$r['rank'];$flag=$v<=10;break;
        case 108:
            $keys=$key('market currency');$v=round($r['revenue']-$r['cost'],4);$note=$r['revenue'].' − '.$r['cost'];$flag=$v<0;break;
        case 109:
            $keys=[$market];$v=$r['visits'];break;
        default:return null;
        }
        if($v===null)return null;
        return ['date'=>$r['date'],'key'=>$keys,'url'=>$url,'value'=>0+$v,'note'=>$note,'flag'=>(bool)$flag,'raw'=>$r];
    }

    private static function advice(int $id,array $r,bool $bad):string
    {
        if($id===91){
            if($r['cost']==0)return 'Проверьте полноту расходов. ROI при нулевых расходах не определён.|Перевірте повноту витрат. ROI за нульових витрат не визначений.|Check for missing costs. ROI is undefined with zero costs.';
            if($bad)return 'Сравните стоимость привлечения и выручку на заказ за те же даты.|Порівняйте вартість залучення й виторг на замовлення за ті самі дати.|Compare acquisition cost and revenue per order for these dates.';
            if($r['revenue']<$r['cost'])return 'Проверьте затраты и возвраты до роста бюджета.|Звірте витрати й повернення до збільшення бюджету.|Reconcile costs and refunds before raising spend.';
            return 'Сверьте возвраты и себестоимость перед увеличением бюджета.|Звірте повернення й собівартість перед збільшенням бюджету.|Check refunds and cost of goods before raising the budget.';
        }
        if($id===74||$id===88){
            if($r['tone']==='negative')return 'Проверьте претензию в источнике и уточните спорный факт на странице.|Перевірте скаргу в джерелі й уточніть спірний факт на сторінці.|Check the complaint against its source and clarify the disputed fact on the page.';
            if(!$r['mentioned'])return 'Сравните источники ответа с этой страницей. Добавьте недостающие факты и повторите запрос в той же модели.|Порівняйте джерела відповіді зі сторінкою. Додайте відсутні факти й повторіть запит у тій самій моделі.|Compare cited sources with this page. Fill factual gaps and repeat the prompt in the same model.';
            return 'Сохраните источник и повторите запрос после обновления страницы.|Збережіть джерело й повторіть запит після оновлення сторінки.|Keep the evidence and repeat the prompt after the page update.';
        }
        if($id===73){
            if($r['conflict'])return 'Исправьте расхождение с эталоном и повторите запрос.|Усуньте розбіжність з еталоном і повторіть запит.|Resolve the discrepancy and repeat the prompt.';
            if(!$r['cited'])return 'Проверьте источник ответа и доступность страницы для индексации.|Перевірте джерело й доступність сторінки для індексації.|Check the cited evidence and indexability of your page.';
            return 'Сохраните запрос для повторной проверки цитаты.|Збережіть запит для перевірки цитати.|Keep this prompt to retest the citation.';
        }
        if(self::source($id)===10){
            if($r['pages']>1||$r['conflict'])return 'Сопоставьте все URL по запросу и выберите целевую страницу.|Зіставте URL запиту та оберіть цільову сторінку.|Compare the ranking URLs and select a target.';
            if($r['question'])return 'Дайте краткий ответ сразу под заголовком и проверьте клики.|Дайте коротку відповідь під заголовком і перевірте кліки.|Answer directly below the heading and recheck clicks.';
            if($r['clicks']===0)return 'Проверьте показы и соответствие сниппета запросу.|Звірте покази й відповідність сніпета запиту.|Check impressions and snippet relevance.';
        }
        if(self::source($id)===13&&$id!==62&&$id!==68){
            if($r['code']>=400)return 'Проверьте доступность источника и найдите замену.|Перевірте доступність джерела й знайдіть заміну.|Verify source availability and find a replacement.';
            if(!$r['live'])return 'Свяжитесь с владельцем после сверки целевого URL.|Зверніться до власника після перевірки URL.|Verify the target before contacting the publisher.';
            if($r['signal'])return 'Проверьте связанные домены вручную до любых действий.|Перевірте пов’язані домени вручну.|Check related domains manually before acting.';
        }
        if(self::source($id)===14&&!$bad&&$r['rank']>10&&$r['rank']<=20)
            return 'Сравните ответ с первой десяткой и добавьте внутреннюю ссылку с релевантной страницы. Перепроверьте позицию.|Порівняйте відповідь з першою десяткою та додайте внутрішнє посилання. Перевірте позицію знову.|Compare intent with the top ten and add a relevant internal link. Recheck rank.';
        if(self::source($id)===14&&$bad)return 'Сверьте изменения выдачи и страницы между датами.|Зіставте зміни видачі й сторінки між датами.|Compare SERP and page changes between measurements.';
        return self::guide($id)[1];
    }

    public static function outcomes(int $risk):array
    {
        return [''=>'Все результаты|Усі результати|All results',
            'baseline'=>'Нет предыдущего значения|Немає попереднього значення|No previous value',
            'same'=>'Без изменений|Без змін|Unchanged']+($risk?[
            'better'=>'Улучшение|Покращення|Improved',
            'worse'=>'Ухудшение|Погіршення|Worse'
        ]:['changed'=>'Изменение|Зміна|Changed']);
    }

    /** Search authorized, calculated rows. A query must never split the latest and prior observations. */
    private static function matches(\PDO $db,array $texts,string $filter):array
    {
        $query=$db->prepare("SELECT seq FROM JSON_TABLE(?, '$[*]' COLUMNS(
            seq FOR ORDINALITY, contents LONGTEXT PATH '$')) AS g
            WHERE LOCATE(?,CONVERT(g.contents USING utf8mb4) COLLATE utf8mb4_unicode_ci)>0 ORDER BY seq");
        $selected=[];
        foreach(array_chunk($texts,128) as $batch=>$chunk){
            $query->execute([json_encode($chunk,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$filter]);
            foreach($query->fetchAll(\PDO::FETCH_COLUMN) as $n)$selected[]=$batch*128+(int)$n-1;
        }
        return $selected;
    }

    public static function report(int $id,array $versions,string $filter='',bool $onlyFlags=false,string $lang='en',string $outcome='',?\PDO $db=null):array
    {
        $risk=self::guide($id)[2];
        $labels=self::outcomes($risk);
        if(!isset($labels[$outcome]))throw new \InvalidArgumentException('OUTCOME');
        $series=[];$skipped=0;
        foreach($versions as $index=>$version){
            foreach($version['rows'] as $raw){
                $p=self::point($id,$raw);
                if(!$p){$skipped++;continue;}
                $k=json_encode([$p['url'],$p['key']],JSON_THROW_ON_ERROR);
                if($index&&!isset($series[$k]))continue;
                $day=$p['date'];
                $old=$series[$k][$day]??null;
                if($old){
                    if($old['version']===$index&&($old['value']!==$p['value']||$old['note']!==$p['note']))
                        throw new \InvalidArgumentException('CONFLICT');
                    continue;
                }
                $series[$k][$day]=$p+['version'=>$index];
            }
        }
        $rows=$texts=[];$improved=$worse=$flags=$measured=0;
        foreach($series as $points){
            krsort($points,SORT_STRING);
            $days=array_values($points);
            $i=array_search(0,array_column($days,'version'),true);
            $p=$days[$i]; $prior=$days[$i+1]??null;
            $r=$p['raw'];$delta=$prior?round($p['value']-$prior['value'],4):null;
            $needle=implode(' · ',array_filter($p['key'],static fn($value)=>$value!==null&&$value!==''));
            $searchable=$needle.' '.$p['url'].' '.$p['note'];
            if(!$db&&$filter!==''&&mb_stripos($searchable,$filter)===false)continue;
            if(!match($id){
                51,65=>$p['flag'],61=>$prior&&$delta!=0,64=>$p['flag'],
                66=>$r['topic']==='1',67=>$r['code']>=400,

                default=>true
            })continue;
            if($id===87){
                $errors=[];
                for($j=$i;isset($days[$j+1]);$j++){
                    if(strtotime($days[$j]['date'].' UTC')-strtotime($days[$j+1]['date'].' UTC')!==86400)break;
                    $errors[]=abs($days[$j]['value']-$days[$j+1]['value']);
                }
                $p['note']=count($errors)>=6?'+1d: '.$p['value'].' · MAE '.round(array_sum($errors)/count($errors),2).' · n='.count($errors):'MAE — (<7d)';
            }
            if($id===81){
                $intent=match(true){
                    preg_match('/\b(buy|order|купить|купити|замовити|заказать)\b/iu',$r['query'])===1=>'transactional',
                    preg_match('/\b(price|best|vs|цена|ціна|лучший|кращий|сравнение|порівняння)\b/iu',$r['query'])===1=>'commercial',
                    $r['question']=>'informational',default=>'—'
                };
                $p['note']=$intent.' · '.$p['note'];
            }
            if($id===57)$p['note']=implode(' → ',array_map(fn($day)=>$day['date'].' #'.$day['value'],array_reverse(array_slice($days,$i,7))));
            if($id===56)$p['note']=implode(' → ',array_map(fn($day)=>$day['date'].' · '.$day['value'],array_reverse(array_slice($days,$i,12))));
            if($id===63)$p['note']=$r['anchor'].' · '.$r['rel'];
            if($id===64)$p['note']=($r['signal']??'—').' · '.$p['note'];
            if($id===68)$p['note'].=' · 7d Δ '.($r['weekly Δ %']===null?'—':$r['weekly Δ %'].'%');
            if($id===86)$p['note']='URL × '.$r['pages'].' · '.$r['related'];
            if($id===82)$p['note'].=' · '.$r['landing'];
            if($id===83)$p['note']='H1 · '.$r['query'].' / H2 · '.$r['related'];
            if($id===84)$p['note']='H1 · '.$r['query'].' / H2 · '.$r['related'].' / '.$r['language'].' · '.$r['target'];
            if($id===91&&$r['cost']>0)$p['note'].=' · ROI '.round(100*$p['value']/$r['cost'],2).'%';

            $status=match(true){
                !$prior=>'baseline',
                $delta==0=>'same',
                !$risk=>'changed',
                $delta*$risk>0=>'worse',
                default=>'better'
            };
            if($outcome!==''&&$status!==$outcome)continue;
            $bad=$status==='worse';
            $flag=$p['flag']||$bad;
            if($id===46)$flag=$bad;
            if($onlyFlags&&!$flag)continue;
            $tip=explode('|',self::advice($id,$r,$bad))[['ru'=>0,'uk'=>1,'en'=>2][$lang]];
            $result=explode('|',$labels[$status])[['ru'=>0,'uk'=>1,'en'=>2][$lang]];
            $rows[]=$row=[(int)$flag,$needle,$p['url'],$p['date'],$p['value'],$prior['date']??null,$prior['value']??null,$delta,$p['note'],$tip,$result];
            if($db&&$filter!==''){
                $row[0]=($flag?['ru'=>'Да','uk'=>'Так','en'=>'Yes']:['ru'=>'Нет','uk'=>'Ні','en'=>'No'])[$lang];
                $texts[]=$searchable."\n".implode("\n",array_map(static fn($value)=>$value??'—',$row));
            }
        }
        if($texts){
            $selected=[];
            foreach(self::matches($db,$texts,$filter) as $index)$selected[]=$rows[$index];
            $rows=$selected;
        }
        foreach($rows as $row){
            $flags+=$row[0];
            if($row[7]!==null){
                $measured++;
                if($row[7]*$risk>0)$worse++;elseif($row[7]*$risk<0)$improved++;
            }
        }
        return compact('rows','flags','measured','improved','worse','skipped');
    }
}
