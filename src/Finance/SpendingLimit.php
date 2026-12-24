<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

final class SpendingLimit
{
    public static function cents(mixed $raw): ?int
    {
        if ($raw==='') return null;
        if (!is_string($raw) || !preg_match('/^(0|[1-9][0-9]{0,6})(?:[.,]([0-9]{1,2}))?$/D',$raw,$m))
            throw new \InvalidArgumentException('INVALID_LIMIT');
        $value=100*(int)$m[1]+(int)str_pad($m[2]??'',2,'0');
        if ($value>100000000) throw new \InvalidArgumentException('INVALID_LIMIT');
        return $value;
    }

    public static function update(\PDO $db,int $user,mixed $raw,mixed $version):void
    {
        if (!is_string($version)||!preg_match('/^[0-9]{1,19}$/D',$version)) throw new \InvalidArgumentException('INVALID_LIMIT');
        $q=$db->prepare("UPDATE wallet_accounts SET monthly_limit_cents=?, version=version+1 WHERE user_id=? AND currency='USD' AND version=?");
        $q->execute([self::cents($raw),$user,$version]);
        if ($q->rowCount()!==1) throw new \DomainException('STALE_LIMIT');
    }

    // Gross settled charges, including refunded purchases. Refunds do not reopen the cap.
    public static function used(\PDO $db,int $wallet,bool $lock=false):int
    {
        $q=$db->prepare("SELECT COALESCE(SUM(-available_delta_cents-reserved_delta_cents),0)
            FROM wallet_ledger WHERE wallet_id=? AND event_type='CHARGE_AND_RELEASE'
            AND created_at>=DATE_FORMAT(UTC_DATE(),'%Y-%m-01')
            AND created_at<DATE_FORMAT(UTC_DATE()+INTERVAL 1 MONTH,'%Y-%m-01')".($lock?' FOR UPDATE':''));
        $q->execute([$wallet]);
        $amount=filter_var($q->fetchColumn(),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($amount===false) throw new \DomainException('INVALID_SPEND');
        return $amount;
    }

    // Call after locking the wallet and resolving an idempotent replay, before any write.
    public static function check(\PDO $db,array $wallet,int $amount):void
    {
        if (!$db->inTransaction()||!array_key_exists('monthly_limit_cents',$wallet))
            throw new \DomainException('LIMIT_UNAVAILABLE');
        if ($wallet['monthly_limit_cents']===null) return;
        $left=(int)$wallet['monthly_limit_cents']-(int)$wallet['reserved_cents'];
        if ($amount>$left || self::used($db,(int)$wallet['id'],true)>$left-$amount)
            throw new \DomainException('MONTHLY_LIMIT_EXCEEDED');
    }

    public static function form(array $budget,string $lang,string $csrf):string
    {
        $lang=match($lang){'ua','uk'=>'uk','ru'=>'ru',default=>'en'};
        [$label,$help,$used,$remaining,$button]=match($lang){
            'ru'=>['Лимит расходов на месяц, USD','Календарный месяц по UTC. Учитываем списания и все активные резервы. Возвраты лимит не увеличивают. Ноль блокирует новые операции. Пустое поле снимает лимит.','Списано за месяц','Осталось по лимиту','Сохранить лимит'],
            'uk'=>['Місячний ліміт витрат, USD','Календарний місяць за UTC. Враховуємо списання та всі активні резерви. Повернення не збільшують ліміт. Нуль блокує нові операції. Порожнє поле знімає ліміт.','Списано за місяць','Залишок ліміту','Зберегти ліміт'],
            default=>['Monthly spending limit, USD','UTC calendar month. Charges and active holds count. Refunds do not restore the limit. Zero blocks new orders. Clear to remove the limit.','Charged this month','Remaining limit','Save limit']
        };
        $limit=$budget['limit'];
        $value=$limit===null?'':number_format($limit/100,2,'.','');
        $summary=$used.' · '.WalletPage::money($budget['used']);
        if ($limit!==null) $summary.=' · '.$remaining.' · '.WalletPage::money(max(0,$limit-$budget['used']-$budget['reserved']));
        return '<section class="panel" id="budget"><h2>'.$label.'</h2><p>'.$summary.'</p><p id="limit-help">'.$help.'</p>'
            .'<form method="post" action="/aivisiory/dashboard/wallet?lang='.$lang.'#budget"><input type="hidden" name="csrf" value="'.htmlspecialchars($csrf,ENT_QUOTES,'UTF-8').'">'
            .'<input type="hidden" name="version" value="'.(int)$budget['version'].'"><input type="hidden" name="action" value="limit">'
            .'<label for="monthly-limit">'.$label.'</label><input aria-describedby="limit-help" id="monthly-limit" name="monthly_limit" type="text" inputmode="decimal" maxlength="10" value="'.$value.'">'
            .'<button type="submit">'.$button.'</button></form></section>';
    }
}
