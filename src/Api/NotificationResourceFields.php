<?php

/*
 * This file is part of ekumanov/flarum-ext-grouped-notifications.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\GroupedNotifications\Api;

use Ekumanov\GroupedNotifications\GroupSenders;
use Flarum\Api\Schema;
use Flarum\Notification\Notification;

class NotificationResourceFields
{
    public function __construct(
        protected GroupSenders $senders
    ) {
    }

    public function __invoke(): array
    {
        return [
            // Everyone in this entry's group, newest first (capped; see the count).
            Schema\Relationship\ToMany::make('groupSenders')
                ->type('users')
                ->includable()
                ->get(fn (Notification $notification) => $this->senders->for($notification)['users']),

            // How many distinct people are in the group in total.
            Schema\Integer::make('groupSenderCount')
                ->get(fn (Notification $notification) => $this->senders->for($notification)['count']),
        ];
    }
}
