<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Dashboard\ProjectCreator;
require_once __DIR__.'/../Dashboard/ProjectCreator.php';
require_once __DIR__.'/GoogleAnalyticsService.php';
require_once __DIR__.'/ResourceChoice.php';

final class GoogleProject
{
    public static function authorize(\PDO $db,int $tenant,int $user):void
    {
        LocalGoogleRead::assertEnabled();
        $q=$db->prepare("SELECT role FROM tenant_memberships WHERE tenant_id=? AND user_id=? AND revoked_at IS NULL");
        $q->execute([$tenant,$user]);
        if(!in_array($q->fetchColumn(),['owner','admin','member'],true)) throw new \RuntimeException('FORBIDDEN');
    }

    public static function stage(array &$session,int $tenant,int $user,array $tokens,array $account):void
    {
        GoogleOAuth::validateTokens($tokens,'BOTH');
        if(empty($tokens['refresh_token'])) throw new \RuntimeException('GOOGLE_REFRESH_MISSING');
        $session['google_new_project']=[
            'scope'=>[$tenant,$user], 'created'=>time(),
            'grant'=>GoogleOAuth::encrypt(json_encode([$tokens,$account],JSON_THROW_ON_ERROR)),
        ];
    }

    public static function grant(array &$session,int $tenant,int $user):array
    {
        $draft=$session['google_new_project']??null;
        if(($draft['scope']??null)!==[$tenant,$user] || time()-$draft['created']>=300){
            unset($session['google_new_project']);
            throw new \RuntimeException('RESOURCE_LIST_EXPIRED');
        }
        [$tokens,$account]=json_decode(GoogleOAuth::decrypt($draft['grant']),true,32,JSON_THROW_ON_ERROR);
        $tokens['expires_in']-=time()-$draft['created'];
        GoogleOAuth::validateTokens($tokens,'BOTH');
        return [$tokens,$account];
    }

    public static function hostname(string $site):string
    {
        $host=str_starts_with($site,'sc-domain:')?substr($site,10):(string)parse_url($site,PHP_URL_HOST);
        $host=ProjectCreator::normalizeHost($host);
        if(!ResourceChoice::coversHost($site,$host))throw new \InvalidArgumentException('INVALID_HOST');
        return $host;
    }

    public static function save(\PDO $db,array &$session,int $tenant,int $user,array $form):int
    {
        self::authorize($db,$tenant,$user);
        [$tokens,$account]=self::grant($session,$tenant,$user);
        $matches=$ids=[];
        foreach(['GSC','GA4'] as $type){
            $id=$form['resources'][$type]??null;
            if(!is_string($id))throw new \InvalidArgumentException('RESOURCE_REQUIRED');
            ResourceChoice::consume($session,[$tenant,$user,0,0,$type],$form['choices'][$type]??null,$id,time());
            $ids[$type]=$id;
        }
        // Verify the selected identifiers again before taking any database locks.
        foreach(GoogleAnalyticsService::discover($tokens['access_token']) as $type=>$items){
            foreach($items as $item)if($item['id']===$ids[$type])$matches[$type]=$item;
            if(!isset($matches[$type]))throw new \RuntimeException('RESOURCE_NOT_ACCESSIBLE');
        }
        $host=self::hostname($ids['GSC']);
        $db->beginTransaction();
        try{
            $member=$db->prepare("SELECT role FROM tenant_memberships WHERE tenant_id=? AND user_id=? AND revoked_at IS NULL FOR UPDATE");
            $member->execute([$tenant,$user]);
            if(!in_array($member->fetchColumn(),['owner','admin','member'],true))throw new \RuntimeException('FORBIDDEN');
            $q=$db->prepare('SELECT id FROM projects WHERE tenant_id=? AND hostname=? FOR UPDATE');
            $q->execute([$tenant,$host]);
            $project=(int)$q->fetchColumn();
            if(!$project){
                $project=ProjectCreator::insertLocked($db,$tenant,$user,$host);
            }else{
                \AIVisiory\Security\Security::lockProjectAccess($db,$tenant,$user,$project,true);
                $existing=$db->prepare('SELECT id FROM google_connections WHERE tenant_id=? AND project_id=? AND user_id=? AND disconnected_at IS NULL FOR UPDATE');
                $existing->execute([$tenant,$project,$user]);
                if($existing->fetchColumn())throw new \RuntimeException('ALREADY_CONNECTED');
            }
            GoogleConnections::saveNewProject($db,$tenant,$user,$project,$tokens,$account,$matches);
            $db->commit();
            unset($session['google_new_project']);
            return $project;
        }catch(\Throwable $e){
            if($db->inTransaction())$db->rollBack();
            throw $e;
        }
    }
}
