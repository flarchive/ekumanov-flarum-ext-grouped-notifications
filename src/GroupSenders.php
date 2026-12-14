<?php

/*
 * This file is part of ekumanov/flarum-ext-grouped-notifications.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\GroupedNotifications;

use Flarum\Notification\Notification;
use Flarum\Post\Post;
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
 *
 * Which rows make up a group depends on the subject:
 * - A post (likes, replies, mentions): everyone who ever reacted to it, read
 *   or not. "Anna, Bob and 3 others liked your post" is the whole story.
 * - Anything else, mostly a discussion (new posts in a followed discussion,
 *   private discussion replies, new posts in a tag): an ongoing stream, so
 *   only the batch that is still unread. A read entry names just its own
 *   sender, as Flarum does. Otherwise a discussion followed for years reads
 *   "Anna and 14 others posted", summing up every visit since 2021.
 */
class GroupSenders
{
    /**
     * How many users a list entry carries: the most its sentence names
     * ("Anna, Bob and Carl"). The rest come from the Show endpoint when
     * someone opens the full list, so the bell's list stays small: a page of
     * popular posts would otherwise carry a few hundred user records.
     */
    public const PREVIEW = 3;

    /** At most this many users go into the full list; the total is sent too. */
    public const LIMIT = 30;

    /** @var WeakMap<Notification, array{users: User[], count: int, limit: int}> */
    protected WeakMap $resolved;

    public function __construct(
        protected ConnectionInterface $db
    ) {
        // Keyed by the model object: this service outlives a request in tests
        // and workers, and each request loads its own models.
        $this->resolved = new WeakMap();
    }

    /**
     * Resolve the groups of a whole page of notifications in two queries,
     * loading at most $limit users per group (the count is always the total).
     *
     * @param iterable<Notification> $notifications
     */
    public function preload(User $actor, iterable $notifications, int $limit = self::PREVIEW): void
    {
        $pending = [];

        foreach ($notifications as $notification) {
            if ($notification instanceof Notification
                && ($this->resolved[$notification]['limit'] ?? 0) < $limit
                && $notification->subject_id !== null) {
                $pending[] = $notification;
            }
        }

        if (! $pending) {
            return;
        }

        $settled = [];
        $queried = [];

        foreach ($pending as $notification) {
            if ($this->accumulates($notification) || $notification->read_at === null) {
                $queried[] = $notification;
            } else {
                $settled[] = $notification;
            }
        }

        $rows = ! $queried ? collect() : $this->db->table('notifications')
            ->where('user_id', $actor->id)
            ->where('is_deleted', false)
            ->whereNotNull('from_user_id')
            ->where(function (Builder $q) use ($queried) {
                foreach ($queried as $notification) {
                    $q->orWhere(fn (Builder $q) => $q
                        ->where('type', $notification->type)
                        ->where('subject_id', $notification->subject_id)
                        ->when(! $this->accumulates($notification), fn (Builder $q) => $q->whereNull('read_at')));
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

        // A read stream entry: its own sender only.
        foreach ($settled as $notification) {
            $groups[$notification->type."\0".$notification->subject_id] = $notification->from_user_id ? [(int) $notification->from_user_id] : [];
        }

        $shownIds = [];

        foreach ($groups as $ids) {
            array_push($shownIds, ...array_slice($ids, 0, $limit));
        }

        $users = $shownIds
            ? User::query()->whereIn('id', array_unique($shownIds))->get()->keyBy('id')
            : collect();

        foreach ($pending as $notification) {
            $ids = $groups[$notification->type."\0".$notification->subject_id] ?? [];

            $this->resolved[$notification] = [
                'users' => array_values(array_filter(array_map(
                    fn (int $id) => $users->get($id),
                    array_slice($ids, 0, $limit)
                ))),
                'count' => count($ids),
                'limit' => $limit,
            ];
        }
    }

    /**
     * Whether the group gathers every row ever sent about its subject: true
     * when the subject is a post.
     */
    protected function accumulates(Notification $notification): bool
    {
        $model = Notification::getSubjectModels()[$notification->type] ?? null;

        return $model !== null && is_a($model, Post::class, true);
    }

    /**
     * @return array{users: User[], count: int, limit: int}
     */
    public function for(Notification $notification): array
    {
        if (! isset($this->resolved[$notification])) {
            // A single notification outside the list (realtime push, the
            // Update endpoint): a preview, like the list.
            $user = $notification->user ?? User::find($notification->user_id);

            if ($user) {
                $this->preload($user, [$notification]);
            }
        }

        return $this->resolved[$notification] ?? ['users' => [], 'count' => 0, 'limit' => 0];
    }
}
