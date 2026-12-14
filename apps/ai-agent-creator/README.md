# AI Agent Creator

## Generation limits and cost estimates (0.5.4)

**Maximum generated tokens** under Runtime controls sets the actual response cap.
Click **Save Agent** to persist it. The Cost calculator's **Hypothetical output
tokens** is used only for estimating price and never changes a saved agent.
Saved numeric limits now remain visible instead of being credential-masked.
Gemini 3.5 Flash-Lite is catalogued with a 65,536-token maximum output.

Open `tests/token_controls_ui_test.html` with the workspace's `lib/jquery.js`
available to verify saved values, model ceilings and independent cost estimation.
The fixture uses mocked services and never calls a model or saves tenant data.
