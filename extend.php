<?php

/*
 * This file is part of ekumanov/flarum-ext-grouped-notifications.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

use Ekumanov\GroupedNotifications\Api\NotificationResourceFields;
use Ekumanov\GroupedNotifications\Api\PeekWithoutSeeing;
use Ekumanov\GroupedNotifications\GroupedCounts;
use Ekumanov\GroupedNotifications\GroupedNotificationsServiceProvider;
use Ekumanov\GroupedNotifications\GroupSenders;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Extend;
use Flarum\User\User;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/resources/less/forum.less'),

    new Extend\Locales(__DIR__.'/resources/locale'),

    (new Extend\ServiceProvider())
        ->register(GroupedNotificationsServiceProvider::class),

    (new Extend\ApiResource(Resource\NotificationResource::class))
        ->fields(NotificationResourceFields::class)
        ->endpoint(Endpoint\Index::class, fn (Endpoint\Index $endpoint) => $endpoint
            ->addDefaultInclude(['groupSenders'])
            // A prefetch (groupedPeek=1) leaves the list unseen.
            ->before(PeekWithoutSeeing::class)
            // One query for the senders of every group on the page, instead
            // of one per entry; only the few names each entry shows.
            ->after(function (Context $context, $models) {
                resolve(GroupSenders::class)->preload($context->getActor(), $models);

                return $models;
            }))
        // The full list, fetched when someone opens "N others".
        ->endpoint(Endpoint\Show::class, fn (Endpoint\Show $endpoint) => $endpoint
            ->addDefaultInclude(['groupSenders'])
            ->after(function (Context $context, $model) {
                resolve(GroupSenders::class)->preload($context->getActor(), [$model], GroupSenders::LIMIT);

                return $model;
            })),

    // The list shows one entry per (type, subject), so count the same way:
    // three likes on one post are one unread notification, not three.
    (new Extend\ApiResource(Resource\UserResource::class))
        ->field('unreadNotificationCount', fn (Schema\Integer $field) => $field
            ->get(fn (User $user) => resolve(GroupedCounts::class)->unread($user)))
        ->field('newNotificationCount', fn (Schema\Integer $field) => $field
            ->get(fn (User $user) => resolve(GroupedCounts::class)->new($user))),
];
