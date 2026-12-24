# LUNARA FILM AI Assistant Classic

Private WordPress plugin source for the Lunara Film Classic Editor AI assistant.

## Role

This plugin powers the Classic Editor meta box and private suggestion service for Lunara editorial packaging, rewrites, Journal support, Review support, and provider-routed suggestion calls.

## Public markup contract

Theme owns public presentation. Suggestions destined for articles must use
semantic headings, paragraphs, lists and links, inheriting the existing Theme
classes and tokens. Do not bundle style tags, inline layout/corner rules, fonts
or a separate layout stylesheet with generated content. Keep editor assets
private. See the Theme's `DESIGN.md`, `docs/PUBLIC-GEOMETRY.md` and
`docs/REPOSITORY-ALIGNMENT.md`; `AGENTS.md` records the shared release rules.
This is a contributor/review requirement, not an automatic output sanitizer.
Existing saved prompts and provider settings are unchanged.

## Source Locations

- Local source: `G:\01-Lunara-Website\Backups-And-Exports\lunara-backups\work\lunara-ai-assistant-classic`
- Live plugin: `/home/151589083/htdocs/wp-content/plugins/lunara-ai-assistant-classic`
- Continuity workspace: `C:\Users\silve_i21do49\OneDrive\Desktop\New folder`

## Version

The version is set in `lunara-ai-assistant-classic.php`: the plugin header and
`LUNARA_AI_ASSISTANT_CLASSIC_VERSION`. `readme.txt` repeats it as its
`Stable tag`, so a release changes that line too. The release contract checks
that all three agree; no test pins the number.

### 0.6.4 Current models, and complete replies from every provider

- New default models. OpenAI: `gpt-6.1-terra` (it was `gpt-4o`, which OpenAI shuts down on 2027-01-14). Gemini: `gemini-helium` (it was `gemini-2.0-flash`, which Google shut down on 2026-06-01). Anthropic stays `claude-sonnet-5`. Dates: [OpenAI](https://developers.openai.com/api/docs/deprecations), [Google](https://aistudio.google.com/docs/deprecations), [Anthropic](https://platform.claude.com/docs/en/about-claude/model-deprecations).
- An old default in the saved settings no longer reaches a provider. Before this release, each save of the settings form also stored the default model of that day. A saved `gpt-4o`, `gemini-2.0-flash` or `claude-sonnet-4-20250514` now reads as the current default. The saved option is not rewritten.
- An empty model field means the recommended model. The field shows that model as a placeholder, and a save does not store it, so a later release can change it.
- A model that a person typed goes out unchanged. When the provider does not offer it (HTTP 404, or the OpenAI error code `model_not_found`), the same request goes out once more with the default model, and the status line of the meta box says so. `/generate` returns `text`, `model` and `notice`. A Control Desk snapshot also records `model`.
- OpenAI and Gemini replies follow the rule that 0.6.3 set for Anthropic: a reply that was cut off, was declined or holds no text is an error, not a result. The error codes are `lunara_{provider}_truncated`, `_refusal`, `_stopped` and `_empty`. The model's reasoning and progress notes are not part of the text.
- Every provider gets the same wait of 240 seconds, with the same plain sentence after a timeout. OpenAI and Gemini had 60 seconds, which is short for a model that thinks before it writes.
- Gemini writes JSON only for `/suggest`, which reads JSON. The meta box asked for JSON too, although it shows plain text.
- `tests/openai-gemini-replies.php`, `tests/model-settings.php` and `tests/editor-notice-runtime.js` check this with a stubbed HTTP layer. Not measured: a real reply from the new default models.

### 0.6.3 Anthropic early stops

- An Anthropic reply that stops early is an error, not a result. `stop_reason` `max_tokens` and `model_context_window_exceeded` return the error code `lunara_anthropic_truncated`. `refusal` returns `lunara_anthropic_refusal`. The partial text is discarded, so the meta box does not show it and Control Desk does not store it as a suggestion snapshot.
- The Anthropic output ceiling for one reply is 16000 tokens (it was 4096). The model's thinking counts against the ceiling, so the old value could cut a long package short. If the saved model refuses the higher ceiling, the request is sent once more with 4096.
- The wait for one Anthropic reply is 240 seconds (it was 60). It grows with the ceiling, so a reply that fills the ceiling needs no more speed from the model than before. A reply that does not arrive in time returns `lunara_anthropic_timeout` with a plain sentence, not the transport text. Other transport failures still return `lunara_anthropic_request_failed`. Not measured: the output speed of the saved model, and any request limit the host puts in front of PHP.
- A complete Anthropic reply with no text in it returns `lunara_anthropic_empty`. The meta box no longer shows, and Control Desk no longer stores, the words "No text returned." in its place.
- The saved model id, system prompt and provider settings are not changed. The request body still carries only `model`, `max_tokens`, `system` and `messages`. OpenAI and Gemini requests are not changed.
- `tests/anthropic-stop-reason.php` stubs the HTTP layer and checks the replies, the stored snapshots and the request.
- The plugin header and `readme.txt` state `Tested up to`. `readme.txt` has its `Stable tag` and changelog current again, and `tests/release-contract.php` now fails when the `Stable tag` and the header version differ.

### 0.6.2 Always LUNARA FILM

- Every name a person sees says LUNARA FILM: the plugin header, Settings > LUNARA FILM AI Classic (menu and page), the LUNARA FILM AI meta box, the system prompt label, two provider error messages and the default system prompt.
- A saved system prompt is never rewritten. A site that saved settings keeps its own prompt text until it is edited in that settings field.
- `tests/brand-name-contract.php` fails CI on a bare LUNARA in visible strings. The release contract no longer pins a version number.

### 0.6.1 Gemini credential hardening

- Sends the Gemini key in the `x-goog-api-key` header instead of placing it in the request URL.
- Adds a release contract so credential transport and version metadata cannot silently regress.

## Secrets

Do not commit OpenAI, Anthropic, Gemini, Google, WordPress application passwords, option exports, or environment files. Runtime credentials belong in server constants or private WordPress settings and should never be printed back into the admin UI.

## Verification

- Run PHP lint and every test in `tests/` after edits (`.github/workflows/lint.yml` lists the commands). `tests/provider-fixture.php` is a helper.
- Confirm Settings > LUNARA FILM AI Classic loads.
- Confirm Classic Editor screens still show the LUNARA FILM AI meta box for configured post types.
- Confirm public routes do not leak AI settings, prompts, keys, or admin assets.
