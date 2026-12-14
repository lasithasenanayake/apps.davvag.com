# AIAgent

Reusable tenant plugin for saved AI agents and stateless OpenAI chat. Services use
the global `AIAgent` class, like `SOSSData` and `Auth`. The plugin owns provider
calls, model discovery, configuration, skills, identity setup, sessions, token
usage and error logging. The creator app is an optional configuration UI.

```php
require_once PLUGIN_PATH_LOCAL . "/AIAgent/AIAgent.php";

$result = AIAgent::Interact("support-agent", "Summarize this ticket", array(
    "appCode" => "support-desk",
    "profile" => array("profileId" => "customer-123"),
    "conversationKey" => "ticket-456",
    "context" => array("ticketId" => "ticket-456")
));

if (!$result->success) {
    return $result;
}
$reply = $result->response; // Same string as $result->reply.
```

`Interact` and `Run` also accept the existing array/object input unchanged:

```php
$result = AIAgent::Run(array(
    "agentCode" => "support-agent",
    "message" => "Continue the workflow",
    "profile" => array("profileId" => "customer-123"),
    "sessionId" => "workflow-456",
    "flow" => array("flowCode" => "support-desk"),
    "connector" => array("code" => "support-desk"),
    "payload" => array("ticketId" => "ticket-456")
));
```

`Interact` adds app-scoped conversation context and the `response` alias. `Run`
accepts explicit workflow context and returns `reply`. Both accept `content` for
the existing validated multimodal format. Use a stable profile and conversation
key for memory. Runs without a profile or explicit session are ephemeral.

Other static methods:

| Method | Input | Result |
| --- | --- | --- |
| `Providers()` | none | `success`, `providers` catalog |
| `ListAgents()` | none | `success`, masked `agents` list |
| `GenerateConfig($input)` | provider/config fields | masked config, JSON and YAML |
| `SaveAgent($input)` | creator config and identity fields | masked saved agent and list |
| `DeleteAgent($input)` | `agentCode` | updated masked list |
| `TestAgent($input)` | `agentCode`, message/content | creator test run |
| `ClearSession($input)` | `agentCode`, `profileId`, optional `sessionId` | `cleared` |
| `DiscoverModels($input)` | provider connection fields | discovered models |
| `Chat($config, $input)` | server-owned OpenAI config and Responses input | `reply`, `model`, `responseId`, raw `usage` |

`Chat` preserves the simple ChatGPT app's caller-managed history. It does not save
an agent or session, create an identity, or write saved-agent billing records.
Keep credentials server-side. Authorization belongs to the calling app service;
loading this PHP plugin does not grant a browser permission to invoke agents or
manage their configuration.

Declare installation dependencies in `app.json`:

```json
"dependencies": {
  "apps": [],
  "schemas": ["ai_agent_billing_usage", "ai_agent_error_log"],
  "workflows": [],
  "plugins": {
    "local": ["AIAgent"],
    "global": ["auth", "phpcache", "sossdata"]
  },
  "php-extensions": ["curl"]
}
```

Add `profile`, `users`, `usergroups` and `domain_permision` schemas if the app
creates agent identities through `SaveAgent`. Keep any additional app/skill
schemas. For framework service loading, also declare in `component.json`:

```json
"dependency": {
  "plugins": [
    {"type": "php", "plugin_location": "local", "location": "/AIAgent/AIAgent.php"}
  ]
}
```

Existing `{TENANT_RESOURCE_LOCATION}/data/ai-agent-creator/agents.json` and
`sessions.json` stay in place. No data migration is required. Existing
`ai_agent_creator\CreatorService` calls and creator HTTP routes remain compatible
through the thin adapter. New app services depend on this plugin directly.

Migrated apps: `ai-agent-creator`, `ai-chatgpt-agent`, `chat-agent`,
`davvag-agent-flow`, `youtube-growth-agent`, `lesson-manager`,
`travel-destinations` and `davvag-viral-content-manager`. `ai-dashboard` now
declares the plugin as the producer of its existing usage/error schemas.
The global `davvag-flow` saved-agent executor also calls `AIAgent::Run`.

Run offline contract checks with:

```text
php plugins/AIAgent/tests/run.php
php apps/ai-agent-creator/tests/run.php
```

The plugin tests use temporary storage and mocked provider responses. They never
send a request to an external model or modify the active tenant's saved agents.

Image Editor can call `Interact` with `task: "svg-vectorization"` for an
Unlimited-SVG model served by LM Studio. This mode requires exactly one image,
uses image then ` SVG:` as its only provider message, and skips conversational
context and skills. Sampling, output allowance and timeout are adjusted for that
request without rewriting saved configuration. Ordinary runs retain their existing
modalities, prompts and limits.

`task: "svg-generation"` retains ordinary instruction prompts and model settings
while allowing a 180-second request timeout for local SVG generation. Ordinary
agent calls retain the 60-second timeout. Inline media URLs are preserved in full
rather than passed through the 50 KB text helper. Their actual decoded bytes are
counted toward the 10 MB attachment and 20 MB total limits, regardless of any
caller-supplied size. Encoded references are bounded before decoding.

Run results include normalized `finishReason`, original `providerFinishReason`, and
`maxOutputTokens` from the actual provider payload. Gemini MAX_TOKENS maps to
`length`, and Google thought parts are excluded from the final text reply.
Credential masking preserves only allowlisted numeric token-limit fields (and
null unknown limits); credentials and nonnumeric token values remain masked.
