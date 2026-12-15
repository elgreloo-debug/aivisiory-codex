<?php
declare(strict_types=1);

namespace AIVisiory\Analytics;

/** Request-local consent and an injectable transport for the approved funnel. */
final class FunnelEvents
{
    private const EVENTS = ['article_view', 'tool_open', 'registration_completed', 'analysis_completed', 'payment_completed'];
    private const LOCALES = ['en', 'ru', 'ua'];
    private const MAX_EVENTS = 100;

    private bool $consented = false;
    private array $seen = [];

    public function __construct(private readonly \Closure $transport)
    {
    }

    public function setConsent(bool $granted): void
    {
        $this->consented = $granted;
    }

    public function record(string $event, string $eventId, string $locale): bool
    {
        if (!in_array($event, self::EVENTS, true)) {
            throw new \InvalidArgumentException('INVALID_FUNNEL_EVENT');
        }
        if (!preg_match('/^[a-f0-9]{32}$/D', $eventId)) {
            throw new \InvalidArgumentException('INVALID_FUNNEL_EVENT_ID');
        }
        if ($locale === 'uk') {
            $locale = 'ua';
        }
        if (!in_array($locale, self::LOCALES, true)) {
            throw new \InvalidArgumentException('INVALID_FUNNEL_LOCALE');
        }

        $key = $event.':'.$eventId;
        if (!$this->consented || isset($this->seen[$key]) || count($this->seen) >= self::MAX_EVENTS) {
            return false;
        }

        // Reserve before calling the transport to guard against reentrant delivery.
        $this->seen[$key] = true;
        try {
            ($this->transport)(['event' => $event, 'event_id' => $eventId, 'locale' => $locale]);
        } catch (\Throwable $error) {
            unset($this->seen[$key]);
            throw $error;
        }
        return true;
    }
}
