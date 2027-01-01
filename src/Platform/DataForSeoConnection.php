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

    public static function credentialsConfigured(): bool
    {
        return self::configurationStatus()==='CONFIGURED_FORMAT_VALID';
    }

    /** Validate the same inputs as exchange(), without sending a request or returning credentials. */
    public static function configurationStatus(): string
    {
        try {
            self::credentials();
            return 'CONFIGURED_FORMAT_VALID';
        } catch (\RuntimeException $e) {
            $hasFile=(string)getenv('DATAFORSEO_CREDENTIALS_FILE')!=='';
            return match ($e->getMessage()) {
                'INVALID_CREDENTIALS_CONFIG' => $hasFile ? 'DATAFORSEO_AMBIGUOUS' : 'DATAFORSEO_INVALID_FORMAT',
                'INVALID_CREDENTIALS_FILE' => 'DATAFORSEO_INVALID_FORMAT',
                'PRIVATE_CREDENTIALS_REQUIRED' => $hasFile ? 'DATAFORSEO_FILE_UNSAFE' : 'DATAFORSEO_NOT_CONFIGURED',
                default => 'DATAFORSEO_CHECK_FAILED',
            };
        }
    }

    private static function credentials():array
    {
        $file = getenv('DATAFORSEO_CREDENTIALS_FILE');
        // Operator-only alternative for isolated CLI tests without a persistent secret file.
        if(PHP_SAPI==='cli' && getenv('AIVISIORY_ENV')==='test' && getenv('AIVISIORY_DISPOSABLE_DB')==='YES'){
            $login=(string)getenv('DATAFORSEO_LOGIN');
            $password=(string)getenv('DATAFORSEO_PASSWORD');
            if($login!=='' || $password!==''){
                if((string)$file!=='' || !filter_var($login,FILTER_VALIDATE_EMAIL) || str_contains($login,':')
                    || trim($password)==='' || strlen($password)>1024 || strpbrk($password,"\r\n")!==false)
                    throw new \RuntimeException('INVALID_CREDENTIALS_CONFIG');
                return [$login,$password];
            }
        }
        $public=realpath(__DIR__.'/../../public');
        if (!$file || !str_starts_with($file,'/') || is_link($file)
            || ($public && str_starts_with((string)realpath($file),$public.'/'))
            || !is_file($file) || !is_readable($file) || (fileperms($file) & 0077)
            || filesize($file) > 4096) {
            throw new \RuntimeException('PRIVATE_CREDENTIALS_REQUIRED');
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if (!$lines || count($lines)!==2 || !filter_var($lines[0], FILTER_VALIDATE_EMAIL)
            || str_contains($lines[0], ':') || trim($lines[1])==='') {
            throw new \RuntimeException('INVALID_CREDENTIALS_FILE');
        }
        return $lines;
    }

    private static function exchange(string $url,?array $body): array
    {
        $lines=self::credentials();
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
        return SandboxFeed::collect(self::exchange(...));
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
        // Account lists the base rate. The default Live first SERP costs twice that.
        require_once __DIR__.'/../Research/GoogleSerp.php';
        $effective=2*$rates['priority_normal'][0]['cost'];
        if($effective!==\AIVisiory\Research\GoogleSerp::LIVE_USD)throw new \RuntimeException('PRICE_REVIEW_REQUIRED');
        return $effective;
    }

    public static function collectSerp(\PDO $db,int $tenant,int $user,int $project,string $host,string $keyword,string $market='US/en'):array
    {
        require_once __DIR__.'/../Research/GoogleSerp.php';
        $scope=\AIVisiory\Research\GoogleSerp::approvalScope($tenant,$user,$project,$host,$keyword,$market);
        if (PHP_SAPI!=='cli' || !hash_equals(hash('sha256',$scope),(string)getenv('DATAFORSEO_APPROVED_SHA256'))) {
            throw new \RuntimeException('APPROVAL_REQUIRED');
        }
        return \AIVisiory\Research\GoogleSerp::collect($db,$tenant,$user,$project,$host,$keyword,
            static fn(array $task):array=>self::exchange(self::API.'serp/google/organic/live/advanced',[$task]),
            static fn():float=>self::quote(),$market);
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
