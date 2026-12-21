<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/Reports.php';
require_once __DIR__.'/Requests.php';

final class SandboxFeed
{
    // Only aggregate counts leave the CLI. Provider demo examples can be unrelated.
    public const ROUTES=[
        'organic'=>'serp/google/organic/live/advanced',
        'volume'=>'keywords_data/google_ads/search_volume/live',
        'ideas'=>'dataforseo_labs/google/keyword_ideas/live',
        'difficulty'=>'dataforseo_labs/google/bulk_keyword_difficulty/live',
        'links'=>'backlinks/backlinks/live',
        'history'=>'backlinks/history/live',
        'content'=>'content_analysis/search/live',
        'maps'=>'serp/google/maps/live/advanced',
        'grid'=>'serp/google/maps/live/advanced',
        'reviews'=>'business_data/google/reviews/task_post',
    ];

    public static function plans():array
    {
        $catalog=json_decode(file_get_contents(__DIR__.'/../../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
        $sample=new Reports('demo.example',0,0,0,0,10,'en');
        $routes=[];
        foreach (range(44,80) as $id) {
            foreach (Requests::plan($sample,$id,$catalog) as $plan) {
                $route=array_search(substr($plan['url'],strlen('https://api.dataforseo.com/v3/')),self::ROUTES,true);
                if (!$route) throw new \UnexpectedValueException('UNSUPPORTED_ROUTE');
                if ($route==='maps' && isset($plan['body'][0]['location_coordinate'])) $route='grid';
                $routes[$route]??=['body'=>$plan['body'],'services'=>[]];
                $routes[$route]['services'][$id]=true;
            }
        }
        return $routes;
    }

    /** CLI transport is supplied by DataForSeoConnection. Tests supply offline envelopes. */
    public static function collect(callable $exchange):array
    {
        $base='https://sandbox.dataforseo.com/v3/';
        $summary=['version'=>2,'timestamp'=>time(),'services'=>[],'counts'=>[]];
        foreach (self::plans() as $name=>$plan) {
            $data=$exchange($base.self::ROUTES[$name],$plan['body']);
            if ($name==='reviews') {
                $id=self::task($data,20100)['id']??'';
                if (!is_string($id)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id))
                    throw new \UnexpectedValueException('INVALID_TASK_ID');
                $data=$exchange($base.'business_data/google/reviews/task_get/'.$id,null);
                if ((self::task($data)['id']??null)!==$id)
                    throw new \UnexpectedValueException('REVIEW_TASK_MISMATCH');
            }
            $summary['counts'][$name]=self::metrics($name,$data);
            foreach ($plan['services'] as $service=>$_) $summary['services'][$service][]=$name;
        }
        return $summary;
    }

    public static function task(array $response,int $expected=20000):array
    {
        $tasks=$response['tasks']??null;
        if (!is_array($tasks)||!array_is_list($tasks)||count($tasks)!==1||!is_array($tasks[0])
            ||(array_key_exists('tasks_count',$response)&&$response['tasks_count']!==1)) {
            throw new \UnexpectedValueException('SANDBOX_TASK_FAILED');
        }
        $task=$tasks[0];
        if (($response['status_code']??null)!==20000 || ($response['tasks_error']??null)!==0
            || ($task['status_code']??null)!==$expected
            || !in_array($response['cost']??null,[0,0.0],true) || !in_array($task['cost']??null,[0,0.0],true)) {
            throw new \UnexpectedValueException('SANDBOX_TASK_FAILED');
        }
        return $task;
    }

    public static function metrics(string $route,array $data):array
    {
        if (!isset(self::ROUTES[$route])) throw new \UnexpectedValueException('UNSUPPORTED_ROUTE');
        $task=self::task($data);
        $result=$task['result']??null;
        if (!is_array($result)||!array_is_list($result)
            ||(array_key_exists('result_count',$task)&&$task['result_count']!==count($result))) {
            throw new \UnexpectedValueException('INVALID_SANDBOX_RESULT');
        }
        // Google Ads returns one result per keyword. Other routes return one container.
        if ($route==='volume') {
            $items=$result;
        } else {
            if (count($result)!==1||!is_array($result[0])) throw new \UnexpectedValueException('INVALID_SANDBOX_RESULT');
            $items=$result[0]['items']??null;
            if (!is_array($items)||!array_is_list($items)
                ||(array_key_exists('items_count',$result[0])&&$result[0]['items_count']!==count($items))) {
                throw new \UnexpectedValueException('INVALID_SANDBOX_ROWS');
            }
        }
        foreach ($items as $row) {
            if (!is_array($row)||array_is_list($row)) throw new \UnexpectedValueException('INVALID_SANDBOX_ROW');
        }
        $fields=self::fields($route);
        $known=array_flip($route==='organic'?['type']:$fields);
        foreach ($items as $item) {
            // An explicit null is a missing measurement. A wholly different row
            // schema must never be advertised as a successful provider sample.
            if (!array_intersect_key($item,$known))
                throw new \UnexpectedValueException('UNRECOGNIZED_SANDBOX_ROW');
            self::validateRow($route,$fields,$item);
        }
        $counts=['items'=>count($items)];
        foreach ($fields as $field) {
            $counts[$field]=count(array_filter($items,static fn(array $item)=>match($route){
                'organic'=>($item['type']??null)===$field,
                'links'=>($item[$field]??null)===true,
                default=>self::measured($field,$item),
            }));
            if ($route==='links') {
                $counts[$field.'_known']=count(array_filter($items,static fn(array $item)=>isset($item[$field])));
            }
        }
        return $counts;
    }

    private static function measured(string $field,array $item):bool
    {
        if ($field==='rating') return isset($item['rating']['value']);
        if ($field==='monthly_searches') {
            foreach ($item[$field]??[] as $month) {
                if (isset($month['search_volume'])) return true;
            }
            return false;
        }
        if ($field==='keyword_info') {
            $metrics=$item[$field]??[];
            return isset($metrics['cpc']) || isset($metrics['search_volume'])
                || self::measured('monthly_searches',$metrics);
        }
        return isset($item[$field]);
    }

    private static function fields(string $route):array
    {
        return match($route){
            'organic'=>['organic','paid','ai_overview','people_also_ask'],
            'links'=>['dofollow','is_new','is_lost','is_broken'],
            'volume'=>['search_volume','monthly_searches','cpc'],
            'ideas'=>['keyword','keyword_info'],
            'difficulty'=>['keyword_difficulty'],
            'history'=>['date','backlinks','new_backlinks','lost_backlinks'],
            'content'=>['domain','domain_rank'],
            'maps','grid'=>['title','rating'],
            'reviews'=>['rating'],
        };
    }

    private static function validateRow(string $route,array $fields,array $row):void
    {
        if ($route==='organic') $fields=['type'];
        $number=static fn($v)=>(is_int($v)||is_float($v))&&is_finite($v)&&$v>=0;
        foreach ($fields as $field) {
            if (!isset($row[$field])) {
                if ($field==='type') throw new \UnexpectedValueException('INVALID_SANDBOX_TYPE');
                continue;
            }
            $v=$row[$field];
            if ($field==='monthly_searches') { MonthlyDemand::ordered($v); continue; }
            if ($field==='keyword_info'&&is_array($v)) {
                $nested=self::fields('volume');
                if (!array_intersect_key($v,array_flip($nested)))
                    throw new \UnexpectedValueException('UNRECOGNIZED_KEYWORD_INFO');
                self::validateRow('volume',$nested,$v);
            }
            $ok=match($field) {
                'is_new','is_lost','is_broken','dofollow'=>is_bool($v),
                'search_volume','backlinks','lost_backlinks','new_backlinks'=>is_int($v)&&$v>=0,
                'keyword_difficulty'=>$number($v)&&$v<=100,
                'domain_rank','cpc'=>$number($v),
                'rating'=>is_array($v)&&array_key_exists('value',$v)
                    &&($v['value']===null||($number($v['value'])&&$v['value']<=5)),
                'keyword_info'=>is_array($v)&&!array_is_list($v),
                'date'=>is_string($v)&&preg_match('/^(\d{4})-(\d\d)-(\d\d)(?: (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d [+-](?:0\d|1[0-4]):[0-5]\d)?$/D',$v,$parts)
                    &&checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]),
                default=>is_string($v)&&trim($v)!=='',
            };
            if (!$ok) throw new \UnexpectedValueException('INVALID_SANDBOX_FIELD');
        }
    }

    private static function snapshot(int $id,string $file):?array
    {
        if (is_link($file)||!is_file($file)||!is_readable($file)) return null;
        $raw=@file_get_contents($file,false,null,0,65537);
        if ($raw===false||strlen($raw)>65536) return null;
        $info=json_decode($raw,true,10);
        if (!is_int($info['timestamp']??null)||$info['timestamp']<=0||$info['timestamp']>time()
            ||!is_array($info['counts']??null)||!is_array($info['services']??null)) return null;
        if (array_key_exists('version',$info)&&$info['version']!==2) return null;
        $expected=[];
        foreach (self::plans() as $route=>$plan) {
            if (!isset($plan['services'][$id])) continue;
            $expected[]=$route;
            $counts=$info['counts'][$route]??null;
            if (!is_array($counts)||!is_int($counts['items']??null)||$counts['items']<0) return null;
            $size=count(self::fields($route));
            $withKnown=$route==='links'&&(isset($info['version'])||count($counts)>$size+1);
            if (count($counts)!==1+$size*($withKnown?2:1)) return null;
            $classified=0;
            foreach (self::fields($route) as $field) {
                $n=$counts[$field]??null;
                if (!is_int($n)||$n<0||$n>$counts['items']) return null;
                if ($route==='organic') $classified+=$n;
                if ($withKnown) {
                    $known=$counts[$field.'_known']??null;
                    if (!is_int($known)||$known<$n||$known>$counts['items']) return null;
                }
            }
            if ($classified>$counts['items']) return null;
        }
        return $expected&&($info['services'][$id]??null)===$expected?$info:null;
    }

    public static function display(int $id,callable $t):void
    {
        $file=getenv('AIVISIORY_SANDBOX_SUMMARY');
        if ($id<44||$id>80||!$file) return;
        $info=self::snapshot($id,$file);
        if (!$info) return;
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        echo '<details class="about"><summary>DataForSEO Sandbox · ',gmdate('Y-m-d H:i',$info['timestamp']),' UTC</summary><p>',
            $t('Тест API на отдельной выборке. Числа показывают количество строк с признаком. Фильтры проекта здесь не действуют.|Перевірка API на окремій вибірці. Числа показують кількість рядків з ознакою. Фільтри проєкту тут не діють.|Separate API sample. Counts show rows with each field or feature. Project filters do not apply.'),'</p>';
        foreach ($info['services'][$id] as $route) {
            echo '<p><b>',$e($route),'</b>';
            $counts=$info['counts'][$route];
            echo ' · ',$t('Строк|Рядків|Rows'),' ',$counts['items'];
            foreach (self::fields($route) as $field) {
                $value=$counts[$field];
                echo ' · ',$e($field),' ';
                if ($route==='links') {
                    $known=$counts[$field.'_known']??null;
                    echo $t('да|так|yes'),' ',$value,', ',$t('нет|ні|no'),' ',
                        $known===null?'—':$known-$value,', ',$t('неизвестно|невідомо|unknown'),' ',
                        $known===null?'—':$counts['items']-$known;
                } else {
                    echo $value;
                }
            }
            if (!isset($info['version'])&&in_array($route,['ideas','volume'],true)) {
                echo ' · ',$t('Старая сводка учитывает наличие полей без проверки заполнения.|Старе зведення враховує наявність полів без перевірки заповнення.|Legacy counts reflect field presence only.');
            }
            echo '</p>';
        }
        echo '</details>';
    }
}
