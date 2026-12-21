<?php
declare(strict_types=1);
namespace AIVisiory\Research;

/** Read-only results for one demo project. No transport, storage or billable work. */
final class Insights {
    // Complete-link clustering: every pair must share three distinct top-ten URLs.
    // Stable order prevents a provider's row order from changing assignments.
    public static function clusters(array $lists):array {
        ksort($lists,SORT_STRING);
        $groups=[];
        foreach($lists as $term=>$urls){
            $urls=array_unique($urls);
            if(count($urls)!==10)continue;
            foreach($groups as $index=>$members){
                foreach($members as $existing){
                    if(count(array_intersect($urls,$existing))<3)continue 2;
                }
                $groups[$index][$term]=$urls;
                continue 2;
            }
            $groups[]=[$term=>$urls];
        }
        return array_map('array_keys',$groups);
    }

    public static function citations(array $observations,array $sites):array {
        $hits=array_fill_keys($sites,0);
        $known=$missing=0;
        $gaps=[];
        foreach($observations as $query=>$row){
            if(!$row['overview'])continue;
            if($row['sources']===null){$missing++;continue;}
            $known++;
            $found=array_intersect($sites,$row['sources']);
            foreach($found as $site)$hits[$site]++;
            if($found&&!in_array($sites[0],$found,true))$gaps[]=$query;
        }
        return [$hits,$known,$missing,$gaps];
    }

    public static function donors(array $own,array $competitors):array {
        $counts=[];
        foreach($competitors as $sites){
            foreach(array_diff(array_unique($sites),$own) as $site)
                $counts[$site]=($counts[$site]??0)+1;
        }
        ksort($counts);
        arsort($counts);
        return $counts;
    }

    public static function turnover(array $before,array $after):?int {
        if(count(array_unique($before))!==10||count(array_unique($after))!==10)return null;
        return count(array_diff(array_unique($after),$before));
    }

    public static function roi(array $rows,int $costCents):?float {
        if(!$rows||$costCents<=0)return null;
        $profit=0;
        $pages=[];
        foreach($rows as $row){
            if(!is_numeric($row[7]??null)||isset($pages[$row[1]]))return null;
            $pages[$row[1]]=true;
            $profit+=(int)round($row[7]*100);
        }
        return round(100*$profit/($costCents*count($pages)),1);
    }

    public static function panel(Reports $s,int $id,array $rows):array {
        $t=$s->t(...);
        $lines=[];
        $urls=static fn($i,$day)=>array_column(Sample::serp($s->host,$i,$s->market,$s->device,$day,10),'url');
        switch($id){
            case 50:
                $title=$t('Кластеры и страницы|Кластери та сторінки|Clusters and target pages');
                $lists=$targets=[];
                foreach($s->ideas as $i=>$item){
                    $term=$item['keyword'];
                    $lists[$term]=$urls($i,6);
                    $targets[$term]='https://'.$s->host.Sample::PATHS[$i];
                }
                foreach(self::clusters($lists) as $n=>$terms){
                    foreach($terms as $term)$lines[]='#'.($n+1).' · '.$term.' → '.$targets[$term];
                }
                $help=$t('Внутри группы у каждой пары есть минимум три общих URL в ТОП-10. Одиночные запросы проверьте отдельно перед объединением страниц.|У групі кожна пара має щонайменше три спільні URL у ТОП-10. Окремі запити перевірте перед об’єднанням сторінок.|Every pair shares at least three top-ten URLs. Check single queries separately before merging pages.');
                break;
            case 73:
                $title=$t('Видимость в Google AI Overviews|Видимість у Google AI Overviews|Google AI Overviews visibility');
                $observations=[];
                foreach($s->ideas as $i=>$item)$observations[$item['keyword']]=SerpFeatures::sample($s,$i);
                [$hits,$known,$missing,$gaps]=self::citations($observations,$s->sites);
                foreach($hits as $host=>$count)$lines[]=$host.' · '.($known?"$count / $known · ".round(100*$count/$known,1).'%':'—');
                $lines[]=$t('Без списка источников|Без переліку джерел|Sources unavailable').' · '.$missing;
                foreach($gaps as $query)$lines[]=$t('Цитируют конкурента|Цитують конкурента|Competitor cited').' · '.$query;
                $help=$t('Доля обзоров с цитатой домена среди обзоров с известными источниками. Сравните ответы конкурентов с вашей страницей.|Частка оглядів із цитатою домену серед оглядів із відомими джерелами. Порівняйте відповіді конкурентів зі своєю сторінкою.|Share of overviews citing each domain where sources are known. Compare competitors’ answers with your page.');
                break;
            case 65:
                $title=$t('Общие доноры конкурентов|Спільні донори конкурентів|Competitor link intersect');
                $counts=self::donors(array_column($s->report(62)[1],0),array_map('array_keys',Sample::DONORS));
                foreach($counts as $host=>$count)$lines[]=$host.' · '.$count.' / '.count(Sample::RIVALS);
                $help=$t('Сколько конкурентов получают ссылки с каждого сайта без ссылки на проект. Сначала проверьте общих доноров и тематику.|Скільки конкурентів отримують посилання з кожного сайту без посилання на проєкт. Спершу перевірте спільних донорів і тематику.|Number of competitors linked by each site missing from your profile. Review shared sources and relevance first.');
                break;
            case 57:
                $title=$t('Смена URL в ТОП-10|Зміна URL у ТОП-10|Top-ten URL turnover');
                $prior=$urls($s->q,0);
                for($day=1;$day<=6;$day++){
                    $now=$urls($s->q,$day);
                    $change=self::turnover($prior,$now);
                    $lines[]=(22+$day).'.11 · '.($change===null?'—':($change*10).'%');
                    $prior=$now;
                }
                $help=$t('Доля новых URL относительно вчерашней десятки. При скачке проверьте, кто занял места.|Частка нових URL проти попереднього дня. Перевірте, хто зайняв місця.|Share of URLs new to the top ten since yesterday. Inspect new entrants on days with spikes.');
                break;
            case 79:
                $title=$t('Сравнение городов|Порівняння міст|City comparison');
                foreach(Sample::GRID as $i=>$grid){
                    $s->gridReport($grid);
                    $known=array_filter($grid,'is_int');
                    $top=count(array_filter($known,static fn($v)=>$v<=3));
                    $lines[]=explode(',',Sample::MARKETS[$i])[0].' · TOP 3 · '.($known?$top.' / '.count($known):'—');
                }
                $help=$t('Точки карты с позицией в первой тройке среди измеренных. Проверьте районы со слабой видимостью.|Точки карти у першій трійці серед виміряних. Перевірте райони зі слабкою видимістю.|Measured grid points in the top three. Check neighbourhoods with low visibility.');
                break;
            case 91:
                $title=$t('Прогноз окупаемости за месяц|Прогноз окупності за місяць|Estimated monthly ROI');
                $roi=self::roi($rows,Advice::PAGE_COST_CENTS);
                $lines[]='ROI · '.($roi===null?'—':$roi.'%');
                $help=$t('Сумма расчётной прибыли после затрат, делённая на расходы выбранных страниц. Перед решением проверьте маржу и конверсию.|Сума прогнозованого прибутку після витрат, поділена на витрати вибраних сторінок. Перевірте маржу та конверсію.|Estimated net profit divided by total spend on the listed pages. Verify margin and conversion before deciding.');
                break;
            default:return [];
        }
        return [$title,$lines,$help];
    }
}
