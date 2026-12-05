# Provider setup and sender readiness

Providers remain disabled until their required account, credentials, identities, consent, and configuration exist. A queue acceptance is never reported as live delivery. Missing/unsupported configuration fails explicitly. No real provider request, test notification, DNS change, or onboarding approval was performed during development.

## SMTP configuration and test email in the console

1. Open **Notifications > Setup** and finish shared keys, public HTTPS address, and approved SMTP hostnames.
2. Open **Email SMTP**. Enter the SMTP host, encryption/port, username/password, From address, display name, and the From domain already authorized by your mail provider. Optional account, Reply-To, and envelope sender fields are under Additional SMTP settings.
3. Select **Enable email provider** when the credentials/sender are ready and click **Save SMTP settings**. Blank passwords retain the saved secret. The response is masked and the password field clears after saving. Saving does not resume paused dispatch.
4. In **Test email service**, enter an inbox you control, confirm that control, and click **Approve test inbox**. Up to ten operator-approved test inboxes can be managed here; this confirmation is an operator assertion, not an automatic email-verification challenge.
5. Click **Queue test email**. Tests use the saved SMTP provider, the published `notification-test` template, quotas/cooldowns, and the shared durable queue. Save pending SMTP edits before testing. Complete Setup/install missing default templates if required.
6. Configure the authenticated GET cron **Service URL** in Setup. Resume dispatch in Overview when ready. On the SMTP page use **Refresh test result** to see queue state, masked recipient, sanitized result code, and submission evidence. SMTP acceptance means the mail server accepted submission; check the actual inbox/spam folder separately.

Tests remain queued while dispatch is paused; a disabled provider cannot submit them. Credential failures, TLS/DNS failures, definite rejection, retries, or uncertain submission appear as worker evidence. Settings edits and testing are sysadmin-only, use authenticated CSRF-protected POST services, and never expose SMTP debug transcripts or credentials. The configuration UI does not perform a direct browser SMTP send. Correct definite failures using the existing review/retry policy; do not blindly resend uncertain messages.

## SMTP and SES feedback

Configure host, port (465, 587, or an explicitly approved 2525), STARTTLS or implicit TLS, username/password, approved From, display name, verified sender domain, optional validated Reply-To, and optional envelope sender. The approved SMTP hosts in Setup (or `DAVVAG_NOTIFICATION_SMTP_HOSTS` for an environment installation) form an exact operator hostname allowlist. Resolution rejects private/reserved addresses and pins a public address while preserving TLS peer-name verification. Certificate verification stays enabled; browser SMTP debugging is disabled. Every email includes text and HTML alternatives.

Plain SMTP reports submission acceptance or failure. It cannot report recipient delivery, inbox placement, or reading. Use an SES SMTP account with an SES configuration set and event publishing for delivery/bounce/complaint feedback. The adapter sends `X-SES-CONFIGURATION-SET` when configured and a local delivery correlation header. PHPMailer's detected SES transaction ID is persisted; verified SES events can also correlate the local delivery header with the correct provider account and recipient.

An example disabled configuration is in `config.example.json`. Put actual secrets only in the encrypted settings UI or explicit importer. Match From to an approved verified domain. `verifiedDomain` and readiness notes record operator/provider-confirmed evidence; entering a string does not prove domain ownership or DNS readiness.

For SES/SNS:

