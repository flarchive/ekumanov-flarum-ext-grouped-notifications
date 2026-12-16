<?php

/*
 * This file is part of ekumanov/flarum-ext-grouped-notifications.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\GroupedNotifications\Tests\integration;

use Carbon\Carbon;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;

/**
 * Alice (2) wrote posts 1 and 2. Post 1 was liked by bob, carl, dana and
 * erin (erin then unliked: withdrawn); post 2 by bob. Bob also has a like
 * notification of his own on post 1 (from carl), which is not Alice's.
 */
class GroupedNotificationsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected const ALICE = 2;
    protected const BOB = 3;
    protected const CARL = 4;
    protected const DANA = 5;
    protected const ERIN = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-likes', 'ekumanov-grouped-notifications');

        $at = fn (int $minutes) => Carbon::parse('2026-07-01 12:00:00')->addMinutes($minutes);
        $like = fn (int $id, int $to, int $from, int $post, int $minute, array $extra = []) => array_merge([
            'id' => $id, 'user_id' => $to, 'from_user_id' => $from, 'type' => 'postLiked',
            'subject_id' => $post, 'data' => null, 'created_at' => $at($minute), 'is_deleted' => 0,
        ], $extra);

        $this->prepareDatabase([
            User::class => [
                ['id' => self::ALICE, 'username' => 'alice', 'email' => 'alice@machine.local', 'is_email_confirmed' => 1],
                ['id' => self::BOB, 'username' => 'bob', 'email' => 'bob@machine.local', 'is_email_confirmed' => 1],
                ['id' => self::CARL, 'username' => 'carl', 'email' => 'carl@machine.local', 'is_email_confirmed' => 1],
                ['id' => self::DANA, 'username' => 'dana', 'email' => 'dana@machine.local', 'is_email_confirmed' => 1],
                ['id' => self::ERIN, 'username' => 'erin', 'email' => 'erin@machine.local', 'is_email_confirmed' => 1],
            ],
            'discussions' => [
                ['id' => 1, 'title' => 'D', 'user_id' => self::ALICE, 'created_at' => $at(0), 'last_posted_at' => $at(0),
                    'comment_count' => 2, 'last_post_number' => 2, 'first_post_id' => 1],
            ],
            'posts' => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => self::ALICE, 'type' => 'comment', 'content' => '<t><p>one</p></t>', 'number' => 1, 'created_at' => $at(0)],
                ['id' => 2, 'discussion_id' => 1, 'user_id' => self::ALICE, 'type' => 'comment', 'content' => '<t><p>two</p></t>', 'number' => 2, 'created_at' => $at(0)],
            ],
            'notifications' => [
                $like(1, self::ALICE, self::BOB, 1, 1),
                $like(2, self::ALICE, self::CARL, 1, 2),
                $like(3, self::ALICE, self::ERIN, 1, 3, ['is_deleted' => 1]),
                $like(4, self::ALICE, self::DANA, 1, 4),
                $like(5, self::ALICE, self::BOB, 2, 5),
                $like(6, self::BOB, self::CARL, 1, 6),
            ],
        ]);
    }

    protected function json(string $method, string $path, int $as, array $body = []): array
    {
        $response = $this->send($this->request($method, $path, array_filter(['authenticatedAs' => $as, 'json' => $body ?: null])));

        $this->assertLessThan(300, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true) ?? [];
    }

    protected function senderNames(array $document, string $notificationId): array
    {
        $entry = collect($document['data'])->firstWhere('id', $notificationId);
        $users = collect($document['included'] ?? [])->where('type', 'users')->keyBy('id');

        return array_map(
            fn ($ref) => $users[$ref['id']]['attributes']['username'],
            $entry['relationships']['groupSenders']['data']
        );
    }

    public function test_the_list_entry_names_everyone_in_its_group_newest_first(): void
    {
        $document = $this->json('GET', '/api/notifications', self::ALICE);

        // One entry per post: the newest row of each group.
        $this->assertEqualsCanonicalizing(['4', '5'], array_column($document['data'], 'id'));

        $post1 = collect($document['data'])->firstWhere('id', '4');
        $this->assertSame(3, $post1['attributes']['groupSenderCount']);
        // Erin withdrew her like; Bob's own notifications are not Alice's.
        $this->assertSame(['dana', 'carl', 'bob'], $this->senderNames($document, '4'));

        $post2 = collect($document['data'])->firstWhere('id', '5');
        $this->assertSame(1, $post2['attributes']['groupSenderCount']);
        $this->assertSame(['bob'], $this->senderNames($document, '5'));
    }

    public function test_a_single_notification_carries_its_group_too(): void
    {
        $document = $this->json('PATCH', '/api/notifications/4', self::ALICE, [
            'data' => ['type' => 'notifications', 'id' => '4', 'attributes' => ['isRead' => true]],
        ]);

        $this->assertSame(3, $document['data']['attributes']['groupSenderCount']);
    }

    public function test_counts_are_in_entries_not_rows(): void
    {
        // Core would say 4 (rows): 3 on post 1, 1 on post 2.
        $attributes = $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes'];

        $this->assertSame(2, $attributes['unreadNotificationCount']);
        $this->assertSame(2, $attributes['newNotificationCount']);
    }

    public function test_reading_one_entry_takes_one_off(): void
    {
        $this->json('PATCH', '/api/notifications/4', self::ALICE, [
            'data' => ['type' => 'notifications', 'id' => '4', 'attributes' => ['isRead' => true]],
        ]);

        $attributes = $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes'];

        $this->assertSame(1, $attributes['unreadNotificationCount']);
    }

    public function test_new_count_only_covers_entries_since_the_list_was_opened(): void
    {
        // Seen after the likes on post 1 but before the one on post 2.
        $this->database()->table('users')->where('id', self::ALICE)->update(['read_notifications_at' => '2026-07-01 12:04:30']);

        $attributes = $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes'];

        $this->assertSame(2, $attributes['unreadNotificationCount']);
        $this->assertSame(1, $attributes['newNotificationCount']);
    }

    public function test_a_new_like_on_the_same_post_does_not_add_an_entry(): void
    {
        $this->assertSame(2, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['unreadNotificationCount']);

        // Erin likes again. Core clears its cached row count when it sends a
        // notification, which is what moves our cache key; do the same here.
        $this->database()->table('notifications')->where('id', 3)->update(['is_deleted' => 0, 'created_at' => '2026-07-01 12:10:00']);
        $this->app()->getContainer()->make('cache.store')->forget('user.'.self::ALICE.'.unread_notification_count');

        $this->assertSame(2, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['unreadNotificationCount']);
        $entries = collect($this->json('GET', '/api/notifications', self::ALICE)['data']);
        $this->assertSame(4, $entries->firstWhere('id', '4')['attributes']['groupSenderCount']);
    }

    public function test_deleting_a_post_takes_its_entry_off_the_count(): void
    {
        $this->assertSame(2, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['unreadNotificationCount']);

        // Core deletes the post's notifications with a plain query and leaves
        // its cached row counts as they were.
        $this->json('DELETE', '/api/posts/2', 1);

        $attributes = $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes'];
        $this->assertSame(1, $attributes['unreadNotificationCount']);
        $this->assertSame(1, $attributes['newNotificationCount']);
    }

    public function test_a_withdrawn_notification_leaves_the_count_at_once(): void
    {
        $this->assertSame(2, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['unreadNotificationCount']);

        // Bob unlikes post 2: NotificationSyncer flags the row with a plain
        // update, again without touching core's cached counts.
        $this->database()->table('notifications')->where('id', 5)->update(['is_deleted' => 1]);

        $this->assertSame(1, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['unreadNotificationCount']);
    }

    public function test_a_different_unread_set_with_the_same_size_and_newest_row_is_recounted(): void
    {
        // All of alice's unread likes on post 1: one entry.
        $this->database()->table('notifications')->where('id', 5)->update(['subject_id' => 1]);
        $this->assertSame(1, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['unreadNotificationCount']);

        // Bob unlikes (row 1 withdrawn) and an old row is restored on post 2:
        // still 4 unread rows with newest id 5, but now two entries.
        $this->database()->table('notifications')->where('id', 1)->update(['is_deleted' => 1]);
        $this->database()->table('notifications')->where('id', 3)->update(['is_deleted' => 0, 'subject_id' => 2]);

        $this->assertSame(2, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['unreadNotificationCount']);
    }

    /**
     * A discussion is an ongoing stream: years of read notifications about it
     * are not one group.
     */
    protected function renamed(int $id, int $from, int $minute, bool $read): array
    {
        $at = Carbon::parse('2026-07-01 12:00:00')->addMinutes($minute);

        return [
            'id' => $id, 'user_id' => self::ALICE, 'from_user_id' => $from, 'type' => 'discussionRenamed',
            'subject_id' => 1, 'data' => json_encode(['postNumber' => 1]), 'created_at' => $at,
            'read_at' => $read ? $at : null, 'is_deleted' => 0,
        ];
    }

    public function test_a_discussion_entry_names_only_its_unread_batch(): void
    {
        $this->database()->table('notifications')->insert([
            $this->renamed(20, self::BOB, 20, true),
            $this->renamed(21, self::CARL, 21, true),
            $this->renamed(22, self::DANA, 22, false),
            $this->renamed(23, self::ERIN, 23, false),
        ]);

        $document = $this->json('GET', '/api/notifications', self::ALICE);
        $entry = collect($document['data'])->firstWhere('id', '23');

        // Bob and Carl were read long ago; only Erin and Dana are new.
        $this->assertSame(2, $entry['attributes']['groupSenderCount']);
        $this->assertSame(['erin', 'dana'], $this->senderNames($document, '23'));
    }

    public function test_a_read_discussion_entry_names_only_its_own_sender(): void
    {
        $this->database()->table('notifications')->insert([
            $this->renamed(20, self::BOB, 20, true),
            $this->renamed(21, self::CARL, 21, true),
            $this->renamed(22, self::DANA, 22, true),
        ]);

        $document = $this->json('GET', '/api/notifications', self::ALICE);

        $this->assertSame(1, collect($document['data'])->firstWhere('id', '22')['attributes']['groupSenderCount']);
        $this->assertSame(['dana'], $this->senderNames($document, '22'));
    }

    public function test_the_list_carries_a_preview_and_the_entry_carries_everyone(): void
    {
        $this->database()->table('notifications')->insert([
            'id' => 30, 'user_id' => self::ALICE, 'from_user_id' => self::ERIN, 'type' => 'postLiked',
            'subject_id' => 1, 'data' => null, 'created_at' => Carbon::parse('2026-07-01 12:07:00'), 'is_deleted' => 0,
        ]);

        // The bell's list: only the names the sentence shows, but the full count.
        $list = $this->json('GET', '/api/notifications', self::ALICE);
        $this->assertSame(4, collect($list['data'])->firstWhere('id', '30')['attributes']['groupSenderCount']);
        $this->assertSame(['erin', 'dana', 'carl'], $this->senderNames($list, '30'));

        // "3 others" opened: the single entry carries everyone.
        $one = $this->json('GET', '/api/notifications/30', self::ALICE);
        $one['data'] = [$one['data']];
        $this->assertSame(['erin', 'dana', 'carl', 'bob'], $this->senderNames($one, '30'));
    }

    public function test_the_list_finds_every_group_in_one_query(): void
    {
        $db = $this->database();
        $db->enableQueryLog();

        $document = $this->json('GET', '/api/notifications', self::ALICE);

        $this->assertCount(2, $document['data']);

        $senderQueries = array_filter($db->getQueryLog(), fn ($q) => str_contains($q['query'], 'as latest'));
        $this->assertCount(1, $senderQueries);
    }

    protected function listNotifications(array $query): array
    {
        $response = $this->send(
            $this->request('GET', '/api/notifications', ['authenticatedAs' => self::ALICE])->withQueryParams($query)
        );

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true);
    }

    protected function seenAt(): ?string
    {
        return $this->database()->table('users')->where('id', self::ALICE)->value('read_notifications_at');
    }

    public function test_a_prefetch_lists_the_notifications_without_marking_them_seen(): void
    {
        $this->database()->table('users')->where('id', self::ALICE)->update(['read_notifications_at' => '2026-07-01 12:04:30']);

        $document = $this->listNotifications(['groupedPeek' => '1']);

        // The list itself is the same...
        $this->assertEqualsCanonicalizing(['4', '5'], array_column($document['data'], 'id'));
        // ...but the bell still has its new entry, here and on every device.
        $this->assertSame('2026-07-01 12:04:30', $this->seenAt());
        $this->assertSame(1, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['newNotificationCount']);
    }

    public function test_a_prefetch_leaves_a_never_opened_list_unseen(): void
    {
        $this->listNotifications(['groupedPeek' => '1']);

        $this->assertNull($this->seenAt());
    }

    public function test_opening_the_list_still_marks_it_seen(): void
    {
        $this->listNotifications(['groupedPeek' => '0']);

        $this->assertNotNull($this->seenAt());
        $this->assertSame(0, $this->json('GET', '/api/users/'.self::ALICE, self::ALICE)['data']['attributes']['newNotificationCount']);
    }
}
