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
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use WeakMap;

/**
 * Who is behind a grouped notification.
 *
 * Flarum stores one notification per sender (three likes = three rows), but
 * the list shows one entry per (type, subject): the newest row. This finds
 * everyone in that entry's group, newest first, with the same rules the list
 * uses (the recipient's own, not withdrawn), so the names always match the
 * entry they are shown on.
 */
class GroupSenders
{
    /** At most this many users go into the payload; the total is sent too. */
    public const LIMIT = 30;

    /** @var WeakMap<Notification, array{users: User[], count: int}> */
    protected WeakMap $resolved;

    public function __construct(
        protected ConnectionInterface $db
    ) {
        // Keyed by the model object: this service outlives a request in tests
        // and workers, and each request loads its own models.
        $this->resolved = new WeakMap();
    }

    /**
     * Resolve the groups of a whole page of notifications in two queries.
     *
     * @param iterable<Notification> $notifications
     */
    public function preload(User $actor, iterable $notifications): void
    {
        $pending = [];

        foreach ($notifications as $notification) {
            if ($notification instanceof Notification && ! isset($this->resolved[$notification]) && $notification->subject_id !== null) {
                $pending[] = $notification;
            }
        }

        if (! $pending) {
            return;
        }

        $rows = $this->db->table('notifications')
            ->where('user_id', $actor->id)
            ->where('is_deleted', false)
            ->whereNotNull('from_user_id')
            ->where(function (Builder $q) use ($pending) {
                foreach ($pending as $notification) {
                    $q->orWhere(fn (Builder $q) => $q
                        ->where('type', $notification->type)
                        ->where('subject_id', $notification->subject_id));
                }
            })
            ->groupBy('type', 'subject_id', 'from_user_id')
            ->select('type', 'subject_id', 'from_user_id')
            ->selectRaw('MAX(id) as latest')
            ->orderByDesc('latest')
            ->get();

        $groups = [];

        foreach ($rows as $row) {
            $groups[$row->type."\0".$row->subject_id][] = (int) $row->from_user_id;
        }

        $shownIds = [];

        foreach ($groups as $ids) {
            array_push($shownIds, ...array_slice($ids, 0, self::LIMIT));
        }

        $users = $shownIds
            ? User::query()->whereIn('id', array_unique($shownIds))->get()->keyBy('id')
            : collect();

        foreach ($pending as $notification) {
            $ids = $groups[$notification->type."\0".$notification->subject_id] ?? [];

            $this->resolved[$notification] = [
                'users' => array_values(array_filter(array_map(
                    fn (int $id) => $users->get($id),
                    array_slice($ids, 0, self::LIMIT)
                ))),
                'count' => count($ids),
            ];
        }
    }

    /**
     * @return array{users: User[], count: int}
     */
    public function for(Notification $notification): array
    {
        if (! isset($this->resolved[$notification])) {
            // A single notification (Show endpoint, realtime push).
            $user = $notification->user ?? User::find($notification->user_id);

            if ($user) {
                $this->preload($user, [$notification]);
            }
        }

        return $this->resolved[$notification] ?? ['users' => [], 'count' => 0];
    }
}
