import app from 'flarum/forum/app';
import Modal from 'flarum/common/components/Modal';
import Link from 'flarum/common/components/Link';
import Avatar from 'flarum/common/components/Avatar';
import username from 'flarum/common/helpers/username';

/**
 * Everyone behind a grouped notification. Lists the users the server sent
 * (newest first); if the group is larger than that, says how many more.
 */
export default class GroupSendersModal extends Modal {
  className() {
    return 'GroupedNotifications-Modal Modal--small';
  }

  title() {
    return app.translator.trans('ekumanov-grouped-notifications.forum.modal.title', { count: this.attrs.count });
  }

  content() {
    const users = this.attrs.users || [];
    const more = Math.max(0, (this.attrs.count || 0) - users.length);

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
        {more > 0 && (
          <p className="GroupedNotifications-Modal-more">
            {app.translator.trans('ekumanov-grouped-notifications.forum.modal.more', { count: more })}
          </p>
        )}
      </div>
    );
  }
}
