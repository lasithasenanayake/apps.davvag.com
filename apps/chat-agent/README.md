# Chat Agent: Facebook Messenger and WhatsApp

Open **Chat Agent → Chat connections** (`#/app/chat-agent/settings`) as an **admin** or **sysadmin**. Human-agent/staff roles can use the inbox but cannot read or change connection credentials.

## Connect a channel

1. Create and save the responding agents in **AI Agent Creator**. Select the default website agent and the agent for each messaging channel separately.
2. The app automatically detects its hosted address, including the installation subfolder, and generates the callback and worker URLs. You do not need to type the website URL. **Use a custom public address** is an optional override for a different external address; existing saved addresses remain as overrides until you turn that option off.
3. For Messenger, enter the **Facebook Page ID**, a Page access token with the required messaging access, the owning Meta app secret, and a webhook verify token of at least 16 characters.
4. For WhatsApp, enter the **Phone Number ID** from WhatsApp Cloud API (not the visible phone number or WABA ID), its access token, the owning Meta app secret and a verify token.
5. Save, then choose **Check saved credentials**. This reads account information from Meta; it does not send a message or prove webhook subscriptions are complete.
6. Register each displayed callback in Meta with the matching verify token. Subscribe Messenger to incoming `messages` and connect the Page to the app. Subscribe the WhatsApp Business Account to `messages`. The callback accepts Meta's GET verification and signed POST events at the same URL.
7. Enable the required channels and configure the worker below. Send a real inbound text message to verify the entire connection. Meta development-mode account restrictions, app review, messaging permissions and business/number registration still apply.

Blank credential fields preserve saved secrets. **Disconnect and remove saved credentials on save** disables a channel and clears its token, app secret and verification token. Saved secrets are never returned to the browser. Generated verification/worker tokens are visible before saving so they can be copied to Meta/the scheduler.

The initial Graph API default is `v26.0`; keep it aligned with a version supported by your Meta app. The app registers its DAVVAG router permissions automatically. Meta app creation, business/number registration, Meta permissions and the reply scheduler still need configuration.

The detected address uses the browser-visible application URL, so HTTPS proxy hosting and installation subfolders are included automatically. Local HTTP addresses are shown for development; open the hosted HTTPS site before enabling live channel replies. A changed domain also needs its new callback registered in Meta.

## Automatic router permissions

After uploading the app to a hosted tenant, sign in as **sysadmin** and open **Chat Agent → Chat connections** once. The app automatically creates any missing router permissions in that tenant's authentication domain. **No PHP command or separate installation step is required.**

Use sysadmin for the first visit on a new host: the framework already allows sysadmin to reach installed app services before explicit operation records exist. Admin accounts with existing settings access can also trigger setup. After registration, both admin and sysadmin can use Chat connections.

Every settings load and authorized save checks for missing records, so repeat visits create no duplicates and restore missing entries. Existing permissions are preserved. Setup grants only `webhook/Messenger`, `webhook/Whatsapp` and `webhook/Run` to `anonymous`, plus the settings/check endpoints to `admin` and `sysadmin`. Incoming POSTs still require the Meta HMAC signature; worker calls require their dedicated secret. Existing chat/inbox/component permissions remain managed through App Manager. If database permissions prevent automatic setup, the page displays a setup error; correct the database access and refresh to retry.

## Automatic replies

Generate/save a **Worker secret** of at least 32 characters. Configure the scheduler to POST every minute to the displayed worker URL, with:

```text
X-Chat-Agent-Worker-Token: YOUR_WORKER_SECRET
```

No request body is required. Use HTTPS and a scheduler timeout of at least 120 seconds. Never put the secret in the URL. Each call handles at most 10 events and stops starting new events after 40 seconds; an in-flight AI/provider call can run longer. The per-tenant worker lock prevents concurrent runs. Schedule more frequently if necessary after measuring provider limits and processing latency.

Webhook intake verifies `X-Hub-Signature-256`, checks the destination Page/Phone Number ID, ignores Messenger echoes and delivery/read/status-only events, then durably queues normalized messages. Duplicate provider message IDs are ignored. The selected saved agent runs in a channel/account/sender-scoped conversation; it does not reuse a browser visitor's identity or automatically merge social identities into CRM profiles.

Messages and accepted replies appear in **Human Agent**. Unsupported message types are represented as a review item; attachments are not fetched. Assigning a session to a staff member pauses AI replies. Staff replies are sent back to the originating channel. New unsolicited/bulk messages and template campaigns are outside this integration. Both automated and staff replies enforce a conservative 24-hour inbound-message window.

AI-generation/storage failures retry up to three attempts. Replies are checkpointed before sending so they do not need repeated AI generation. A send attempt with an uncertain outcome is held for review rather than automatically resent. Inspect the conversation in Meta before manually replying to an uncertain attempt. `accepted` means Meta accepted the send, not confirmed delivery/read status; delivery receipts are not tracked here.

## Private storage and operations

Encrypted configuration and queued message records use AES-256-GCM beneath `TENANT_RESOURCE_LOCATION/data/chat-agent/private`. Each file and the key file has a PHP execution guard; the directory also denies HTTP access through `.htaccess`. Restrict filesystem access to the PHP account and backup operators. For a deployment with a separate private storage location, set `DAVVAG_CHAT_PRIVATE_ROOT` to a tenant-specific absolute path outside the web root, consistently for web requests and worker calls.

Back up the private directory and its key together. A missing key fails closed; it is not silently replaced for existing encrypted records. Settings use a revision check to reject stale edits. The legacy non-secret `data/chat-agent/settings.json` default agent remains readable until the first new save; new saves use the encrypted configuration.

Monitor the inbox's waiting/review items and the encrypted spool's `status`, `phase` and sanitized `lastError` values through trusted server tooling. Terminal queue records are retained for deduplication and require a deployment-specific retention policy; retain tombstones longer than the provider's retry period. This file queue is intended for a single shared filesystem per tenant. Multiple web nodes need shared storage/locking or a database-backed replacement.

PHP needs cURL, OpenSSL and mbstring. No schema migration is needed; this integration uses the existing `chat_agent_session` and `chat_agent_message` schemas. Router permissions are registered automatically as described above.

## Checks

Run the isolated tests from the framework root; no real providers or production database are called:

```powershell
& 'C:\xampp\php\php.exe' 'davvag-core\localhost\apps\chat-agent\tests\meta-channels.php' 'C:\xampp\htdocs\davvag-core'
node davvag-core/localhost/apps/chat-agent/tests/settings-ui.cjs C:/xampp/htdocs/davvag-core
```

The UI test uses the existing dock Vue runtime and the Events app's installed jsdom development dependency. The PHP test supplies an in-memory datastore, fake AI responses, fake Graph transport and isolated temporary storage.

## Meta references

- [Webhook verification and signatures](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/).
- [Messenger sending requirements](https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages).
- [WhatsApp incoming message structure](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/messages).
- [WhatsApp messages API](https://developers.facebook.com/documentation/business-messaging/whatsapp/reference/whatsapp-business-phone-number/message-api).
- [Graph API versions](https://developers.facebook.com/docs/graph-api/changelog/versions).

API documentation checked on 17 December 2026.
