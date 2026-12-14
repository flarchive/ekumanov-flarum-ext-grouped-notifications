# Grouped Notifications

A Flarum 2.0 extension that shows **everyone** behind a grouped notification.

Flarum stores one notification per person (three likes on your post are three notifications), but the list shows one entry per post, and it names only the most recent person: "Carl liked your post". The others are never mentioned.

## What it does

- **All the names:** the entry reads "Anna and Bob liked your post", "Anna, Bob and Carl…", or "Anna, Bob and **3 others**…". Tap "3 others" for the full list, with avatars and profile links. This applies to every notification type that groups this way, other extensions' included, because it replaces the name wherever a notification shows it. Who counts depends on what the notification is about:
  - **a post** (likes, replies, mentions): everyone who ever reacted to it;
  - **a discussion** (new posts in a discussion you follow, private discussion replies, new posts in a tag): only the batch you haven't read yet. Once read, the entry names just its latest sender, as Flarum does. A discussion followed for years doesn't turn into "Anna and 14 others posted".
- **A bell that opens instantly:** when you have unread notifications, the list is fetched quietly a moment after the page settles (only in a visible tab), so opening the bell shows it at once and then refreshes it in place. The prefetch does not count as opening the list: the bell keeps its "new" state, on this device and your others, until you actually open it.
- **Counts that match the list:** the bell counts entries, not stored notifications. Five likes on one post show **1** (Flarum shows 5), and reading that entry takes the count to 0, where Flarum would take it to 4.

Everyone in a group is loaded with one query per page of notifications; each entry carries only the names it shows, and the full list loads when you open it. The counts are cached, and follow at once when a notification arrives, is read, is withdrawn (a like taken back) or goes away with its deleted post or discussion. Flarum's own count lags up to five minutes after deletions.

Known limit: when a new like arrives live (realtime) on a post that already has an unread entry, the bell may count it as a new entry until the next page load.

## Install

```sh
composer require ekumanov/flarum-ext-grouped-notifications
php flarum extension:enable ekumanov-grouped-notifications
```

No migrations, no settings.

## Tests

```sh
DB_DRIVER=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=flarum_test DB_USERNAME=root DB_PASSWORD=root composer test:setup
composer test
```

## License

MIT
