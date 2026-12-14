import app from 'flarum/forum/app';
import Modal from 'flarum/common/components/Modal';
import Link from 'flarum/common/components/Link';
import Avatar from 'flarum/common/components/Avatar';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import username from 'flarum/common/helpers/username';

/** The most users the server sends for one group (GroupSenders::LIMIT). */
const LIMIT = 30;

/**
 * Everyone behind a grouped notification, newest first. The list entry only
 * carries the few names its sentence shows, so the full list is fetched
 * here, when someone asks for it. If the group is larger than the server
 * sends, says how many more.
 */
export default class GroupSendersModal extends Modal {
  oninit(vnode) {
    super.oninit(vnode);

    this.loading = this.users().length < Math.min(this.count(), LIMIT);

    if (this.loading) {
      app.store
        .find('notifications', this.attrs.notification.id())
        .catch(() => {})
        .finally(() => {
          this.loading = false;
          m.redraw();
        });
    }
  }

  className() {
    return 'GroupedNotifications-Modal Modal--small';
  }

  title() {
    return app.translator.trans('ekumanov-grouped-notifications.forum.modal.title', { count: this.count() });
  }

  users() {
    return (this.attrs.notification.groupSenders() || []).filter(Boolean);
  }

  count() {
    const notification = this.attrs.notification;

    return notification.groupSenderCount() || this.users().length;
  }

  content() {
    const users = this.users();
    const more = this.loading ? 0 : Math.max(0, this.count() - users.length);

    return (
      <div className="Modal-body">
        <ul className="GroupedNotifications-Modal-list">
          {users.map((user) => (
            <li>
              <Link href={app.route.user(user)} onclick={() => app.modal.close()}>
                <Avatar user={user} /> {username(user)}
              </Link>
            </li>
          ))}
        </ul>
        {this.loading && <LoadingIndicator display="block" size="small" />}
        {more > 0 && (
          <p className="GroupedNotifications-Modal-more">
            {app.translator.trans('ekumanov-grouped-notifications.forum.modal.more', { count: more })}
          </p>
        )}
      </div>
    );
  }
}
