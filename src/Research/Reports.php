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
    private array $topTen=[];

    /** Keep one best result per host regardless of URL count or row order. */
    public static function bestRanks(array $items):array {
        $ranks=[];
        foreach($items as $item){
            $domain=$item['domain']??null;
            $rank=$item['position']??null;
            if(!is_string($domain)||!is_int($rank)||$rank<1||$rank>100)continue;
            $domain=strtolower(rtrim($domain,'.'));
            if(!str_contains($domain,'.')||!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))continue;
            $ranks[$domain]=min($ranks[$domain]??100,$rank);
        }
        return $ranks;
    }

    public readonly string $host;
    public function __construct(string $host,public readonly int $market,public readonly int $device,
        public readonly int $q,public readonly int $rival,public readonly int $depth,public readonly string $lang){
        $this->host=$host=strtolower(rtrim($host,'.'));
        if(!isset(Sample::TERMS[$q],Sample::RIVALS[$rival],Sample::MARKETS[$market],Sample::DEVICES[$device])
            ||!in_array($depth,[10,20,100],true)||!in_array($lang,['en','ru','uk'],true)
            ||!str_contains($host,'.')||in_array($host,Sample::RIVALS,true)||!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME))
            throw new \InvalidArgumentException('Invalid scope');
        $this->competitor=Sample::RIVALS[$rival];
        $this->sites=[$host,...Sample::RIVALS];
        $this->ideas=Sample::ideas($market);
        foreach($this->ideas as $i=>$idea){
            $places=self::bestRanks(Sample::serp($host,$i,$market,$device,6));
            $this->topTen[$i]=array_filter($places,static fn($rank)=>$rank<=10);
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
        $model='Σ round(volume × 0.30 / rank)';
        if($id>=81)return Advice::build($this,$id);
        if($id>=60 && $id<=70)return $this->linkReport($id,Sample::LINKS);
        switch($id){
            case 44:case 57:
                $sites=$id===44?[$host]:$this->sites;
                $head=$id===44?[$date,$pos,'Δ']:[$date,...$sites,...array_map(static fn($site)=>'Δ '.$site,$sites)];
                $previous=[];
                for($day=0;$day<7;$day++){
                    $positions=self::bestRanks(Sample::serp($host,$q,$this->market,$this->device,$day));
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
                    foreach([0,1] as $d)$row[]=self::bestRanks(Sample::serp($host,$q,$m,$d,6))[$host];
                    $rows[]=$row;
                }
                break;
            case 46:
                $head=[$pos,'URL'];
                foreach(Sample::serp($host,$q,$this->market,$this->device,6,$this->depth) as $r)$rows[]=[$r['position'],$r['url']];
                break;
            case 47:
                $head=['Домен|Домен|Domain','TOP 10 ∩ TOP 10','%','Общие запросы|Спільні запити|Shared queries'];
                $shared=$own=[];
                foreach($this->topTen as $i=>$sites){
                    if(!isset($sites[$host]))continue;
                    $keyword=$a[$i]['keyword'];
                    $own[$keyword]=true;
                    foreach($sites as $site=>$_)if($site!==$host)$shared[$site][$keyword]=true;
                }
                uksort($shared,static fn($x,$y)=>count($shared[$y])<=>count($shared[$x])?:strcmp($x,$y));
                foreach($shared as $site=>$terms)
                    $rows[]=[$site,count($terms),round(100*count($terms)/count($own),1),implode(', ',array_keys($terms))];
                $note=Sample::MARKETS[$this->market].' · '.Sample::DEVICES[$this->device].' · '.
                    $this->t('Запросы проекта в TOP 10|Запити проєкту в TOP 10|Project queries in TOP 10').' '.count($own).'/'.count($a);
                break;
            case 48:case 49:case 58:case 59:
                return $this->trafficReport($id);
            case 50:case 51:
                $head=[$term,$c,$host,$monthly];
                if($id===50)$head[]='Преимущество проекта|Перевага проєкту|Project lead';
                $measured=static fn($rank)=>is_int($rank)&&$rank>=1&&$rank<=100;
                foreach(($id===51?$this->gaps():$a) as $i=>$_){
                    $other=$this->ranks[$c][$i]??null;
                    $own=$this->ranks[$host][$i]??null;
                    $volume=$a[$i]['search_volume']??null;
                    $row=[$a[$i]['keyword'],$measured($other)?$other:'—',$measured($own)?$own:'—',is_int($volume)&&$volume>=0?$volume:'—'];
                    if($id===50)$row[]=$measured($other)&&$measured($own)?$other-$own:'—';
                    $rows[]=$row;
                }
                $note=Sample::MARKETS[$this->market].' · '.Sample::DEVICES[$this->device].' · 2026-11-28';
                if($id===50)$note.=' · '.$this->t('Положительная разница означает, что проект выше.|Додатна різниця означає, що проєкт вище.|Positive means the project ranks higher.');
                break;
            case 52:
                $head=[$term,'Группа|Група|Group',$monthly,'Исходная фраза|Вихідна фраза|Seed keyword'];
                $seeds=array_combine(['city','safety','repair'],Sample::IDEA_INPUT['keywords']);
                foreach($a as $i=>$r){
                    $group=Sample::TERMS[$i][1];
                    $rows[]=[$r['keyword'],$group,$r['search_volume']??'—',$seeds[$group]];
                }
                $note=Sample::MARKETS[$this->market].' · '.$this->t('Группы заданы в демокаталоге.|Групи задані в демокаталозі.|Groups come from the demo catalog.');
                break;
            case 53:
                $head=[$term,$monthly,'Город|Місто|City','Последний месяц ряда|Останній місяць ряду|Latest month in series'];
                foreach($a as $r){
                    $months=MonthlyDemand::rows($r['trend']??[]);
                    $rows[]=[$r['keyword'],$r['search_volume']??'—',Sample::MARKETS[$this->market],$months?end($months)[0]:'—'];
                }
                break;
            case 54:
                $head=[$term,'KD / 100'];
                foreach(Sample::difficulty() as $keyword=>$difficulty)$rows[]=[$keyword,$difficulty??'—'];
                $note='DataForSEO Labs · United States · English · '.$this->t('Сложность в органическом поиске|Складність в органічному пошуку|Organic keyword difficulty');
                break;
            case 55:case 72:
                $head=$id===55?[$term,'CPC · USD']:[$term,$est,'CPC · USD','USD ≈',$monthly,$pos];
                $sumCents=$measured=0;
                foreach($a as $i=>$r){
                    $price=$r['cpc_usd']??null;
                    $known=(is_int($price)||is_float($price))&&is_finite($price)&&$price>=0;
                    if($id===55){
                        $rows[]=[$r['keyword'],$known?$price:'—'];
                        continue;
                    }
                    $volume=$r['search_volume']??null;
                    $rank=$this->ranks[$host][$i]??null;
                    $hasVolume=is_int($volume)&&$volume>=0;
                    $hasRank=is_int($rank)&&$rank>=1&&$rank<=100;
                    $clicks=$hasVolume&&$hasRank?self::estimate($volume,$rank):null;
                    $cost='—';
                    if($clicks!==null&&$known){
                        $cents=round($price*$clicks*100);
                        if(is_finite($cents)&&$cents<PHP_INT_MAX-$sumCents){
                            $sumCents+=(int)$cents;
                            $cost=number_format($cents/100,2,'.','');
                            ++$measured;
                        }
                    }
                    $rows[]=[$r['keyword'],$clicks??'—',$known?$price:'—',$cost,$hasVolume?$volume:'—',$hasRank?$rank:'—'];
                }
                $note='CPC · United States · USD';
                if($id===72)$note.=' · '.Sample::MARKETS[$this->market].' · '.Sample::DEVICES[$this->device].' · '.$model.
                    ' · '.$this->t('Запросы с оценкой|Запити з оцінкою|Priced queries').' '.$measured.'/'.count($a).
                    ' · Σ clicks × CPC ≈ '.($measured?'$'.number_format($sumCents/100,2,'.',''):'—');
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
            [$sourceHost,$sourcePath]=array_pad(explode('/',$src,2),2,'');
            $domain=strtolower(rtrim($sourceHost,'.'));
            if(!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
                ||!str_contains($domain,'.')||!str_starts_with($path,'/')||str_starts_with($path,'//'))
                throw new \InvalidArgumentException('invalid normalized link');
            $src=$domain.'/'.$sourcePath;
            $url='https://'.$this->host.$path;
            $key=$src.' → '.$url;
            if($start<=14&&$end>=14)$old[$key]=true;
            if($start>28||$end<28)continue;
            if(array_key_exists($url,$statuses)&&$statuses[$url]!==$http){
                throw new \InvalidArgumentException('inconsistent destination status');
            }
            $statuses[$url]=$http;
            if($id===67&&!isset($live[$key])&&in_array($http,[404,410],true)){
                $rows[]=[$src,$url,$http,$http===410
                    ?$this->t('Страница удалена. Попросите донора заменить или убрать ссылку.|Сторінку видалено. Попросіть донора замінити або прибрати посилання.|Page removed. Ask the source to update or remove the link.')
                    :$this->t('Страница не найдена. Проверьте адрес и наличие замены.|Сторінку не знайдено. Перевірте адресу та наявність заміни.|Page not found. Check the URL and look for a replacement.')];
            }
            $live[$key]=true;
            // Snapshots count URL pairs. Anchor/rel distributions count distinct placements.
            $anchor=trim(preg_replace('/\s+/u',' ',$anchor));
            $placement=serialize([$src,$url,$anchor,$rel]);
            if(isset($seen[$placement]))continue;
            $seen[$placement]=true;
            $domains[]=$domain;$anchors[]=mb_strtolower($anchor);
            $pages[$url]??=[];
            if($rel==='follow'&&$http===200)$pages[$url][$domain]=true;
            if($id===60)$rows[]=[$src,$url,$rel,$anchor,$http??'—'];
            if($id===64&&preg_match('/\bbuy cheap links\b/iu',$anchor)){
                $reason=$this->t('Анкор предлагает покупку ссылок|Анкор пропонує купівлю посилань|Anchor offers links for sale');
                $action=$rel==='sponsored'
                    ?$this->t('Маркировка уже есть. Проверьте контекст.|Маркування вже є. Перевірте контекст.|Already marked. Check the context.')
                    :$this->t('Уточните, оплачено ли размещение. Если да, проверьте rel=sponsored.|З’ясуйте, чи сплачено розміщення. Якщо так, перевірте rel=sponsored.|Check for payment. For paid placements verify rel=sponsored.');
                $rows[]=[$src,$anchor,$rel,$url,$reason,$action];
            }
        }
        $head=['URL →','URL','rel','Анкор|Анкор|Anchor','HTTP'];
        if(in_array($id,[60,62,63,64,65,66,67],true))$note='2026-11-28';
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
            case 64:
                $head=['URL →','Анкор|Анкор|Anchor','rel','URL','Причина|Причина|Reason','Действие|Дія|Action'];
                $note.=' · '.$this->t('Проверьте вручную. Ссылки автоматически не отклоняются.|Перевірте вручну. Посилання автоматично не відхиляються.|Review manually. No automatic disavow.');
                break;
            case 65:case 66:
                $head=['Домен|Домен|Domain','Тема|Тема|Topic',$this->competitor];
                if($id===66)$head[]='Похожие страницы|Схожі сторінки|Related pages';
                foreach(Sample::DONORS[$this->rival] as $domain=>$topic){
                    if(in_array($domain,$domains,true)||($id===66&&!in_array($topic,array_column(Sample::TERMS,1),true)))continue;
                    $row=[$domain,$topic,'✓'];
                    if($id===66){
                        $paths=[];
                        foreach(Sample::TERMS as $index=>$term)
                            if($term[1]===$topic)$paths[]='https://'.$this->host.Sample::PATHS[$index];
                        $row[]=implode(', ',array_unique($paths));
                    }
                    $rows[]=$row;
                }
                break;
            case 67:$head=['URL →','URL','HTTP','Что проверить|Що перевірити|What to check'];break;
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
