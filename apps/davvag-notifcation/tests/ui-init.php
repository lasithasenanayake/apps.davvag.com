<?php
require __DIR__.'/bootstrap.php';
echo json_encode(['domain'=>DATASTORE_DOMAIN,'tenant'=>TENANT_RESOURCE_LOCATION,'keyFile'=>getenv('DAVVAG_NOTIFICATION_KEY_FILE'),'privateDirectory'=>sys_get_temp_dir().'/davvag-notification-private-fixture-'.substr(hash('sha256',DATASTORE_DOMAIN),0,12)]);
