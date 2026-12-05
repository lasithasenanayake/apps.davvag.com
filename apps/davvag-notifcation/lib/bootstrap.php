<?php
namespace davvag_notification;
if(is_file(dirname(__DIR__).'/vendor/autoload.php'))require_once dirname(__DIR__).'/vendor/autoload.php';
foreach(['Support','KeySetup','Defaults','Store','Templates','Settings','Policy','Queue','Providers','Worker','Webhooks','EventsBridge','Legacy','Cron','Admin','Maintenance'] as $file)require_once __DIR__.'/'.$file.'.php';
