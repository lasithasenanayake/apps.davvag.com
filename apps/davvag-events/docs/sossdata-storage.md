# SOSSData storage

Events uses only SOSSData Query/Insert/Delete/UpdateIf/Transaction for persistence. There are no procedure calls, raw-query schemas, or application table-creation scripts. Deploy the app, four table JSON schemas and the matching framework version together. Run bin/install.php for permissions and the invitation template; SOSSData initializes storage as it is used.

Transactions initialize declared table schemas before BEGIN, then run checked CRUD on one connection. Failure throws and rolls back. Schema recovery is prohibited inside a transaction because MySQL DDL implicitly commits. Tables must use InnoDB. UpdateIf adds schema-validated equality conditions to the primary key update and returns affectedRows. The event/settings revision must match; zero affected rows is a conflict. The configured adapter must implement both operations.

An event aggregate and its uniqueness projections commit together. Primary keys on the projection hash protect credentials, allocations, payment identifiers and slugs. Connection IDs derive from tenant and owner. Rate counters conditionally replace the previous hits/expiry with bounded retries. Existing event and settings JSON remains readable; old installed routines are unused. No live database cleanup is required to switch the app.

The isolated deployment and storage tests assert schema creation without routines, large JSON, rollback, conflicts, and conditional rate counters. tests/run.php exercises simultaneous seats, checkout, check-in, fulfillment and job claims. Historical verification documents describe earlier releases; use this document for the current storage contract.
