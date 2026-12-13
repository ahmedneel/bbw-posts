# bbw-posts

Daily post queue for https://buildbetterwebsite.com

- `posts/queue.json` holds the most recent posts (JSON array: title, cat, excerpt, content, date, tags, q).
- The site checks this file every 30 minutes and publishes any title it doesn't have yet.
- Written by Claude's daily scheduled task. Keep the repo public so the site can read the file without a token.
