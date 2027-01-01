<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
use AIVisiory\Security\Security;
require_once __DIR__.'/../Security.php';
require_once __DIR__.'/PageKeywords.php';

final class PageKeywordStore
{
    private static function scoped(\PDO $db, int $tenant, int $user, int $project, int $urlId, callable $work): mixed
    {
        if ($db->inTransaction()) throw new \LogicException('TRANSACTION_CONFLICT');
        $db->beginTransaction();
        try {
            Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);
            $q=$db->prepare('SELECT url FROM project_urls WHERE tenant_id=? AND project_id=? AND id=? FOR SHARE');
            $q->execute([$tenant,$project,$urlId]);
            $url=$q->fetchColumn();
            if (!$url) throw new \RuntimeException('FORBIDDEN');
            $scope=[$tenant,$project,$user,$urlId];
            $q=$db->prepare('SELECT revision,keywords_json FROM page_keywords
                WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? FOR UPDATE');
            $q->execute($scope);
            $stored=$q->fetch(\PDO::FETCH_ASSOC);
            $result=$work($scope,$url,(int)($stored['revision']??0),
                $stored?json_decode($stored['keywords_json'],true,4,JSON_THROW_ON_ERROR):[]);
            $db->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    public static function requirePage(\PDO $db,int $tenant,int $user,int $project,int $urlId):void
    {
        self::scoped($db,$tenant,$user,$project,$urlId,static fn()=>null);
    }

    public static function save(\PDO $db,int $tenant,int $user,int $project,int $urlId,int $revision,array $keywords):int
    {
        $keywords=PageKeywords::normalize($keywords);
        return self::scoped($db,$tenant,$user,$project,$urlId,
            static function(array $scope,string $url,int $current,array $saved) use ($db,$revision,$keywords):int {
                if ($revision<0 || $revision>$current) throw new \DomainException('KEYWORDS_CONFLICT');
                if ($keywords===$saved) return $current;
                if ($revision!==$current) throw new \DomainException('KEYWORDS_CONFLICT');
                $json=json_encode($keywords,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if ($current===0) {
                    $db->prepare('INSERT INTO page_keywords(tenant_id,project_id,user_id,url_id,revision,keywords_json)
                        VALUES(?,?,?,?,1,?)')->execute([...$scope,$json]);
                } else {
                    $q=$db->prepare('UPDATE page_keywords SET revision=revision+1,keywords_json=?
                        WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? AND revision=?');
                    $q->execute([$json,...$scope,$current]);
                    if ($q->rowCount()!==1) throw new \DomainException('KEYWORDS_CONFLICT');
                }
                return $current+1;
            });
    }

    public static function read(\PDO $db,int $tenant,int $user,int $project,int $urlId):array
    {
        return self::scoped($db,$tenant,$user,$project,$urlId,
            static function(array $scope,string $url,int $revision,array $keywords) use ($db):array {
                $fields=self::fields($db,$scope,$url);
                $queries=self::queries($db,$scope,$url);
                return compact('revision','keywords','fields','queries','url');
            });
    }

    public static function panel(\PDO $db,int $tenant,int $user,int $project,int $urlId,
        string $lang,string $mode,array $params=[],?int $saved=null):array
    {
        require_once __DIR__.'/PageKeywordGrid.php';
        return self::scoped($db,$tenant,$user,$project,$urlId,
            static function(array $scope,string $url,int $revision,array $keywords) use ($db,$lang,$mode,$params,$saved):array {
                if ($saved!==null&&$revision!==$saved) throw new \DomainException('KEYWORDS_CONFLICT');
                if (!in_array($mode,['compact','review','edit'],true)||($mode==='review')!==isset($params['pk_snapshot'])
                    ||($mode!=='review'&&$params)) throw new \InvalidArgumentException('INVALID_FILTER');
                $fields=self::fields($db,$scope,$url);
                $result=$mode==='review'
                    ?['keywords'=>PageKeywords::coverage($keywords,$fields)]
                    :PageKeywords::analyze($url,$fields,$keywords,self::queries($db,$scope,$url));
                $body=['url_id'=>$scope[3],'revision'=>$revision]+PageKeywordGrid::window(
                    $db,$scope,$revision,$result['keywords'],$lang,$params);
                if ($mode==='review') return $body;
                $defer=$mode!=='edit'&&count($keywords)>count($body['keywords']);
                $body+=['suggestions'=>$result['suggestions'],'groups'=>$defer?[]:$result['groups'],'deferred'=>$defer];
                if ($mode==='edit') $body['editor']=$keywords;
                return $body;
            });
    }

    private static function fields(\PDO $db,array $scope,string $url):array
    {
        // Pick one snapshot. Never borrow a heading from another version of the page.
        $latest='';
        $fields=['title'=>'','h1'=>'','description'=>'','headings'=>[]];
        foreach ([
            'seo_page_checks'=>['checked_at',' AND http_status BETWEEN 200 AND 299'],
            'local_page_reports'=>['created_at',''],
            'service_runs'=>['created_at'," AND service_id IN ('page_seo','metadata','content') AND state='PARTIAL'"]
        ] as $table=>[$time,$filter]) {
            // Sort identifiers only. A single JSON page report can exceed MySQL's sort buffer.
            $q=$db->prepare("SELECT $time,report_json FROM $table WHERE id=(
                SELECT id FROM $table
                WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=? $filter
                ORDER BY $time DESC,id DESC LIMIT 1)");
            $q->execute($scope);
            $row=$q->fetch(\PDO::FETCH_ASSOC);
            if (!$row || $row[$time]<=$latest) continue;
            $r=json_decode($row['report_json'],true,64,JSON_THROW_ON_ERROR);
            if (($r['url']??null)!==$url) continue;
            $signals=$r['html_signals']??[];
            $onPage=$signals['on_page']??[];
            $values=$r['metrics']??[];
            foreach ($r['checks']??[] as $check) {
                foreach (['title','description'] as $key) {
                    if (isset($check['evidence'][$key])) $values[$key]??=$check['evidence'][$key];
                }
            }
            $title=$r['title']??$onPage['title_text']??$values['title']??'';
            $description=$r['description']??$onPage['meta_description_text']??$values['description']??'';
            $h1=$onPage['h1_texts'][0]??'';
            $headings=[];
            foreach ($signals['content_structure']['heading_sequence']??[] as $heading) {
                if (($heading['level']??0)>1 && is_string($heading['text']??null) && $heading['text']!=='')
                    $headings[]=$heading['text'];
                if (count($headings)>=100) break;
            }
            if (!is_string($title) || !is_string($description) || !is_string($h1)) continue;
            $fields=compact('title','h1','description','headings');
            $latest=$row[$time];
        }
        return $fields;
    }

    private static function queries(\PDO $db,array $scope,string $url):array
    {
        $q=$db->prepare("SELECT report_json FROM service_runs WHERE id=(
            SELECT id FROM service_runs
            WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=?
              AND service_id IN ('gsc_queries','gsc') AND state='PARTIAL'
              AND JSON_CONTAINS_PATH(report_json,'one','$.detail.rows[0].query')
            ORDER BY CAST(report_json->>'$.detail.period.end' AS CHAR(10)) DESC,id DESC LIMIT 1)");
        $q->execute($scope);
        $json=$q->fetchColumn();
        if (!$json) return [];
        $r=json_decode($json,true,64,JSON_THROW_ON_ERROR);
        if (($r['url']??$url)!==$url) return [];
        $queries=[];
        foreach ($r['detail']['rows']??[] as $row) {
            if (($row['url']??null)!==$url || !is_string($row['query']??null) || $row['query']==='') continue;
            $queries[$row['query']]=($queries[$row['query']]??0)+(int)($row['impressions']??0);
        }
        arsort($queries,SORT_NUMERIC);
        return array_map('strval',array_keys($queries));
    }
}
