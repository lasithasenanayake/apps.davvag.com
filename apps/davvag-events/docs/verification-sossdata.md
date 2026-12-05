# SOSSData storage verification

Verified on 2026-12-05 with PHP 8.5.13 and the configured local MySQL service. All database integration suites used randomly named isolated datastores and removed them afterward. Provider operations in the main suite used test transports.

| Suite | Passed checks |
| --- | ---: |
| run.php | 74 |
| occasion_access_test.php | 83 |
| deployment_test.php | 7 |
| storage_test.php | 18 |
| admin_settings_test.php | 34 |
| fonts_test.php | 32 |
| template_credit_integration_test.php | 9 |
| datastore_failure_test.php | 18 |
| diagnostics_test.php | 7 |
| Total | 282 |

The MySQL connector SQL type tests also passed, including large object field capacity and safe widening checks. Changed PHP files passed syntax checks.

Verified fresh database/table creation through SOSSData with zero routines; event and settings revision conflicts; rollback of a new event when a uniqueness projection collides; rollback after an earlier successful CRUD call; slug release on rename; JSON exceeding 64 KB; conditional field validation; exact concurrent rate limits; concurrent settings writes; and existing simultaneous seat, checkout, check-in, fulfillment and worker claims.

Events runtime services, libraries and CLI tools contain no MySQLi/PDO access, ExecuteRaw calls or procedure calls. The old procedure raw-query schemas and table migration SQL were removed. Existing installed routines and migration history are unused and were not dropped from the live datastore. Deploy the matching framework changes with the app and tenant schemas; transactions and conditional updates currently require the phpmysql adapter and InnoDB.
