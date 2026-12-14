<?php

/*
 * This file is part of ekumanov/flarum-ext-grouped-notifications.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\GroupedNotifications;

use Flarum\Notification\Notification;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Unread and new notification counts in entries (type + subject), the way
 * the list shows them, instead of in stored rows. Otherwise three likes on
 * one post show "3" on the bell for one entry, and reading that entry takes
 * only 1 off.
 *
 * Caching: core keeps its row counts cached and clears them whenever a
 * notification is sent, read or deleted, but fires no event we could listen
 * to. So the row count (cheap, cached by core) goes into our cache key: any
 * change core notices produces a new key. Zero rows means zero entries, with
 * no query at all.
 */
class GroupedCounts
{
    protected const TTL = 300;

    public function __construct(
        protected Cache $cache,
        protected ConnectionInterface $db
    ) {
    }

    public function unread(User $user): int
    {
        $rows = $user->getUnreadNotificationCount();

        if ($rows <= 1) {
            return $rows;
        }

        return (int) $this->cache->remember(
            "grouped-notifications.{$user->id}.unread.$rows",
            self::TTL,
            fn () => $this->countGroups($user, false)
        );
    }

    public function new(User $user): int
    {
        $rows = $user->getNewNotificationCount();

        if ($rows <= 1) {
            return $rows;
        }

        $seen = $user->read_notifications_at?->getTimestamp() ?? 0;

        return (int) $this->cache->remember(
            "grouped-notifications.{$user->id}.new.$rows.$seen",
            self::TTL,
            fn () => $this->countGroups($user, true)
        );
    }

    /**
     * Same filters as core's unread count, then one per (type, subject).
     */
    protected function countGroups(User $user, bool $onlyNew): int
    {
        $groups = Notification::query()
            ->where('user_id', $user->id)
            ->whereIn('type', $user->getAlertableNotificationTypes())
            ->whereNull('read_at')
            ->where('is_deleted', false)
            ->whereSubjectVisibleTo($user)
            ->when($onlyNew && $user->read_notifications_at, fn (Builder $q) => $q
                ->where('created_at', '>', $user->read_notifications_at))
            ->select('type', 'subject_id')
            ->groupBy('type', 'subject_id');

        return $this->db->query()->fromSub($groups->toBase(), 'grouped')->count();
    }
}
