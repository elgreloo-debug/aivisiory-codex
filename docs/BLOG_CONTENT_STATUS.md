# Blog readiness
Six topics × three languages = 18 **editorial drafts**, not launch-ready articles. Drafts have headings, useful checklists, descriptions and cross-links, but need original research, fact checking, more depth, proofread, SEO review, actual illustrations, legal/privacy review and approval before publication. No traffic promise.

`image_path` values are reserved targets, not image assets. **Do not import as published**. The existing `blog_posts` table does not yet include image metadata/status; migration required before import.

Blog listing must use MySQL query with `WHERE locale=? AND published_at <= NOW()` and `ORDER BY published_at DESC, id DESC LIMIT ? OFFSET ?`, server-side pagination and async `fetch` only for the next DB slice. First page rendered by PHP; button appends only returned items. Never preload all posts.
