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
        $sites=array_filter($this->getGscSites($userId),fn($s)=>ResourceChoice::coversHost($s['id'],$hostname));
        $lists=['GSC'=>array_values($sites),'GA4'=>$this->getGa4Properties($userId)];
        $result=[];
        foreach($lists as $source=>$items){
            $scope=[$this->tenant,$userId,$this->project,$this->connection,$source];
            $result[$source]=[$items,ResourceChoice::issue($session,$scope,$items,time())];
        }
        return $result;
    }
}
