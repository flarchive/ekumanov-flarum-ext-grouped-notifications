import Extend from 'flarum/common/extenders';
import NotificationModel from 'flarum/common/models/Notification';

export default [new Extend.Model(NotificationModel).hasMany('groupSenders').attribute('groupSenderCount')];
