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
        $fields=match($route){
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
        $counts=['items'=>count($items)];
        foreach ($fields as $field) {
            $counts[$field]=count(array_filter($items,static fn(array $item)=>match($route){
                'organic'=>($item['type']??null)===$field,
                'links'=>($item[$field]??null)===true,
                default=>isset($item[$field]),
            }));
        }
        return $counts;
    }

    public static function display(int $id,callable $t):void
    {
        $file=getenv('AIVISIORY_SANDBOX_SUMMARY');
        if ($id>80 || !$file || !is_file($file) || !is_readable($file) || filesize($file)>65536) return;
        $info=json_decode((string)file_get_contents($file),true,10);
        if (!is_array($info['services'][$id]??null) || !is_int($info['timestamp']??null)) return;
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        echo '<details class="about"><summary>DataForSEO Sandbox · ',gmdate('Y-m-d H:i',$info['timestamp']),' UTC</summary><p>',
            $t('Тест API на отдельной выборке. Числа показывают количество строк с признаком. Фильтры проекта здесь не действуют.|Перевірка API на окремій вибірці. Числа показують кількість рядків з ознакою. Фільтри проєкту тут не діють.|Separate API sample. Counts show rows with each field or feature. Project filters do not apply.'),'</p>';
        foreach ($info['services'][$id] as $route) {
            if (!is_string($route) || !isset(self::ROUTES[$route]) || !is_array($info['counts'][$route]??null)) continue;
            echo '<p><b>',$e($route),'</b>';
            foreach ($info['counts'][$route] as $key=>$v) if (is_int($v)) echo ' · ',$e($key),' ',$v;
            echo '</p>';
        }
        echo '</details>';
    }
}
