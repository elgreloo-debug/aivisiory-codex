<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/DemoQuote.php';
require_once __DIR__.'/WalletPage.php';

/** Session simulation only. No real wallet, payment gateway or job queue. */
final class PracticeWallet {
    public static function enabled(): bool {
        return getenv('AIVISIORY_ENV') === 'test' && getenv('AIVISIORY_PRACTICE_WALLET') === 'YES';
    }
    public static function handle(array &$session,array $identity,array $post): array {
        if (!self::enabled()) throw new \DomainException('DEMO_DISABLED');
        $owner=$identity['tenant_id'].':'.$identity['user_id'];
        $state=$session['practice_wallet']??null;
        if (($state['owner']??null)!==$owner) {
            $state=['owner'=>$owner,'free'=>10000,'held'=>0,'spent'=>0,'nonce'=>bin2hex(random_bytes(16))];
        }
        $quote=DemoQuote::calculate(1,['page_seo'],DemoQuote::catalogue(__DIR__.'/../../config/demo_prices_v61.json'));
        $cost=$quote['estimated_price_cents'];
        if ($post) {
            if (($post['nonce']??null)!==$state['nonce']) throw new \InvalidArgumentException('STALE_DEMO');
            $held=$state['held'];
            switch ($post['practice']??'') {
                case 'hold':
                    if ($held!==0 || $cost<1 || $state['free']<$cost) throw new \InvalidArgumentException('NO_FUNDS');
                    $state['free']-=$cost;
                    $state['held']=$cost;
                    break;
                case 'cancel':
                case 'finish':
                    if ($held<=0) throw new \InvalidArgumentException('NO_RESERVE');
                    $state[$post['practice']==='cancel'?'free':'spent']+=$held;
                    $state['held']=0;
                    break;
                default: throw new \InvalidArgumentException('UNKNOWN_DEMO_ACTION');
            }
            $state['nonce']=bin2hex(random_bytes(16));
        }
        $session['practice_wallet']=$state;
        return $state+['cost'=>$cost];
    }
    public static function render(array $s,string $lang,string $csrf): string {
        [$title,$hint,$available,$reserved,$spent,$start,$cancel,$finish]=match($lang){
            'ru'=>['Демо-кошелёк','Учебные $100 до выхода из аккаунта. Это пример расчёта без запуска анализа и реальных списаний.','Доступно','В резерве','Потрачено','Зарезервировать за SEO одной страницы','Отменить резерв','Завершить и списать'],
            'uk'=>['Демо-гаманець','Тестові $100 до виходу з облікового запису. Це приклад розрахунку без запуску аналізу та реальних списань.','Доступно','У резерві','Витрачено','Зарезервувати за SEO однієї сторінки','Скасувати резерв','Завершити та списати'],
            default=>['Demo wallet','Practice with $100 until sign-out. This example runs no analysis and makes no real charges.','Available','Reserved','Spent','Reserve for one page SEO check','Cancel reservation','Finish and deduct']
        };
        $e=static fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<section id="practice-wallet" class="panel" aria-labelledby="practice-title"><h2 id="practice-title">'.$title.'</h2><p>'.$hint.'</p><dl>';
        foreach (['free'=>$available,'held'=>$reserved,'spent'=>$spent] as $key=>$label) {
            $html.='<div><dt>'.$label.'</dt><dd id="practice-'.$key.'">'.WalletPage::money($s[$key]).'</dd></div>';
        }
        $html.='</dl><form method="post" action="/aivisiory/dashboard/wallet?lang='.$lang.'#practice-wallet"><input type="hidden" name="action" value="practice"><input type="hidden" name="csrf" value="'.$e($csrf).'"><input type="hidden" name="nonce" value="'.$e($s['nonce']).'">';
        if ($s['held']) {
            $html.='<button name="practice" value="finish">'.$finish.' · '.WalletPage::money($s['held']).'</button><button class="secondary" name="practice" value="cancel">'.$cancel.'</button>';
        } else {
            $html.='<button name="practice" value="hold"'.($s['cost']>$s['free']?' disabled':'').'>'.$start.' · '.WalletPage::money($s['cost']).'</button>';
        }
        return $html.'</form></section>';
    }
}
