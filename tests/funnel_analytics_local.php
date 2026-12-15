<?php
declare(strict_types=1);

require_once __DIR__.'/../src/Analytics/FunnelEvents.php';

use AIVisiory\Analytics\FunnelEvents;

$checks = 0;
$verify = static function (bool $result, string $label) use (&$checks): void {
    if (!$result) {
        throw new RuntimeException($label);
    }
    $checks++;
};
$ids = static fn (int $i): string => str_pad(dechex($i), 32, '0', STR_PAD_LEFT);
$received = [];
$funnel = new FunnelEvents(static function (array $event) use (&$received): void {
    $received[] = $event;
});
$events = ['article_view', 'tool_open', 'registration_completed', 'analysis_completed', 'payment_completed'];

foreach ($events as $index => $name) {
    $verify(!$funnel->record($name, $ids($index), 'en'), "$name blocked without consent");
}
$verify($received === [], 'No transport call before consent');

$funnel->setConsent(true);
foreach ($events as $index => $name) {
    $verify($funnel->record($name, $ids($index), 'uk'), "$name delivery");
    $verify(!$funnel->record($name, $ids($index), 'ru'), "$name duplicate");
    $verify($received[$index] === ['event' => $name, 'event_id' => $ids($index), 'locale' => 'ua'], "$name payload");
}

$funnel->setConsent(false);
$verify(!$funnel->record('analysis_completed', $ids(10), 'ru'), 'Revocation blocks next event');
$verify(count($received) === 5, 'Revocation does not deliver or queue');
$funnel->setConsent(true);
$verify(!$funnel->record('analysis_completed', $ids(3), 'ru'), 'Previously delivered event still deduplicated');
$verify($funnel->record('analysis_completed', $ids(10), 'ru'), 'Fresh explicit submission after reconsent');

foreach ([
    ['arbitrary_event', $ids(11), 'en', 'INVALID_FUNNEL_EVENT'],
    ['article_view', 'person@example.org', 'en', 'INVALID_FUNNEL_EVENT_ID'],
    ['article_view', $ids(11), 'https://example.org/', 'INVALID_FUNNEL_LOCALE'],
] as [$event, $id, $locale, $expected]) {
    try {
        $funnel->record($event, $id, $locale);
        throw new LogicException('Invalid input accepted');
    } catch (InvalidArgumentException $error) {
        $verify($error->getMessage() === $expected, 'Rejected input before transport');
    }
}

$attempts = [];
$retry = new FunnelEvents(static function (array $event) use (&$attempts): void {
    $attempts[] = $event;
    if (count($attempts) === 1) {
        throw new RuntimeException('TEST_TRANSPORT_FAILURE');
    }
});
$retry->setConsent(true);
try {
    $retry->record('registration_completed', $ids(20), 'en');
    throw new LogicException('Transport failure disappeared');
} catch (RuntimeException $error) {
    $verify($error->getMessage() === 'TEST_TRANSPORT_FAILURE', 'Transport failure propagated');
}
$verify($retry->record('registration_completed', $ids(20), 'en'), 'Explicit retry after failure');
$verify($attempts[0] === $attempts[1], 'Same ID reaches transport on retry');
$verify(!$retry->record('registration_completed', $ids(20), 'en'), 'Successful retry deduplicated');

$reentrant = null;
$reentrant = new FunnelEvents(static function (array $event) use (&$reentrant, $verify): void {
    $verify(!$reentrant->record($event['event'], $event['event_id'], $event['locale']), 'Reentrant duplicate blocked');
});
$reentrant->setConsent(true);
$verify($reentrant->record('tool_open', $ids(1), 'en'), 'Original delivery completes');

$bounded = new FunnelEvents(static function (): void {});
$bounded->setConsent(true);
for ($i = 0; $i < 100; $i++) {
    $verify($bounded->record('article_view', $ids($i), 'en'), 'Within request budget');
}
$verify(!$bounded->record('article_view', $ids(100), 'en'), 'Request budget enforced');

echo json_encode(['status' => 'PASS', 'checks' => $checks, 'events' => $events], JSON_THROW_ON_ERROR).PHP_EOL;
