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

- Run PHP lint, `php tests/release-contract.php`, `php tests/brand-name-contract.php` and `php tests/anthropic-stop-reason.php` after edits.
- Confirm Settings > LUNARA FILM AI Classic loads.
- Confirm Classic Editor screens still show the LUNARA FILM AI meta box for configured post types.
- Confirm public routes do not leak AI settings, prompts, keys, or admin assets.
