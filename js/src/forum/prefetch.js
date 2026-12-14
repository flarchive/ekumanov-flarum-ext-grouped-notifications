import app from 'flarum/forum/app';
import { override } from 'flarum/common/extend';
import NotificationListState from 'flarum/forum/states/NotificationListState';

/**
 * Prefetch the notification list once the page has settled, so the bell
 * opens instantly.
 *
 * Listing notifications normally counts as opening the list (the server
 * stamps it seen, which clears the bell's "new" state everywhere), so the
 * prefetch asks the server to leave it unseen (`groupedPeek=1`). When the
 * reader then opens the bell, the prefetched entries show at once and the
 * ordinary request runs in the background: it marks the list seen, exactly as
 * an open always has, and swaps in fresh results.
 *
 * Only for members with something unread (that is when people open the
 * bell), once per page load, and never in a way that can show an error.
 */

/** Wait this long after the page's load event, then for an idle moment. */
const SETTLE_MS = 1500;

function prefetch() {
  const user = app.session?.user;
  const state = app.notifications;

  if (!user || !state || !user.unreadNotificationCount()) return;
  if (state.hasItems() || state.isLoading() || state.groupedPeek) return;

  const newCount = user.newNotificationCount() || 0;

  const promise = app.store
    .find('notifications', { groupedPeek: 1, page: { total: 0 } }, undefined, { errorHandler() {} })
    .then((results) => {
      // A real load got there first (the bell's own load waits for this
      // promise, so that only happens if something else loaded the list).
      if (state.hasItems()) return;

      // What PaginatedListState.loadPage records about the first page.
      state.pageSize = state.pageSize || results.payload?.meta?.perPage || 20;
      state.totalItems = state.totalItems || results.payload?.meta?.page?.total || null;

      state.pages = [];
      state.parseResults(1, results);
    })
    .catch(() => {});

  state.groupedPeek = { promise, newCount };
}

/** A tab in the background waits until it is shown: it may never be. */
function whenVisible(callback) {
  if (!document.hidden) return callback();

  const onChange = () => {
    if (document.hidden) return;
    document.removeEventListener('visibilitychange', onChange);
    callback();
  };

  document.addEventListener('visibilitychange', onChange);
}

export function schedulePrefetch() {
  const run = () =>
    setTimeout(() => {
      whenVisible(() => {
        if (window.requestIdleCallback) window.requestIdleCallback(prefetch, { timeout: 3000 });
        else prefetch();
      });
    }, SETTLE_MS);

  if (document.readyState === 'complete') run();
  else window.addEventListener('load', run, { once: true });
}

export function extendListState() {
  // The list never shows a total; it only follows the "next" link. Counting
  // every entry repeats the whole grouped query, so ask core to skip it.
  override(NotificationListState.prototype, 'requestParams', function (original) {
    const params = original() || {};

    return { ...params, page: { ...params.page, total: 0 } };
  });

  override(NotificationListState.prototype, 'load', function (original) {
    const peek = this.groupedPeek;

    if (!peek) return original();

    this.groupedPeek = null;

    return peek.promise.then(() => {
      const user = app.session.user;

      // Empty, failed, or something arrived since: load the usual way.
      if (!this.hasItems() || !user || (user.newNotificationCount() || 0) !== peek.newCount) {
        this.pages = [];
        this.location = { page: 1 };

        return original();
      }

      // Show what we have, then do what opening the list always did: mark
      // it seen (the request without groupedPeek) and refresh it in place.
      user.pushAttributes({ newNotificationCount: 0 });

      if (typeof this.revalidate === 'function') {
        this.revalidate().then(() => m.redraw());
      } else {
        this.refresh();
      }

      m.redraw();
    });
  });
}
