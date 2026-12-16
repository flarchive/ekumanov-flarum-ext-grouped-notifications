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
 * Caching: the grouped count is too slow to run on every request (25-140 ms
 * on a real forum), so it is cached under a key built from a cheap, uncached
 * signal: how many unread rows the user has and the newest one's id (one
 * indexed query, about 1 ms). Any row arriving, being read, withdrawn
 * (likes taken back, mentions edited out) or deleted with its post or
 * discussion changes the signal, so the count follows at once. Core's own
 * cached row count can't be the signal: core clears it when a notification
 * is sent or read, but not when one is withdrawn or deleted, so after a
 * deletion it stays wrong for up to five minutes.
 *
 * Still up to TTL behind: a post or discussion being hidden, which changes
 * what the user may see without touching their notifications.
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
        [$rows, $newest, $sum] = $this->signal($user);

        if ($rows === 0) {
            return 0;
        }

        return (int) $this->cache->remember(
            "grouped-notifications.{$user->id}.unread.$rows.$newest.$sum",
            self::TTL,
            fn () => $this->countGroups($user, false)
        );
    }

    public function new(User $user): int
    {
        [$rows, $newest, $sum] = $this->signal($user);

        if ($rows === 0) {
            return 0;
        }

        $seen = $user->read_notifications_at?->getTimestamp() ?? 0;

        return (int) $this->cache->remember(
            "grouped-notifications.{$user->id}.new.$rows.$newest.$sum.$seen",
            self::TTL,
            fn () => $this->countGroups($user, true)
        );
    }

    /**
     * Unread, not withdrawn rows: how many, the newest id, and the sum of the
     * ids. Count and newest alone can repeat for a different set (withdraw
     * row 1, restore row 2: NotificationSyncer restores old rows), so the sum
     * tells such sets apart; ids are in the index, so it is just as cheap.
     * Served from core's (user_id, is_deleted, read_at, type) index.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    protected function signal(User $user): array
    {
        $row = $this->db->table('notifications')
            ->where('user_id', $user->id)
            ->where('is_deleted', false)
            ->whereNull('read_at')
            ->selectRaw('count(*) as aggregate, coalesce(max(id), 0) as newest, coalesce(sum(id), 0) as total')
            ->first();

        return [(int) $row->aggregate, (int) $row->newest, (int) $row->total];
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
