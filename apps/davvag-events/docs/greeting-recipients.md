# Greeting recipients

Open an existing Greeting from My events. It opens at Review & share with **Send this greeting to more people**. Add each recipient's name and optional email. Leave **Use the main greeting message** selected, or clear it to enter a custom message. Save, then add another person to the same card. Edit and remove recipients from this list.

Use Preview card or Download card for an individual recipient. Publish the greeting before creating personal links or queueing email. Links can be copied or shared using WhatsApp. Creating another link replaces that recipient's older links. Revoking or removing one recipient does not affect anyone else's links. Changing a saved email address also revokes previous links for that recipient.

Recipients using the main message see the published message. Draft edits stay private until the card is published again. Custom messages remain independent. Previews/downloads use the published design when one exists. If an older design does not include dynamic recipient/message/sender fields, a personal note is displayed below the artwork so the chosen message remains visible.

Email requires an address, confirmed permission, and the shared DAVVAG Notifications setup. Configure keys, public HTTPS address, providers, templates, and review once in Notifications. Events uses the framework `SOSSNotifications` plugin and does not require `DAVVAG_EVENTS_KEY_FILE` for new greeting/invitation email. Configure the HTTP email cron in Notifications Setup to relay and dispatch through one service endpoint; CLI email tasks are optional. The Events worker never submits SMTP directly. Legacy Notify rollout settings do not switch Events email back to SMTP. Email greeting queues delivery; it does not claim delivery is complete. Contacts and personal links in job payloads are encrypted. An interrupted email becomes unconfirmed instead of being automatically sent again. Edits to a queued recipient cancel that queued message; create a fresh delivery after reviewing the changes. Running email work may already be in progress.

Deploy the app changes and run `bin/install.php` with the tenant's existing framework root and host environment. This installs three authenticated method permissions and the greeting mail template. It creates no application tables or procedures. Local localhost permissions and the mail template have been installed. Other deployed tenants need their own installer invocation.

## Persistence and API

The existing SOSSData event aggregate holds `greetingRecipients`; each record contains id, name, email, emailConsent, useMainMessage, message, and delivery. There is no new table or migration. At most 500 recipients are allowed, subject to the existing aggregate size bound. Inherited messages store no duplicate message text. Owner checks, CSRF/origin validation and expected aggregate revisions protect all mutations.

- POST events/SaveGreetingRecipient: eventId, revision, recipientId (omit to add), name, optional email, boolean emailConsent, boolean useMainMessage, custom message when needed. `remove: true` removes the selected recipient and revokes links. Returns the updated owner event and saved record/result.
- POST events/GreetingRecipientLink: eventId, revision, recipientId, optional revokeOnly. Returns a new personal URL (unless revoking) and revision.
- POST events/QueueGreeting: eventId, revision, recipientId, operation. Returns the durable job ID, revision and updated owner recipient list. Retrying an operation for that recipient reuses its job.

Existing public/Exchange recognizes a greeting capability and establishes a recipient-scoped session. public/Invitation resolves the name/message only through that capability. Arbitrary recipient IDs cannot select another card. Public responses omit recipient lists, contacts, tokens and jobs. Greeting capabilities cannot authorize RSVP, seating or other event activities.

Verification: 30 PHP greeting-recipient checks and 3 Vue DOM tests passed against the shared queue integration. Existing 74 event checks, 83 occasion/access checks, 4 occasion UI tests and 13 editor-flow checks also passed. All database fixtures were isolated and removed. Test email payloads and queue recovery were verified without sending real email. Live SMTP delivery was not exercised.
