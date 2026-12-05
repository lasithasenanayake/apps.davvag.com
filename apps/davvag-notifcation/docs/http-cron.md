# Email delivery through an HTTP cron job

Use a scheduled GET request instead of `bin/worker.php` for email delivery. The service relays Events greeting/invitation outbox jobs and processes eligible email through the same notification worker. It does not require the Events CLI worker for email relay.

## Configure in the web application

1. Sign in as sysadmin and open **Notifications → Setup**. Complete shared key setup and the trusted public HTTPS website address.
2. Under **HTTP cron job for email**, click **Generate cron token**. The **Service URL** now includes the token and batch settings. Copy this complete URL before reloading; the token is shown once. The database stores an encrypted hash of the token; normal session/status responses never return it.
3. In the hosting scheduler or HTTP cron provider, choose **GET**, schedule **once a minute**, and paste the complete **Service URL**. No custom headers or request body are needed.
4. Configure the provider, sender, published templates, consent and moderation evidence in Notifications. Resume dispatch when ready. Generating a cron token does not enable a provider or resume dispatch.

Local service URL:

```text
http://localhost/davvag-core/components/davvag-notifcation/cron/service/Run?limit=20&maxSeconds=20&cronKey=YOUR_TOKEN
```

On a hosted server use the actual HTTPS deployment address and path. HTTP is allowed only through localhost from the same machine. A spoofed localhost Host header from a remote address is rejected. Behind a TLS proxy, configure the trusted web server's HTTPS context. The app does not trust arbitrary forwarded-protocol headers.

The token is a dedicated scheduler credential, not an encryption key or a user session. A browser login is insufficient to run cron. The complete Service URL is a credential. Keep it private and out of shared logs, browser history, screenshots, and repositories. Protect or redact query strings in web-server/proxy/scheduler logs. **Replace cron token** invalidates the previous URL; copy the new Service URL into the scheduler afterward. If you already saved an existing token, it remains valid as `cronKey` in the GET URL. After a reload the console uses the placeholder YOUR_TOKEN because only its hash is stored; use your saved token or generate a replacement. **Disable HTTP cron** blocks subsequent calls. Pause dispatch to prevent new provider submissions; disabling the token does not cancel an attempt already in flight.

## Request example

```sh
curl --request GET \
  'https://YOUR_HOST/YOUR_BASE/components/davvag-notifcation/cron/service/Run?limit=20&maxSeconds=20&cronKey=YOUR_TOKEN' \
  --connect-timeout 10 --max-time 90 --fail --silent --show-error
```

For local development substitute the localhost service URL above. POST requests are rejected. The optional `X-DAVVAG-Cron-Key` header is also accepted for GET if you prefer to keep the token out of the URL; conflicting URL/header tokens are rejected. Alongside the `cronKey` credential, only `limit` (1–100, default 20) and `maxSeconds` (1–25, default 20) are accepted. The endpoint cannot enqueue arbitrary content, choose recipients, change provider settings, or bypass review.

For shell cron, keep request credentials in a private curl configuration file outside the website and repository. For example `/home/USER/.config/davvag/notifications-cron.conf`, readable only by the scheduler account:

```text
url = "https://YOUR_HOST/YOUR_BASE/components/davvag-notifcation/cron/service/Run?limit=20&maxSeconds=20&cronKey=YOUR_TOKEN"
request = "GET"
connect-timeout = 10
max-time = 90
fail
silent
show-error
```

Then schedule, after provisioning a private log directory:

```cron
* * * * * /usr/bin/curl --config /home/USER/.config/davvag/notifications-cron.conf >> /home/USER/private-logs/notifications-cron.log 2>&1
```

Windows Task Scheduler can similarly invoke `curl.exe --config C:\PRIVATE_PATH\notifications-cron.conf` every minute, with the configuration file restricted to the scheduler account. An HTTP cron provider can instead store the GET method and complete Service URL directly; no PHP CLI task is required for email.

## Batches, locks, and status

A successful standard service response contains counts only:

```json
{"success":true,"result":{"relayed":1,"deferred":0,"eventsScanned":1,"processed":1,"paused":false,"elapsedSeconds":0.2,"at":"..."}}
```

`relayed` counts Events source jobs transferred to Notifications. `processed` counts email requests handled, including policy stops or provider failures; it does not prove delivery. A request requiring moderation remains `pending_review`. Inspect Notifications history and worker health for outcomes and evidence. Paused dispatch returns `paused:true` and processes no new submissions.

Each call examines at most 25 Events, relays at most the configured job limit (up to five jobs per event per visit), then processes at most that many eligible emails within the remaining soft budget. A persistent cursor makes source scanning progress across calls. Other source jobs such as Drive, payment, refund, and cleanup are skipped. Keep the Events CLI worker for those non-email features if used.

Use at least a **90-second client/proxy/server request timeout**. The batch budget controls when another item can start; one in-flight provider call may finish afterward. Provider timeouts and delivery leases remain active. An interrupted post-submission attempt becomes uncertain and is not automatically resent. The handler releases the PHP session lock and allows an in-flight attempt to finish if the caller disconnects, within the server's execution limits.

Overlapping calls receive HTTP 409 `cron_already_running` with `Retry-After: 60`. A durable 180-second lease bounds recovery after a dead process; a stale owner cannot release a newer lease. Normal per-delivery claims still protect against overlapping CLI or HTTP workers. Prefer one email schedule per tenant to keep operation clear.

HTTP 401 `cron_authentication_failed` means missing, wrong, disabled, or replaced credentials. HTTP 403 `https_required_for_cron` means use HTTPS (or genuine same-machine localhost). HTTP 413 means an oversized query; the query limit is 2 KiB. HTTP 503 indicates setup/datastore/runtime failure: check keys, trusted public URL, provider configuration, and server logs without logging credentials. Retry scheduled batches normally; do not use automatic resends to resolve uncertain messages.

The installer adds anonymous router permission only so the scheduler can reach `cron/Run`; the handler independently requires the dedicated token before any work. Token management remains sysadmin-only with session CSRF and origin checks. Deploy the new route and matching Events/worker code together and run `bin/install.php --permissions-only` once on the target tenant. Existing CLI workers remain available for non-email channels and retention.
