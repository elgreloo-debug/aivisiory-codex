<?php
declare(strict_types=1);
namespace AIVisiory\Google;

require_once __DIR__.'/GoogleOAuth.php';
require_once __DIR__.'/GoogleConnections.php';

/** Discovery is personal. Only a selected resource may be shared with a project. */
final class GoogleAnalyticsService
{
    public function __construct(
        private readonly \PDO $db,
        private readonly int $tenant,
        private readonly int $user,
        private readonly int $project,
        private readonly int $connection
    ) {}

    public static function discover(string $token):array
    {
        $read=static fn(string $url):array=>GoogleOAuth::request($url,null,$token);
        return ['GSC'=>self::sites($read('https://www.googleapis.com/webmasters/v3/sites')),
                'GA4'=>self::properties($read)];
    }

    public function getSearchConsoleSites(): array
    {
        return self::sites($this->get('GSC','https://www.googleapis.com/webmasters/v3/sites'));
    }

    public function getGa4Properties(): array
    {
        return self::properties(fn(string $url):array=>$this->get('GA4',$url));
    }

    public function resources(string $source): array
    {
        return match ($source) {
            'GSC'=>$this->getSearchConsoleSites(),
            'GA4'=>$this->getGa4Properties(),
            default=>throw new \InvalidArgumentException('INVALID_RESOURCE_TYPE'),
        };
    }

    private function get(string $source,string $url): array
    {
        $args=[$this->db,$this->tenant,$this->user,$this->project,$this->connection,$source];
        GoogleConnections::assertCurrent(...$args);
        $token=GoogleConnections::accessToken(...$args);
        $data=GoogleOAuth::request($url,null,$token);
        GoogleConnections::assertCurrent(...$args);
        if (array_key_exists('error',$data)) throw new \UnexpectedValueException('GOOGLE_RESPONSE_INVALID');
        return $data;
    }

    private static function entries(array $data,string $key): array
    {
        if (!array_key_exists($key,$data)) return [];
        if (!is_array($data[$key]) || !array_is_list($data[$key])) throw new \UnexpectedValueException('GOOGLE_RESPONSE_INVALID');
        foreach ($data[$key] as $item) {
            if (!is_array($item)) throw new \UnexpectedValueException('GOOGLE_RESPONSE_INVALID');
        }
        return $data[$key];
    }

    private static function sites(array $data): array
    {
        $out=[];
        foreach (self::entries($data,'siteEntry') as $site) {
            if (!in_array($site['permissionLevel']??null,['siteOwner','siteFullUser','siteRestrictedUser'],true)) continue;
            $id=$site['siteUrl']??null;
            if (!is_string($id) || strlen($id)>512 || !preg_match('~^(?:sc-domain:[^/\s]+|https?://[^\s]+)$~D',$id)) continue;
            $out[$id]=['id'=>$id,'name'=>$id,'siteUrl'=>$id,'permissionLevel'=>$site['permissionLevel']];
        }
        return array_values($out);
    }

    private static function properties(callable $read): array
    {
        $base='https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200';
        $out=$seen=[];
        $next='';
        for ($page=0;$page<20;$page++) {
            $data=$read($base.($next===''?'':'&pageToken='.rawurlencode($next)));
            foreach (self::entries($data,'accountSummaries') as $account) {
                foreach (self::entries($account,'propertySummaries') as $property) {
                    $id=$property['property']??null;
                    if (!is_string($id) || !preg_match('~^properties/[1-9][0-9]*$~D',$id) || strlen($id)>512) continue;
                    $label=$property['displayName']??null;
                    $out[$id]=['id'=>$id,'property'=>$id,'displayName'=>is_string($label)?$label:$id,'name'=>is_string($label)&&trim($label)!==''?$label.' ('.$id.')':$id];
                }
            }
            $next=array_key_exists('nextPageToken',$data)?$data['nextPageToken']:'';
            if ($next==='') return array_values($out);
            if (!is_string($next) || isset($seen[$next]) || trim($next)==='') break;
            $seen[$next]=true;
        }
        throw new \RuntimeException('GA4_RESOURCE_LIST_INCOMPLETE');
    }
}
