<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;
use AIVisiory\Dashboard\UrlIntake;

final class ProjectReports
{
    public static function client(): string
    {
        $id = (string)getenv('AIVISIORY_GOOGLE_REPORTS_CLIENT_ID');
        return preg_match('/^\d+-[a-z0-9-]+\.apps\.googleusercontent\.com$/D', $id) ? $id : '';
    }

    public static function createButton(string $lang): string
    {
        if (!self::client()) return '';
        $text=match ($lang) {
            'ru'=>'Создать и подключить GSC / GA4',
            'uk','ua'=>'Створити й підключити GSC / GA4',
            default=>'Create and connect GSC / GA4'
        };
        return '<button type="submit" class="secondary" name="connect_google" value="1">'.$text.'</button>';
    }

    public static function target(\PDO $db, int $tenant, int $project, string $host, int $page): string
    {
        if (!$page) return '';
        $q = $db->prepare('SELECT url FROM project_urls WHERE tenant_id=? AND project_id=? AND id=?');
        $q->execute([$tenant,$project,$page]);
        $url = $q->fetchColumn();
        if (!$url || UrlIntake::normalize($url,$host) !== $url) throw new \RuntimeException('FORBIDDEN');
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
        if (!in_array($source,['gsc','ga4'],true) || strlen($key)>2048) throw new \InvalidArgumentException();
        if ($key !== '') {
            if ($source === 'ga4') {
                if (!preg_match('~^properties/[1-9][0-9]{0,19}$~D',$key)) throw new \InvalidArgumentException();
            } elseif (str_starts_with($key,'sc-domain:')) {
                $domain = substr($key,10);
                if (!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
                    || !str_contains($domain,'.') || !str_ends_with('.'.$host,'.'.$domain)) throw new \InvalidArgumentException();
            } elseif (UrlIntake::normalize($key,$host) !== $key) {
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
