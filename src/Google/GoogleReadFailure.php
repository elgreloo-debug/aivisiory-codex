<?php
declare(strict_types=1);
namespace AIVisiory\Google;

/** Never forward provider bodies, tokens or resource identifiers to the UI. */
final class GoogleReadFailure
{
    public static function check(array $response, bool $refresh=false): void
    {
        $status=$response['http_status']??0;
        if ($status===429) throw new \RuntimeException('GOOGLE_QUOTA');
        if ($status===401 && !$refresh) throw new \RuntimeException('GOOGLE_RECONNECT_REQUIRED');
        if (!in_array($status,[400,403],true) || empty($response['ok']) || !empty($response['overflow'])) return;
        $json=json_decode((string)($response['body']??''),true,16);
        $error=$json['error']??null;
        if ($refresh && $status===400 && $error==='invalid_grant') {
            throw new \RuntimeException('GOOGLE_RECONNECT_REQUIRED');
        }
        if ($status!==403) return;
        $reason=$error['errors'][0]['reason']??null;
        if (($error['status']??null)==='RESOURCE_EXHAUSTED'
            || in_array($reason,['quotaExceeded','dailyLimitExceeded','rateLimitExceeded','userRateLimitExceeded'],true)) {
            throw new \RuntimeException('GOOGLE_QUOTA');
        }
        if (!$refresh) throw new \RuntimeException('GOOGLE_RESOURCE_DENIED');
    }

    public static function status(string $reason): int
    {
        return match ($reason) {
            'GOOGLE_QUOTA'=>429,
            'GOOGLE_RESOURCE_DENIED','GOOGLE_CONNECTION_REVOKED','GOOGLE_SCOPE_MISSING',
            'GOOGLE_SCOPE_UNEXPECTED','GOOGLE_RECONNECT_REQUIRED','GOOGLE_RESOURCE_NOT_CONNECTED',
            'RESOURCE_NOT_ACCESSIBLE','GOOGLE_BINDING_CHANGED','RESOURCE_LIST_EXPIRED'=>409,
            'FORBIDDEN','CSRF_INVALID'=>403,
            default=>503,
        };
    }

    public static function guidance(string $reason,string $lang,string $fallback): string
    {
        $text=match ($reason) {
            'OAUTH_DENIED'=>['Google access was declined. No resources were linked.','Доступ в Google не предоставлен. Ресурсы не привязаны.','Доступ у Google не надано. Ресурси не підключено.'],
            'OAUTH_STATE_INVALID'=>['Session expired or different browser. Start again in the original tab.','Сеанс истёк или сменился браузер. Начните подключение заново в исходной вкладке.','Сеанс завершився або змінився браузер. Почніть підключення знову в початковій вкладці.'],
            'GOOGLE_QUOTA'=>['Google request limit reached. Try again later.','Достигнут лимит запросов Google. Повторите позже.','Досягнуто ліміту запитів Google. Спробуйте пізніше.'],
            'RESOURCE_LIST_EXPIRED'=>['Request the resource list again.','Запросите список ресурсов заново.','Запитайте список ресурсів ще раз.'],
            'RESOURCE_NOT_ACCESSIBLE','GOOGLE_RESOURCE_DENIED'=>['Check access to the resource and the enabled APIs.','Проверьте права на ресурс и включённые API.','Перевірте права на ресурс і ввімкнені API.'],
            'GOOGLE_REVOKE_FAILED'=>['Google did not confirm revocation. The local connection was retained.','Google не подтвердил отзыв. Локальное подключение сохранено.','Google не підтвердив відкликання. Локальне підключення збережено.'],
            'GOOGLE_REFRESH_MISSING','GOOGLE_SCOPE_MISSING','GOOGLE_SCOPE_UNEXPECTED','GOOGLE_CONNECTION_REVOKED','GOOGLE_RECONNECT_REQUIRED'=>
                ['Reconnect the affected Google service with read-only access.','Заново подключите нужный сервис Google только для чтения.','Повторно підключіть потрібний сервіс Google лише для читання.'],
            default=>null,
        };
        return $text[match($lang){'ru'=>1,'uk','ua'=>2,default=>0}]??$fallback;
    }
}
