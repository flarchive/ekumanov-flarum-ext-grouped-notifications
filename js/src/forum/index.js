import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import Notification from 'flarum/forum/components/Notification';
import username from 'flarum/common/helpers/username';

import GroupSendersModal from './components/GroupSendersModal';
import { extendListState, schedulePrefetch } from './prefetch';

export { default as extend } from './extend';

/**
 * "Anna", "Anna and Bob", "Anna, Bob and Carl", "Anna, Bob and 3 others".
 * The "others" part opens the full list.
 */
function senderNames(notification) {
  const users = (notification.groupSenders() || []).filter(Boolean);
  const count = notification.groupSenderCount() || users.length;

  if (count < 2 || users.length < 2) return null;

  const openList = (e) => {
    e.preventDefault();
    e.stopPropagation();
    app.modal.show(GroupSendersModal, { notification });
  };

  const t = (key, params) => app.translator.trans('ekumanov-grouped-notifications.forum.names.' + key, params);

  let names;

  if (count === 2) {
    names = t('two', { first: username(users[0]), second: username(users[1]) });
  } else if (count === 3 && users.length >= 3) {
    names = t('three', { first: username(users[0]), second: username(users[1]), third: username(users[2]) });
  } else {
    names = t('many', {
      first: username(users[0]),
      second: username(users[1]),
      others: (
        <button type="button" className="GroupedNotifications-others" onclick={openList}>
          {t('others', { count: count - 2 })}
        </button>
      ),
    });
  }

  return <span className="GroupedNotifications-names">{names}</span>;
}

/**
 * Swap the first `span.username` in a rendered tree for `replacement`.
 * Every notification type renders its sender through the translator's
 * {username} placeholder, which becomes that span, so this works for all of
 * them (likes, replies, renames, extensions' own types) without knowing any.
 */
function replaceUsername(children, replacement) {
  let done = false;

  const walk = (node) => {
    if (done || node == null || typeof node !== 'object') return node;

    if (Array.isArray(node)) return node.map(walk);

    const className = node.attrs?.className || node.attrs?.class || '';

    if (node.tag === 'span' && String(className).split(/\s+/).includes('username')) {
      done = true;
      return replacement;
    }

    if (Array.isArray(node.children)) {
      node.children = node.children.map(walk);
    }

    return node;
  };

  const result = walk(children);

  return done ? result : children;
}

app.initializers.add('ekumanov-grouped-notifications', () => {
  extendListState();
  schedulePrefetch();

  // Every notification type overrides content(), but none overrides view(),
  // which hands content() to the list item as `attrs.content`.
  extend(Notification.prototype, 'view', function (vdom) {
    if (!vdom?.attrs?.content) return;

    const names = senderNames(this.attrs.notification);

    if (names) vdom.attrs.content = replaceUsername(vdom.attrs.content, names);
  });
});
