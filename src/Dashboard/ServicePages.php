<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

use AIVisiory\ServiceWorkbench\Catalog;
require_once __DIR__.'/../ServiceWorkbench/Catalog.php';

/** Project URLs are shared. Only the requesting user's page-specific reports count. */
final class ServicePages {
    public static function listing(\PDO $db,int $tenant,int $project,int $user,array $query):array {
        $service=$query['service']??null;
        $term=$query['q']??'';
        $sort=$query['sort']??'new';
        $exact=$query['exact']??'0';
        if(!in_array($exact,['0','1'],true)||($exact==='1'&&$term===''))throw new \InvalidArgumentException('INVALID_FILTER');
        // Normal requests load ten rows. Refreshes can batch already visible pages.
        $limit=filter_var($query['limit']??10,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
        $cursor=filter_var($query['cursor']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if(!is_string($service)||!isset(Catalog::all()[$service])||!is_string($term)||strlen($term)>2048||
           !preg_match('//u',$term)||!in_array($sort,['new','old'],true)||$cursor===false||$limit===false)
            throw new \InvalidArgumentException('INVALID_FILTER');
        $order=$sort==='new'?'DESC':'ASC';
        $args=[$user,$service,$tenant,$project];
        $where='u.tenant_id=? AND u.project_id=?';
        if($cursor){
            $where.=$sort==='new'?' AND u.id < ?':' AND u.id > ?';
            $args[]=$cursor;
        }
        if($exact==='1'){
            $where.=' AND u.url_hash=UNHEX(SHA2(?,256)) AND BINARY u.url=BINARY ?';
            $args[]=$term;
            $args[]=$term;
        }elseif(trim($term)!==''){
            $where.=' AND LOCATE(?,u.url)>0';
            $args[]=trim($term);
        }
        $sql="SELECT u.id,u.url,(SELECT r.id FROM service_runs r
                WHERE r.url_id=u.id AND r.tenant_id=u.tenant_id AND r.project_id=u.project_id
                  AND r.user_id=? AND r.service_id=? ORDER BY r.id DESC LIMIT 1) AS report_id
              FROM project_urls u WHERE $where ORDER BY u.id $order LIMIT ".($limit+1);
        $stmt=$db->prepare($sql);
        $stmt->execute($args);
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        $more=count($rows)>$limit;
        if($more)array_pop($rows);
        return ['rows'=>$rows,'next'=>$more?end($rows)['id']:null];
    }
}
