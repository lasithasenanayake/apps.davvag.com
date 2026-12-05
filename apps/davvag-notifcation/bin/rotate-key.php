<?php
require __DIR__.'/bootstrap.php';
use davvag_notification\{Support,Store,KeySetup};
$limit=isset($argv[1])?Support::integer($argv[1],1,1000):100;$changed=0;
Store::scope(function()use($limit,&$changed){$scanned=0;do{$batch=KeySetup::reencrypt(min(100,$limit-$scanned));$changed+=$batch['reencrypted'];$scanned+=$batch['scanned'];}while($batch['moreMayRemain']&&$scanned<$limit);});

echo Support::json(['reencrypted'=>$changed,'identityKey'=>'must remain stable','oldKeys'=>'retain until every stored ciphertext and 90-day public token has expired or migrated']).PHP_EOL;
