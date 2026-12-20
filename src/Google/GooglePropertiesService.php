<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/GoogleAnalyticsService.php';
require_once __DIR__.'/ResourceChoice.php';

final class GooglePropertiesService
{
    public function __construct(private \PDO $db,private int $tenant,private int $project,private int $connection) {}

    private function client(int $userId): GoogleAnalyticsService
    {
        return new GoogleAnalyticsService($this->db,$this->tenant,$userId,$this->project,$this->connection);
    }

    public function getGscSites(int $userId): array
    {
        return $this->client($userId)->getSearchConsoleSites();
    }

    public function getGa4Properties(int $userId): array
    {
        return $this->client($userId)->getGa4Properties();
    }

    public function choices(array &$session,int $userId,string $hostname): array
    {
        $sites=$otherSites=[];
        foreach($this->getGscSites($userId) as $site){
            if(ResourceChoice::coversHost($site['id'],$hostname)) $sites[]=$site;
            else $otherSites[]=$site['name'];
        }
        $lists=['GSC'=>$sites,'GA4'=>$this->getGa4Properties($userId)];
        $result=[];
        foreach($lists as $source=>$items){
            $scope=[$this->tenant,$userId,$this->project,$this->connection,$source];
            $result[$source]=[$items,ResourceChoice::issue($session,$scope,$items,time())];
        }
        // Only the matching sites above are issued a session-bound choice.
        $result['GSC']['otherSites']=$otherSites;
        return $result;
    }
}
