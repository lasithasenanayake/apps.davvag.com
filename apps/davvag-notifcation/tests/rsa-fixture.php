<?php
$options=['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA];
$config=getenv('OPENSSL_CONF');if(!$config&&PHP_OS_FAMILY==='Windows')$config=dirname(BASE_PATH,2).'/apache/conf/openssl.cnf';if($config)$options['config']=$config;
$private=openssl_pkey_new($options);if(!$private)throw new RuntimeException('Fixture RSA generation unavailable; configure OPENSSL_CONF.');
$csr=openssl_csr_new(['commonName'=>'sns.fixture.invalid'],$private,$options);$cert=openssl_csr_sign($csr,null,$private,1,$options);if(!$cert||!openssl_x509_export($cert,$pem))throw new RuntimeException('Fixture certificate generation unavailable.');
return [$private,$pem];
