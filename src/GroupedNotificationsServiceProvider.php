<?php

/*
 * This file is part of ekumanov/flarum-ext-grouped-notifications.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\GroupedNotifications;

use Flarum\Foundation\AbstractServiceProvider;

class GroupedNotificationsServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        // One instance, so the page the Index endpoint preloads is the page
        // the fields read. Without it, every resolve() built a fresh service
        // with an empty cache and each entry ran its own queries.
        $this->container->singleton(GroupSenders::class);
    }
}
