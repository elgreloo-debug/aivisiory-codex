<?php
declare(strict_types=1);
namespace AIVisiory\Google;

use AIVisiory\Security\Security;

require_once __DIR__.'/GoogleOAuth.php';
require_once __DIR__.'/GoogleConnections.php';

/** The caller must request remote revocation explicitly, separately from local unlink. */
final class GoogleOAuthService
{
    public function __construct(private \PDO $db, private int $tenant, private int $project, private int $connection) {}

    public function getValidAccessToken(int $userId,string $source): string
    {
        return GoogleConnections::accessToken($this->db,$this->tenant,$userId,$this->project,$this->connection,$source);
    }

    public function disconnect(int $userId): void
    {
        $this->remove($userId,self::revoke(...));
    }

    private function remove(int $userId,callable $revoke): void
    {
        $db=$this->db;
        $keys=[$this->connection,$this->tenant,$this->project,$userId];
        $db->beginTransaction();
        try {
            Security::lockProjectAccess($db,$this->tenant,$userId,$this->project,true);
            $query=$db->prepare('SELECT google_subject,refresh_token_enc,access_token_enc FROM google_connections
                WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? AND disconnected_at IS NULL FOR UPDATE');
            $query->execute($keys);
            $row=$query->fetch(\PDO::FETCH_ASSOC);
            if(!$row) throw new \RuntimeException('FORBIDDEN');
            // Google may revoke every grant to the same Cloud project for this subject.
            $other=$db->prepare('SELECT id FROM google_connections WHERE google_subject=? AND id<>? AND disconnected_at IS NULL LIMIT 1 FOR UPDATE');
            $other->execute([$row['google_subject'],$this->connection]);
            if($other->fetchColumn()) throw new \RuntimeException('GOOGLE_SHARED_GRANT');
            $revoke(GoogleOAuth::decrypt($row['refresh_token_enc']??$row['access_token_enc']));
            $db->prepare('DELETE FROM google_resource_bindings WHERE connection_id=? AND tenant_id=? AND project_id=? AND user_id=?')->execute($keys);
            $db->prepare('DELETE FROM google_connections WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?')->execute($keys);
            $db->commit();
        } catch(\Throwable $error) {
            if($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    private static function revoke(#[\SensitiveParameter] string $token): void
    {
        LocalGoogleRead::assertEnabled();
        if(getenv('AIVISIORY_GOOGLE_ALLOW_REVOKE')!=='YES') throw new \RuntimeException('GOOGLE_REVOKE_DISABLED');
        $curl=curl_init('https://oauth2.googleapis.com/revoke');
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['token'=>$token]),
            CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>6,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
        $result=\AIVisiory\Http\BoundedResponse::execute($curl);
        if(!$result['ok'] || $result['http_status']!==200) throw new \RuntimeException('GOOGLE_REVOKE_FAILED');
    }
}
