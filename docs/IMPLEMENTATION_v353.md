# v353 — fail-closed financial boundary for linked offline jobs

- The generic `WalletReservationRepository::settle` now refuses to charge an operation linked to an offline analysis job. The current result store has no independent trusted billing verification record; permitting an arbitrary caller-supplied amount would risk incorrect charges.
- `cancel` refuses to release the reservation for a linked job unless its status is FAILED or REJECTED. Running and queued jobs cannot silently lose their reservation.
- Both checks run inside existing wallet+operation transactions with row locking.
- This is an interim safety gate, NOT completion of the full QUOTE→CONFIRM→RESERVE→RUN→CHARGE→RELEASE workflow. A future trusted settlement record and single-transaction reconciliation are required.
- Existing unrelated wallet operations retain their normal settlement path. Real MySQL transaction and concurrency tests are not run here.