1. Verify the SES sender/domain, production access where needed, DKIM, return path, and the SMTP credentials for the correct region. Create a configuration set that publishes Send, Delivery, Bounce, Complaint, Reject, and DeliveryDelay events to a dedicated SNS topic.
2. Set SNS signature version 2. Configure the exact topic ARN and a trusted, out-of-band verified SNS signing certificate PEM. The application pins that certificate, validates its expiry and the topic/region/signature, and does not fetch a payload's SigningCertURL. Monitor expiry and replace the trusted pin through an audited configuration update before rotation/expiry causes callback rejection. If callbacks are delayed during a pin change, reconcile/replay through the provider after updating the trusted configuration; do not resend messages.
3. Set `feedback` to `ses-sns`, `snsTopic`, `snsCertificatePem`, and `configurationSet` in the email provider. Use `https://PUBLIC-BASE/components/davvag-notifcation/webhook/service/Email` as the HTTPS subscription endpoint. The public route accepts only a correctly signed notification or subscription confirmation for that configured topic.
4. Signed subscription confirmations are encrypted and retained; their SubscribeURL is never fetched. Run `php bin/sns-subscription.php list` to obtain an operational event ID, then explicitly run `php bin/sns-subscription.php --confirm=EVENT_ID`. This constructs the AWS ConfirmSubscription endpoint from the trusted topic. It makes a provider control-plane call, not a notification send. For subscription configurations requiring an AWS-signed confirmation, use the operator's AWS tooling instead; the built-in token confirmation does not supply IAM credentials.
5. Confirm callback reachability and provider delivery evidence using a reviewed live test to a verified test recipient, after operator approval/onboarding. These live checks are still required. Do not label an ordinary SMTP true result as delivered.

The pinned-certificate strategy deliberately avoids arbitrary certificate URL fetches. It requires operator certificate lifecycle management. SNS event timestamps may be up to seven days old, with no future skew above five minutes. Exact-body replay/deduplication and message/account binding are enforced. Provider bodies are encrypted and not returned to admin history. An early callback is retained pending correlation rather than dropped.

