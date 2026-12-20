<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
use AIVisiory\Research\SandboxFeed;

require_once __DIR__.'/DataForSeoAdapter.php';

/** Free diagnostics. The separate CLI-only collector requires a scoped approval. */
final class DataForSeoConnection
{
    private const API = 'https://api.dataforseo.com/v3/';

    public static function request(string $operation): array
    {
        return match ($operation) {
            'account' => [self::API.'appendix/user_data', null],
            'languages' => [self::API.'serp/google/languages', null],
            'locations-us' => [self::API.'serp/google/locations/US', null],
            'sandbox-serp' => [
                'https://sandbox.dataforseo.com/v3/serp/google/organic/live/advanced',
                DataForSeoAdapter::prepare('organic_serp', [
                    'keyword'=>'seo', 'location_name'=>'United States',
                    'language_name'=>'English', 'depth'=>10,
                ])['body'],
            ],
            default => throw new \InvalidArgumentException('UNKNOWN_ROUTE'),
        };
    }

    public static function fetch(string $operation): array
    {
        [$url, $body] = self::request($operation);
        $data = self::exchange($url,$body);
        $result = self::validate($data);

        return $operation==='account' ? ['connected'=>true] : $result;
    }

    private static function exchange(string $url,?array $body): array
    {
        $file = getenv('DATAFORSEO_CREDENTIALS_FILE');
        if (!$file || !is_file($file) || !is_readable($file) || (fileperms($file) & 0077)
            || filesize($file) > 4096) {
            throw new \RuntimeException('PRIVATE_CREDENTIALS_REQUIRED');
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if (!$lines || count($lines)!==2 || !filter_var($lines[0], FILTER_VALIDATE_EMAIL)
            || str_contains($lines[0], ':') || trim($lines[1])==='') {
            throw new \RuntimeException('INVALID_CREDENTIALS_FILE');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>($body===null?25:65),
            CURLOPT_HTTPAUTH=>CURLAUTH_BASIC, CURLOPT_USERPWD=>implode(':', $lines),
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
            CURLOPT_MAXFILESIZE=>24*1024*1024,
        ]);
        if ($body!==null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        $raw = curl_exec($ch);
        if (!is_string($raw)) throw new \RuntimeException('TRANSPORT_ERROR');
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($http!==200) throw new \RuntimeException('HTTP_'.$http);
        $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if ($url===self::API.'appendix/user_data' && ($data['tasks'][0]['result'][0]['login']??null)!==$lines[0]) {
            throw new \RuntimeException('ACCOUNT_MISMATCH');
        }
        return $data;
    }

    public static function sandboxSummary():array
    {
        if (PHP_SAPI!=='cli') throw new \RuntimeException('CLI_ONLY');
        require_once __DIR__.'/../Research/SandboxFeed.php';
        $base='https://sandbox.dataforseo.com/v3/';
        $summary=['timestamp'=>time(),'services'=>[],'counts'=>[]];
        foreach (SandboxFeed::plans() as $name=>$plan) {
            $data=self::exchange($base.SandboxFeed::ROUTES[$name],$plan['body']);
            if ($name==='reviews') {
                $id=SandboxFeed::task($data,20100)['id']??'';
                if (!preg_match('/^[a-f0-9-]{36}$/D',$id)) throw new \RuntimeException('INVALID_TASK_ID');
                $data=self::exchange($base.'business_data/google/reviews/task_get/'.$id,null);
            }
            $summary['counts'][$name]=SandboxFeed::metrics($name,$data);
            foreach ($plan['services'] as $service=>$_) $summary['services'][$service][]=$name;
        }
        return $summary;
    }

    public static function quote(): float
    {
        $account=self::validate(self::exchange(self::API.'appendix/user_data',null))[0];
        $rates=$account['price']['serp']['live']['advanced']??[];
        foreach (['priority_low','priority_normal','priority_high'] as $key) {
            $rate=$rates[$key]??[];
            if (count($rate)!==1 || ($rate[0]['cost_type']??null)!=='per_request' || ($rate[0]['cost']??null)!==0.002) {
                throw new \RuntimeException('PRICE_REVIEW_REQUIRED');
            }
        }
        return 0.002;
    }

    public static function collectSerp(\PDO $db,int $tenant,int $user,int $project,string $host,string $keyword):array
    {
        require_once __DIR__.'/../Research/GoogleSerp.php';
        $scope=json_encode([$tenant,$user,$project,$host,$keyword,'US/en/desktop/10',gmdate('Y-m-d'),'0.002'],JSON_THROW_ON_ERROR);
        if (PHP_SAPI!=='cli' || !hash_equals(hash('sha256',$scope),(string)getenv('DATAFORSEO_APPROVED_SHA256'))) {
            throw new \RuntimeException('APPROVAL_REQUIRED');
        }
        self::quote();
        return \AIVisiory\Research\GoogleSerp::collect($db,$tenant,$user,$project,$host,$keyword,
            static fn(array $task):array=>self::exchange(self::API.'serp/google/organic/live/advanced',[$task]));
    }

    public static function validate(array $data): array
    {
        $tasks = $data['tasks']??null;
        if (!is_array($tasks) || array_keys($tasks)!==[0] || !is_array($tasks[0])
            || ($data['tasks_error']??null)!==0) throw new \RuntimeException('INVALID_TASKS');
        foreach ([$data, $tasks[0]] as $level) {
            if (($level['status_code']??null)!==20000) throw new \RuntimeException('PROVIDER_ERROR');
            if (!in_array($level['cost']??null, [0,0.0], true)) throw new \RuntimeException('INVALID_COST');
        }
        $rows = $tasks[0]['result']??null;
        if (!is_array($rows) || !array_is_list($rows) || !$rows || !is_array($rows[0])) {
            throw new \RuntimeException('EMPTY_RESULT');
        }
        return $rows;
    }
}
