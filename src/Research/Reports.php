<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/Sample.php';
require_once __DIR__.'/SerpFeatures.php';
require_once __DIR__.'/ContentSample.php';
require_once __DIR__.'/MonthlyDemand.php';
require_once __DIR__.'/Advice.php';

final class Reports {
    public array $ideas,$ranks=[],$clicks=[],$sites;
    public string $competitor;
    public function __construct(public readonly string $host,public readonly int $market,public readonly int $device,
        public readonly int $q,public readonly int $rival,public readonly int $depth,public readonly string $lang){
        if(!isset(Sample::TERMS[$q],Sample::RIVALS[$rival],Sample::MARKETS[$market],Sample::DEVICES[$device])
            ||!in_array($depth,[10,20,100],true)||!in_array($lang,['en','ru','uk'],true)
            ||in_array($host,Sample::RIVALS,true)||!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))
            throw new \InvalidArgumentException('Invalid scope');
        $this->competitor=Sample::RIVALS[$rival];
        $this->sites=[$host,...Sample::RIVALS];
        $this->ideas=Sample::ideas($market);
        foreach($this->ideas as $i=>$idea){
            $places=array_column(Sample::serp($host,$i,$market,$device,6),'position','domain');
            foreach($this->sites as $site){
                $pos=$this->ranks[$site][$i]=$places[$site];
                $this->clicks[$site][$i]=self::estimate($idea['search_volume'],$pos);
            }
        }
    }
    public function t(string $s):string {
        $parts=explode('|',$s);
        return $parts[['ru'=>0,'uk'=>1,'en'=>2][$this->lang]]??$parts[0];
    }
    public static function estimate(int $volume,int $rank):int {
        return (int)round($volume*.3/$rank);
    }
    public function gaps():array {
        $g=[];
        foreach($this->ideas as $i=>$idea){
            $own=$this->ranks[$this->host][$i]??null;
            $other=$this->ranks[$this->competitor][$i]??null;
            $volume=$idea['search_volume']??null;
            if(is_int($own)&&$own>10&&$own<=100&&is_int($other)&&$other>=1&&$other<=10
                &&is_int($volume)&&$volume>=0)$g[$i]=$volume;
        }
        arsort($g);
        return $g;
    }
    /** All domains must use the same queries, including those with measured zero volume. */
    private function trafficReport(int $id):array {
        $sites=$this->sites;
        $totals=$top=array_fill_keys($sites,0);
        $pages=[];
        $volume=$ceiling=$used=0;
        foreach($this->ideas as $i=>$idea){
            $v=$idea['search_volume']??null;
            if(!is_int($v)||$v<0||!isset(Sample::PATHS[$i]))continue;
            foreach($sites as $site){
                $position=$this->ranks[$site][$i]??null;
                if(!is_int($position)||$position<1||$position>100)continue 2;
            }
            ++$used;
            $volume+=$v;
            $ceiling+=self::estimate($v,1);
            foreach($sites as $site){
                $rank=$this->ranks[$site][$i];
                $clicks=self::estimate($v,$rank);
                $totals[$site]+=$clicks;
                if($rank<=10)++$top[$site];
                if($site===$this->competitor)$pages['https://'.$site.Sample::PATHS[$i]][]=$clicks;
            }
        }
        $est='Клики ≈|Кліки ≈|Est. clicks';
        $domain='Домен|Домен|Domain';
        $head=match($id){
            48=>[$domain,$est,'TOP 10','Спрос / мес.|Попит / міс.|Volume / mo'],
            49=>['URL','Запросы|Запити|Queries',$est,'Доля кликов сайта, %|Частка кліків сайту, %|Site click share, %'],
            58=>[$domain,$est,'SEO %','Клики при TOP 1|Кліки за TOP 1|Clicks at rank 1','Потенциал, клики|Потенціал, кліки|Click headroom'],
            59=>[$domain,$est,'SOV %','Клики всех доменов|Кліки всіх доменів|All domain clicks']
        };
        $note=Sample::MARKETS[$this->market].' · '.Sample::DEVICES[$this->device].' · 2026-11-28 · '.
            $this->t('Запросы с полными данными|Запити з повними даними|Queries with complete data').' '.$used.'/'.count($this->ideas).
            ' · Σ round(volume × 0.30 / rank) · '.$this->t('Модель, без данных о посещениях.|Модель, без даних про відвідування.|Model estimate without visit data.');
        if(!$used)return [$head,[],$note];
        $rows=[];
        $percent=static fn(int $value,int $base)=>$base>0?round(100*$value/$base,2):'—';
        if($id===49){
            uksort($pages,static fn($a,$b)=>array_sum($pages[$b])<=>array_sum($pages[$a])?:strcmp($a,$b));
            foreach($pages as $url=>$values){
                $sum=array_sum($values);
                $rows[]=[$url,count($values),$sum,$percent($sum,$totals[$this->competitor])];
            }
        }else{
            $all=array_sum($totals);
            uksort($totals,static fn($a,$b)=>$totals[$b]<=>$totals[$a]?:strcmp($a,$b));
            foreach($totals as $site=>$value){
                $rows[]=match($id){
                    48=>[$site,$value,$top[$site],$volume],
                    58=>[$site,$value,$percent($value,$ceiling),$ceiling,$ceiling-$value],
                    59=>[$site,$value,$percent($value,$all),$all]
                };
            }
        }
        return [$head,$rows,$note];
    }

    public function report(int $id):array {
        $q=$this->q;$c=$this->competitor;$host=$this->host;$a=$this->ideas;$rows=[];$note='';
        $term='Запрос|Запит|Keyword';$pos='Место|Місце|Rank';$date='Дата|Дата|Date';
        $monthly='Спрос / мес.|Попит / міс.|Volume / mo';
        $est='Клики ≈|Кліки ≈|Est. clicks';
        $model='Σ round(volume × 0.30 / rank) · 9 keywords';
        if($id>=81)return Advice::build($this,$id);
        if($id>=60 && $id<=70)return $this->linkReport($id,Sample::LINKS);
        switch($id){
            case 44:case 57:
                $sites=$id===44?[$host]:$this->sites;
                $head=$id===44?[$date,$pos,'Δ']:[$date,...$sites,...array_map(static fn($site)=>'Δ '.$site,$sites)];
                $previous=[];
                for($day=0;$day<7;$day++){
                    $positions=array_column(Sample::serp($host,$q,$this->market,$this->device,$day),'position','domain');
                    $current=$changes=[];
                    foreach($sites as $site){
                        $rank=$positions[$site]??null;
                        $current[]=$rank??'—';
                        $changes[]=isset($previous[$site],$rank)?sprintf('%+d',$previous[$site]-$rank):'—';
                    }
                    $rows[]=[($day+22).'.11',...$current,...$changes];
                    $previous=$positions;
                }
                $note=$a[$q]['keyword'].' · '.Sample::MARKETS[$this->market].' · '.Sample::DEVICES[$this->device].' · 2026 · '.
                    $this->t('Δ за день. Плюс означает рост позиции.|Δ за добу. Плюс означає зростання позиції.|Daily change. Positive means better rank.');
                break;
            case 45:
                $head=['Город|Місто|City','Desktop','Mobile'];
                foreach(Sample::MARKETS as $m=>$name){
                    $row=[explode(',',$name)[0]];
                    foreach([0,1] as $d)$row[]=array_column(Sample::serp($host,$q,$m,$d,6),'position','domain')[$host];
                    $rows[]=$row;
                }
                break;
            case 46:
                $head=[$pos,'URL'];
                foreach(Sample::serp($host,$q,$this->market,$this->device,6,$this->depth) as $r)$rows[]=[$r['position'],$r['url']];
                break;
            case 47:
                $head=['Домен|Домен|Domain','TOP 10 ∩ TOP 10'];
                $counts=[];
                foreach($a as $i=>$idea){
                    if($this->ranks[$host][$i]>10)continue;
                    foreach(Sample::serp($host,$i,$this->market,$this->device,6,10) as $r){
                        $site=$r['domain'];
                        if($site!==$host)$counts[$site]=($counts[$site]??0)+1;
                    }
                }
                arsort($counts);
                foreach($counts as $site=>$count)$rows[]=[$site,$count];
                break;
            case 48:case 49:case 58:case 59:
                return $this->trafficReport($id);
            case 50:case 51:
                $head=[$term,$c,$host,$monthly];
                foreach(($id===51?$this->gaps():$a) as $i=>$_)$rows[]=[$a[$i]['keyword'],$this->ranks[$c][$i],$this->ranks[$host][$i],$a[$i]['search_volume']];
                break;
            case 52:case 53:case 54:case 55:case 72:
                $head=[$term,...match($id){52=>['Группа|Група|Group',$monthly],53=>[$monthly,'Город|Місто|City','Последний месяц ряда|Останній місяць ряду|Latest month in series'],54=>['KD / 100'],55=>['CPC · USD'],72=>[$est,'CPC · USD','USD ≈']}];
                $sum=0;
                foreach($a as $i=>$r){
                    if($id===53){
                        $months=MonthlyDemand::rows($r['trend']??[]);
                        $rows[]=[$r['keyword'],$r['search_volume']??'—',Sample::MARKETS[$this->market],$months?end($months)[0]:'—'];
                        continue;
                    }
                    $v=$r['search_volume'];$price=$r['cpc_usd'];$clicks=$this->clicks[$host][$i];
                    $cost=round($price*$clicks,2);$sum+=$cost;
                    $rows[]=[$r['keyword'],...match($id){52=>[Sample::TERMS[$i][1],$v],54=>[Sample::TERMS[$i][4]],55=>[$price],72=>[$clicks,$price,$cost]}];
                }
                if($id===55)$note='CPC · United States · USD';
                if($id===72)$note='CPC · United States · USD · '.$model.' · Σ clicks × CPC ≈ $'.number_format($sum,2);
                break;
            case 56:
                $head=[$date,$monthly,'Δ %'];
                $rows=MonthlyDemand::rows($a[$q]['trend']);
                break;
            case 71:case 74:
                return ContentSample::report($this,$id);
            case 73:case 75:case 76:case 77:
                $head=match($id){
                    73=>[$term,'AI Overview','Цитаты|Цитати|Citations'],
                    75=>['Домен|Домен|Domain','PPC · '.$term],
                    76=>[$term,$pos],
                    77=>[$date,$term,'PPC','URL']
                };
                $note=Sample::MARKETS[$this->market].' · '.Sample::DEVICES[$this->device].' · 2026-11-28';
                $groups=[];$blocks=0;$known=0;$cited=0;
                foreach($a as $i=>$idea){
                    $result=SerpFeatures::sample($this,$i);
                    if($id===73){
                        $sources=$result['sources'];
                        if($result['overview'])$blocks++;
                        if($sources!==null)$known++;
                        if(in_array($host,$sources??[],true))$cited++;
                        $citation=$sources?implode(', ',$sources):'—';
                        if($result['overview']&&$sources===null)$citation=$this->t('Нет данных|Немає даних|Unknown');
                        $rows[]=[$idea['keyword'],$result['overview']?'✓':'×',$citation];
                        continue;
                    }
                    foreach($result['paid'] as $rank=>[$domain,$title,$url]){
                        $groups[$domain][$idea['keyword']]=true;
                        if($domain!==$c||$id===75)continue;
                        $rows[]=$id===76?[$idea['keyword'],$rank]:['28.11',$idea['keyword'],$title,$url];
                    }
                }
                if($id===73)$note.=' · AI Overview '.$blocks.'/'.count($a).' · '.
                    $this->t('Блоки со ссылкой на|Блоки з посиланням на|Blocks citing').' '.$host.' · '.
                    ($known?$cited.'/'.$known:'—').' · '.$this->t('Проверено блоков|Перевірено блоків|Blocks checked').' '.$known.'/'.$blocks;
                if($id===75){
                    $counts=array_map('count',$groups);
                    arsort($counts);
                    foreach($counts as $domain=>$count)$rows[]=[$domain,$count];
                }
                break;
            case 78:
                $head=[$pos,'Компания|Компанія|Business','★ / 5'];
                $rows=Sample::CITY_MAPS[$this->market];
                $note=Sample::MARKETS[$this->market].' · '.Sample::TERMS[6][0].' · '.
                    $this->t('Рейтинг в карточке компании, выборка отзывов показана отдельно.|Рейтинг у картці компанії, вибірку відгуків показано окремо.|Business listing rating. Sampled reviews are shown separately.');
                break;
            case 79:
                return $this->gridReport(Sample::GRID[$this->market]);
            case 80:
                return $this->reviewReport($this->market===1?Sample::PORTLAND_REVIEWS:Sample::REVIEWS);
            default:throw new \InvalidArgumentException('Unknown service');
        }
        return [$head,$rows,$note];
    }

    /** Row-major coordinates, north-west to south-east as in Requests::plan. */
    public function gridReport(array $grid):array {
        if(!array_is_list($grid)||count($grid)!==9)throw new \InvalidArgumentException('grid shape');
        $known=0;$top=0;
        foreach($grid as $i=>$rank){
            if($rank===null){$grid[$i]='—';continue;}
            if(!is_int($rank)||$rank<1)throw new \InvalidArgumentException('grid rank');
            $known++;
            if($rank<=3)$top++;
        }
        $rows=[];
        foreach(['N','·','S'] as $i=>$side)$rows[]=[$side,...array_slice($grid,$i*3,3)];
        $note='Velo · '.Sample::TERMS[6][0].' · '.implode(', ',Sample::CENTRES[$this->market])
            .' · '.$this->t('Замерено|Виміряно|Measured').' '.$known.'/9 · TOP 3 · '.($known?$top.'/'.$known:'—');
        return [['500 m','W','·','E'],$rows,$note];
    }

    private static function reviewCounts(array $rows):array {
        $ratings=array_filter(array_column($rows,0),'is_int');
        $low=array_filter($ratings,static fn(int $stars)=>$stars<=2);
        return [count($ratings),count($low),array_sum($ratings)];
    }

    public function reviewAdvice(array $rows):?string {
        [$known,$low]=self::reviewCounts($rows);
        if(!$low)return null;
        return 'P2 · Velo · '.Sample::MARKETS[$this->market].' · ≤ 2 ★ · '.$low.'/'.$known.' · '.
            $this->t(implode('|',[
                'Разберите отзывы с одной или двумя звёздами. Сверьте жалобы с заказами, устраните подтверждённую причину и ответьте клиентам. Через месяц сравните долю низких оценок в этом же городе.',
                'Розгляньте відгуки з однією або двома зірками. Звірте скарги із замовленнями, усуньте підтверджену причину й дайте відповідь клієнтам. За місяць порівняйте частку низьких оцінок у цьому ж місті.',
                'Check one- and two-star reviews against orders. Resolve confirmed issues and reply to customers. Compare the share of low ratings in the same city next month.'
            ]));
    }

    public function reviewReport(array $reviews):array {
        $rows=[];
        foreach($reviews as $review){
            if(!is_array($review)||!array_is_list($review)||count($review)!==2||!is_string($review[1]))
                throw new \InvalidArgumentException('review shape');
            [$rating,$text]=$review;
            if($rating!==null&&(!is_int($rating)||$rating<1||$rating>5))
                throw new \InvalidArgumentException('review stars');
            $rows[]=[$rating??'—',$text];
        }
        [$known,$low,$sum]=self::reviewCounts($rows);
        $note='Velo · '.Sample::MARKETS[$this->market].' · '.$this->t('Оценок в выборке|Оцінок у вибірці|Rated in sample')
            .' '.$known.'/'.count($rows).' · ★ '.($known?round($sum/$known,1):'—').' / 5 · ≤ 2 ★ × '.($known?$low:'—');
        return [['★','Отзыв|Відгук|Review'],$rows,$note];
    }

    /** Normalized offline observations in Sample::LINKS order, never raw provider payloads. */
    public function linkReport(int $id,array $observations):array {
        if($id<60||$id>70)throw new \InvalidArgumentException('link report');
        $seen=[];$statuses=[];
        $rows=[];$note='';$live=[];$old=[];$domains=[];$pages=[];$anchors=[];
        foreach($observations as [$src,$path,$anchor,$start,$end,$http,$rel,$topic]){
            $url='https://'.$this->host.$path;
            $key=$src.' → '.$url;
            if($start<=14&&$end>=14)$old[$key]=true;
            if($start>28||$end<28)continue;
            if(array_key_exists($url,$statuses)&&$statuses[$url]!==$http){
                throw new \InvalidArgumentException('inconsistent destination status');
            }
            $statuses[$url]=$http;
            if($id===67&&!isset($live[$key])&&in_array($http,[404,410],true))$rows[]=[$src,$url,$http];
            $live[$key]=true;
            // Snapshots count URL pairs. Anchor/rel distributions count distinct placements.
            $placement=serialize([$src,$url,$anchor,$rel]);
            if(isset($seen[$placement]))continue;
            $seen[$placement]=true;
            $domain=strtolower(explode('/',$src)[0]);
            $domains[]=$domain;$anchors[]=mb_strtolower(trim($anchor));
            $pages[$url]??=[];
            if($rel==='follow'&&$http===200)$pages[$url][$domain]=true;
            if($id===60)$rows[]=[$src,$url,$rel];
            if($id===64&&preg_match('/buy cheap links/i',$anchor))$rows[]=[$src,$anchor,$rel];
        }
        $head=['URL →','URL','rel'];
        switch($id){
            case 61:
                $head=['Δ','URL → URL'];
                foreach(array_diff_key($live,$old) as $k=>$_)$rows[]=['+',$k];
                foreach(array_diff_key($old,$live) as $k=>$_)$rows[]=['−',$k];
                $note='14.11 → 28.11';
                break;
            case 62:case 63:
                $head=[$id===62?'Домен|Домен|Domain':'Анкор|Анкор|Anchor','Σ','%'];
                foreach(array_count_values($id===62?$domains:$anchors) as $name=>$n)$rows[]=[$name,$n,round(100*$n/count($seen),1)];
                break;
            case 64:$head=['URL','Анкор|Анкор|Anchor','rel'];break;
            case 65:case 66:
                $head=['Домен|Домен|Domain','Тема|Тема|Topic',$this->competitor];
                foreach(Sample::DONORS[$this->rival] as $domain=>$topic){
                    if(in_array($domain,$domains,true)||($id===66&&!in_array($topic,array_column(Sample::TERMS,1),true)))continue;
                    $rows[]=[$domain,$topic,'✓'];
                }
                break;
            case 67:$head[2]='HTTP';break;
            case 68:
                $head=['14.11','28.11','Δ','Δ / 14d (%)'];
                $delta=count($live)-count($old);
                $rows[]=[count($old),count($live),$delta,$old?round(100*$delta/count($old),1):'—'];
                break;
            case 69:case 70:
                $head=['URL','N','AIVisiory / 100'];
                $note='N = '. $this->t('уникальные домены|унікальні домени|unique domains').' · follow + HTTP 200 · 100 × N / (N + 10)';
                if($id===69&&$pages)$pages=[$this->host=>array_replace(...array_values($pages))];
                foreach($pages as $url=>$donors){
                    $n=count($donors);$rows[]=[$url,$n,round(100*$n/($n+10),1)];
                }
        }
        return [$head,$rows,$note];
    }
}
