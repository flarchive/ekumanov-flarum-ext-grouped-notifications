<?php

/*
 * This file is part of ekumanov/flarum-ext-grouped-notifications.
 *
 * For detailed copyright and license information, please view the
 * LICENSE file that was distributed with this source code.
 */

namespace Ekumanov\GroupedNotifications\Api;

use Flarum\Api\Context;

/**
 * Lets the forum prefetch the notification list without marking it seen.
 *
 * Listing notifications counts as opening the list: core stamps the user's
 * read_notifications_at, which zeroes the "new" count (the bell's red state)
 * on every device. A prefetch made while the page loads must not do that, or
 * the signal would vanish before anyone looked. A request carrying
 * `groupedPeek=1` puts the stamp back the way it was. The real open, a second
 * request without the flag, then marks the list seen as usual.
 *
 * Runs after core's own before hook, which has already saved the new stamp.
 */
class PeekWithoutSeeing
{
    public const PARAM = 'groupedPeek';

    public function __invoke(Context $context): void
    {
        if (! filter_var($context->request->getQueryParams()[self::PARAM] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $actor = $context->getActor();
        $previous = $actor->getPrevious();

        // Nothing changed (same second as the previous stamp): nothing to undo.
        if (! array_key_exists('read_notifications_at', $previous)) {
            return;
        }

        // A plain query: putting a timestamp back is not a user edit, and
        // should fire no model events. Only if the stamp is still the one core
        // just wrote: a real open in another tab in the meantime must win.
        $actor->newQuery()->whereKey($actor->getKey())
            ->where('read_notifications_at', $actor->getAttributes()['read_notifications_at'])
            ->update(['read_notifications_at' => $previous['read_notifications_at']]);

        $actor->setRawAttributes(
            ['read_notifications_at' => $previous['read_notifications_at']] + $actor->getAttributes(),
            true
        );
    }
}
