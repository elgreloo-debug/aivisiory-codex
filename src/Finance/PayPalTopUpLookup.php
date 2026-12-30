<?php
declare(strict_types=1);
namespace AIVisiory\Finance;

trait PayPalTopUpLookup
{
    private function lookup(string $where,array $params):array
    {
        $stmt=$this->db->prepare("SELECT t.*,w.user_id FROM wallet_topups t
            JOIN wallet_accounts w ON w.id=t.wallet_id WHERE $where AND t.currency='USD' AND w.currency='USD'");
        $stmt->execute($params);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: throw new \DomainException('TOPUP_NOT_FOUND');
    }
}