SES documents submission, delivery, bounce, complaint, rejection, and delay as separate events: [SES event publishing](https://docs.aws.amazon.com/ses/latest/dg/monitor-using-event-publishing.html). Signature verification and subscription confirmation follow [SNS signature guidance](https://docs.aws.amazon.com/sns/latest/dg/sns-verify-signature-of-message-verify-message-signature.html) and [ConfirmSubscription](https://docs.aws.amazon.com/sns/latest/api/API_ConfirmSubscription.html). Framework PHPMailer was retained after reviewing its [official project guidance](https://github.com/PHPMailer/PHPMailer); an app deployment does not silently upgrade its existing dependency or compatibility patches.

## Text / SMS with Twilio

Install the app-local Composer dependencies. Configure account SID, protected auth token, onboarded sender identity, exact HTTPS status callback URL, ISO country allowlist, optional stricter E.164 prefixes, conservative per-segment cost reservation, and a nonzero tenant spend ceiling. Phone numbers are parsed with libphonenumber without a default country, including numbering-plan country detection. E.164 shape alone is not sufficient to permit an unapproved destination. The location of the DAVVAG server has no effect on the destination country.

The adapter posts once to the configured account's fixed Twilio Messages API endpoint. GSM-7 extension characters and UTF-16 surrogate pairs are counted; more than six segments are rejected. `unitCostMicros` must be a conservative upper bound per segment, including destination/sender fees, expressed in the same budget unit for every configured channel. Persistent spend reservations include ambiguous submissions and are not refunded as a way around the cap. They are estimates, not carrier invoices. Also configure Twilio geographic permissions, account/subaccount budgets/alerts, sender registration, and any local sender-specific onboarding restrictions.

Use `/components/davvag-notifcation/webhook/service/Text` as the exact configured URL for status callbacks and, when receiving STOP, the corresponding inbound messaging webhook. Signed URL and all flat form parameters are verified with the official Twilio SDK. Account SID and configured inbound sender binding are checked. Duplicate form keys and oversized bodies are rejected. Configure a fixed callback URL; changing proxy paths or query strings changes Twilio's signature input. Forwarded Host headers do not establish callback authority.

Queued/sending/sent statuses remain acceptance evidence. Delivered adds a provider delivery receipt; read is a separate signal when available. Failed/undelivered events are preserved. STOP/STOPALL/UNSUBSCRIBE/CANCEL/END/QUIT and Twilio opt-out errors create a channel/contact suppression. There is no alternate-number/provider/channel fallback around an opt-out.

Official references: [Messages API](https://www.twilio.com/docs/messaging/api/message-resource), [webhook security](https://www.twilio.com/docs/usage/webhooks/webhooks-security), and [libphonenumber PHP](https://github.com/giggsey/libphonenumber-for-php).

## WhatsApp through Meta

Configure the business account ID, phone number ID, protected token/app secret/verification token, an operator-approved supported Graph API version, consent evidence, and conservative cost reservations. The operator must confirm supported versions in the current Meta documentation/dashboard and put them in `DAVVAG_NOTIFICATION_META_VERSIONS`. No old Graph v6.0 integration or credentials are reused.

Map each internal template to an approved Meta template name, language, and ordered declared variable names. The adapter always uses an approved template, including outside a customer-service window; it does not invent free-form eligibility. Example mapping:

```json
{
  "internal-template-id": {
    "name": "provider_approved_template_name",
    "language": "en",
    "approved": true,
    "parameters": ["name", "title"]
  }
}
```

Approval is an operator/provider-confirmed assertion and must be revoked if the provider changes approval. A local true flag does not obtain Meta approval. Store verified channel/purpose consent before enqueue/dispatch. Manual `wa.me` sharing remains untracked and is never marked API-delivered.

Subscribe the business/phone to `/components/davvag-notifcation/webhook/service/Whatsapp`. Configure Meta's challenge URL on `/webhook/service/Verify?channel=whatsapp` and the same verification token. The challenge is not subsequent notification authentication. Every later event requires an app-secret HMAC over the exact raw body, matching business and phone IDs. Sent, delivered, and read remain separate facts. Signed inbound interactions are recorded as conversation evidence, not blanket marketing consent; explicit STOP/UNSUBSCRIBE suppresses the channel/contact.

References: [WhatsApp messages/status webhooks](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/reference/messages) and [service windows and required templates](https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages).

## Facebook Messenger

Configure page/account identity, protected page token/app secret/verification token, and an operator-approved supported API version. Recipients must be page-scoped IDs acquired through authorized interactions. An email address or phone number is not a PSID. Record separate verified purpose consent and a signed inbound interaction for the same account. Dispatch requires that interaction within a conservative 24-hour window. The implementation does not claim eligibility for extended windows, tags, or exceptions it cannot prove.

Use `/webhook/service/Messenger` for signed page events and `/webhook/service/Verify?channel=messenger` for the initial verification challenge. Page identity is checked. Delivery message IDs correlate to the correct account/message. Read watermarks are protected signal records; a watermark without message-level correlation is not falsely assigned to every message. Revocation and suppression still apply within the conversation window.

References: [Messenger messaging policy](https://developers.facebook.com/documentation/business-messaging/messenger-platform/policy) and [send API and standard messaging windows](https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages).

## Readiness evidence and live-use requirements

The console has manual readiness notes; it does not perform or claim automatic DNS verification. Before live use, establish SPF, DKIM, DMARC alignment, TLS, provider/domain verification, return-path/bounce routing, and DNS/PTR ownership where applicable. Separate invitation/marketing reputation and capacity from security/transactional traffic. Verify a real received message's authentication results, not merely that a TXT record exists. Observe pacing, complaints, and hard bounces. Never rotate senders/IPs to evade filtering.

Google recommends SPF, DKIM, and DMARC; bulk senders have additional aligned-authentication and one-click unsubscribe requirements for marketing/subscribed messages. Review the [current Gmail sender guidelines](https://support.google.com/mail/answer/81126) before launch. The adapter adds RFC 8058 one-click headers plus visible unsubscribe/report links for invitation, greeting, and marketing purposes. No system can guarantee zero spam placement or infer a human read from delivery acceptance.
