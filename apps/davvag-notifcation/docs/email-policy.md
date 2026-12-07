# Automatic email and sender blocks

Email from trusted services sends by default. This includes Events invitations and greetings from new organizer profiles. Administrators do not approve every email or create a policy record for each organizer. Source services still authorize the sender and record recipient permission.

In **Notifications ? Policy ? Email sending**, enter the organizer/profile ID and select **Blocked** or **Allowed**. Save the status; the reason is optional and a default audit reason is recorded when blank. **History ? Inspect ? Manage sender / profile** opens the form with the correct profile ID. The sender blocklist supports paging and an Unblock sender button. These actions require a sysadmin session and CSRF protection.

A sender block is checked at enqueue and immediately before the transport submission boundary. It stops future emails and queued emails that have not started submission. An email already submitted to SMTP cannot be recalled. Unblocking permits future emails; it does not resend previously blocked work. Older explicit organizer revocations and owner suspensions also remain effective until unblocked. Recipient/event/message-specific blocks and opt-outs are independent and are not cleared by unblocking a sender.

After deploying, the next unpaused worker or email cron run rechecks existing Events email review holds in bounded batches. Eligible messages keep their original IDs and proceed without manual approval. It does not replay cancelled, expired, blocked, uncertain, completed or already-submitted messages. Dispatch still validates current publication, ownership, recipient contact/permission and invitation tokens. SMTP settings, the dispatch pause, provider enablement, quotas and recipient cooldowns remain unchanged.

Recipient suppressions, hard bounces, abuse complaints, and verified consent requirements on SMS/WhatsApp/Messenger are retained. Ordinary links within escaped email message text no longer trigger per-message email review. Typed URL fields and the trusted public invitation address still use the existing URL validation. Encryption keys and existing provider configuration are unchanged.
