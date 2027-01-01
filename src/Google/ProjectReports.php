<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;
use AIVisiory\Dashboard\UrlIntake;

final class ProjectReports
{
    public static function client(): string
    {
        $id=getenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID');
        if ($id===false && getenv('AIVISIORY_ENV')!=='test') {
            // A public OAuth web identifier only. The optional local file lives outside public/ and Git.
            $dir=__DIR__.'/../../.local';
            $file=$dir.'/google-reports-client-id';
            if (!is_link($dir) && !is_link($file) && is_file($file) && is_readable($file)) {
                $id=rtrim((string)file_get_contents($file,false,null,0,257),"\r\n");
            }
        }
        return is_string($id) && strlen($id)<=255 && preg_match('/^\d+-[a-z0-9-]+\.apps\.googleusercontent\.com$/D', $id) ? $id : '';
    }

    public static function createButton(string $lang): string
    {
        if (!self::client()) return '';
        $text=match ($lang) {
            'ru'=>'Создать и подключить GSC / GA4 / Merchant Center',
            'uk','ua'=>'Створити й підключити GSC / GA4 / Merchant Center',
            default=>'Create and connect GSC / GA4 / Merchant Center'
        };
        return '<button type="submit" class="secondary" name="connect_google" value="1">'.$text.'</button>';
    }

    public static function matches(string $url, string $host): bool
    {
        return str_starts_with($url,'https://'.$host.'/') && UrlIntake::normalize($url,$host)===$url;
    }

    /** Keep the first page's upper ID bound across appends, even when sorting by URL. */
    public static function pages(\PDO $db, int $tenant, int $project, string $host, int $page, string $term,
                                 string $sort='id', string $dir='desc', int $snapshot=0): array
    {
        if ($page<1 || $page>100000 || $snapshot<0 || !in_array($sort,['id','url'],true)
            || !in_array($dir,['asc','desc'],true) || strlen($term)>800 || !mb_check_encoding($term,'UTF-8')
            || mb_strlen($term,'UTF-8')>200 || preg_match('/\p{Cc}/u',$term)) throw new \InvalidArgumentException();
        $where=' FROM project_urls WHERE tenant_id=? AND project_id=? AND url LIKE ?';
        $args=[$tenant,$project,'https://'.$host.'/%'];
        $term=trim($term);
        if ($term!=='') {
            $where.=' AND LOCATE(?,url COLLATE utf8mb4_unicode_ci)>0';
            $args[]=$term;
        }
        if ($snapshot) {
            $where.=' AND id<=?';
            $args[]=$snapshot;
        }
        $count=$db->prepare('SELECT COUNT(*),COALESCE(MAX(id),0)'.$where);
        $count->execute($args);
        [$total,$max]=$count->fetch(\PDO::FETCH_NUM);
        $total=(int)$total;
        if (!$snapshot) {
            $snapshot=(int)$max;
            $where.=' AND id<=?';
            $args[]=$snapshot;
        }
        $pages=max(1,(int)ceil($total/20));
        $page=min($page,$pages);
        $order=$dir==='asc'?'ASC':'DESC';
        $order=($sort==='url'?"url COLLATE utf8mb4_unicode_ci $order, ":'')."id $order";
        $q=$db->prepare('SELECT id,url'.$where.' ORDER BY '.$order.' LIMIT 20 OFFSET '.(($page-1)*20));
        $q->execute($args);
        $items=array_values(array_filter($q->fetchAll(\PDO::FETCH_ASSOC),static fn($row)=>self::matches($row['url'],$host)));
        return compact('items','page','pages','total','snapshot','sort','dir');
    }

    public static function target(\PDO $db, int $tenant, int $project, string $host, int $page): string
    {
        if (!$page) return '';
        $q = $db->prepare('SELECT url FROM project_urls WHERE tenant_id=? AND project_id=? AND id=?');
        $q->execute([$tenant,$project,$page]);
        $url = $q->fetchColumn();
        if (!$url || !self::matches($url,$host)) throw new \RuntimeException('FORBIDDEN');
        return $url;
    }

    public static function choices(\PDO $db, int $tenant, int $project, int $user): array
    {
        $q = $db->prepare('SELECT source,resource_key FROM project_report_choices WHERE tenant_id=? AND project_id=? AND user_id=?');
        $q->execute([$tenant,$project,$user]);
        return $q->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    // A preference never grants access. Each choice must also be found in Google's live list.
    public static function save(\PDO $db, int $tenant, int $project, int $user, string $host, string $source, string $key): void
    {
        if (!in_array($source,['gsc','ga4','merchant'],true) || strlen($key)>2048) throw new \InvalidArgumentException();
        if ($key !== '') {
            if ($source === 'merchant') {
                if (!preg_match('~^accounts/[1-9][0-9]{0,19}$~D',$key)) throw new \InvalidArgumentException();
            } elseif ($source === 'ga4') {
                if (!preg_match('~^properties/[1-9][0-9]{0,19}$~D',$key)) throw new \InvalidArgumentException();
            } elseif (str_starts_with($key,'sc-domain:')) {
                $domain = substr($key,10);
                if (!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
                    || !str_contains($domain,'.') || !str_ends_with('.'.$host,'.'.$domain)) throw new \InvalidArgumentException();
            } elseif (!self::matches($key,$host)) {
                throw new \InvalidArgumentException();
            }
        }
        $db->beginTransaction();
        try {
            Security::lockProjectAccess($db,$tenant,$user,$project,true);
            $args = [$tenant,$project,$user,$source];
            if ($key === '') {
                $db->prepare('DELETE FROM project_report_choices WHERE tenant_id=? AND project_id=? AND user_id=? AND source=?')->execute($args);
            } else {
                $db->prepare('INSERT INTO project_report_choices (tenant_id,project_id,user_id,source,resource_key)
                    VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE resource_key=?')->execute([...$args,$key,$key]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
