# Universal table contract

Client/operator lists with potentially large datasets must use server-side pagination, scoped filtering and allowlisted sorting. The current `/api/tables/{dataset}` implementation supports only the `projects` dataset. It joins active tenant and project memberships for the signed-in user, returns a bounded page (`page` 1–1000, `size` 1–100), uses deterministic ordering with an id tie-break, and exposes only `id`, `hostname`, and `created_at`. Unknown datasets are rejected; request values are never interpolated into SQL identifiers.

The endpoint is GET-only and returns private no-store JSON. Its offline evidence covers SQLite query scope and an unauthenticated HTTP boundary. Authenticated MySQL 8/Apache integration is still required before production use.

Do not add a dataset until its schema, user/tenant/project ACL, selected columns, filters, sort whitelist, indexes, row limits and data sensitivity are reviewed. Large/deep datasets may need keyset pagination; do not load all rows into the browser. Other client/admin datasets remain on their dedicated store paths or require a separately scoped implementation.
