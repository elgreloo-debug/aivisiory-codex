# v291 — Data integrity for imported GSC/GA4 counts

- GSC clicks and impressions now require finite, nonnegative, whole-number counts, with an exact-safe numeric upper bound.
- Post-fix impact GSC clicks/impressions and GA4 sessions/conversions require whole-number counts.
- Positions remain decimal-compatible because average GSC position is not an event count.
- Rejects fractional, nonfinite and out-of-safe-range imported counts before Wilson interval computation or impact deltas.
- No external APIs, database, payments, or live provider integrations invoked.
- PHP syntax checked; full functional/integration regression deliberately deferred to Work per user instruction.
- Not a certification of 35 services or 349 factors.
