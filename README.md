# bbw-posts

Daily post queue for https://buildbetterwebsite.com

- `posts/queue.json` holds the most recent posts (JSON array: title, cat, excerpt, content, date, tags, q).
- The site checks this file every 30 minutes and publishes any title it doesn't have yet.
- Written by Claude's daily scheduled task. Keep the repo public so the site can read the file without a token.

## Photos

`images/` holds free photos (CC0, public domain or CC BY, from Wikimedia Commons) embedded in rewritten posts and served via jsDelivr pinned to a commit. `tools/photos.py` finds, checks and downloads them (`shortlist`, `fetch`, `embed`); `tools/used.json` records each photo's source, author and license.
