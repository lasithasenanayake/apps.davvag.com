<?php
/** Trusted PHP producer entry point. There is no browser send/enqueue route. */
require_once PLUGIN_PATH.'/sossdata/SOSSData.php';
require_once TENANT_RESOURCE_LOCATION.'/apps/davvag-notifcation/lib/bootstrap.php';
if(!class_exists('NotificationQueue',false))class_alias(\davvag_notification\NotificationQueue::class,'NotificationQueue');
if(!class_exists('NotificationContext',false))class_alias(\davvag_notification\Context::class,'NotificationContext');
