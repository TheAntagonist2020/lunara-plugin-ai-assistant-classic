=== LUNARA FILM AI Assistant Classic ===
Contributors: lunara
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.6.4
License: GPL-2.0-or-later

Private LUNARA FILM editorial assistant for the WordPress Classic Editor, including Journal and Review post types.

== Description ==

Adds a Classic Editor meta box for LUNARA FILM editorial packaging:

* titles
* deks and excerpts
* H2 subheaders
* pull quotes
* complete rewrites of selected or pasted reference text
* Journal packaging
* full editorial packages
* packaging audits

Default post types: post, journal, review.

== Installation ==

Upload the plugin zip and activate it. Then visit Settings > LUNARA FILM AI Classic, choose an AI provider, and add the matching API key.

Provider optionality: pick Anthropic (Claude), OpenAI, or Google Gemini from the AI provider dropdown. Choosing one provider routes every task to it, so a single API key is enough. "Automatic" uses whichever key is set (Claude preferred) and applies smart per-task routing when several keys are present. Keys can also be defined on the server: LUNARA_ANTHROPIC_API_KEY / ANTHROPIC_API_KEY, LUNARA_OPENAI_API_KEY / OPENAI_API_KEY, or LUNARA_GEMINI_API_KEY / GEMINI_API_KEY / GOOGLE_API_KEY.

Do not activate this alongside another plugin that uses the same editor surface unless you intentionally want both assistant UIs visible.

== Changelog ==

= 0.6.4 =
* New default models: gpt-6.1-terra for OpenAI and gemini-helium for Gemini. OpenAI shuts down gpt-4o on 2027-01-14, and Google shut down gemini-2.0-flash on 2026-06-01. The Anthropic default is unchanged.
* A saved gpt-4o, gemini-2.0-flash or claude-sonnet-4-20250514 now counts as the current default, because earlier versions stored the default model with each save of the settings. The saved settings are not rewritten.
* Leave a model field empty to use the recommended model. The settings page names it.
* When a provider does not offer the saved model, the default model answers in its place, and the meta box says so.
* OpenAI and Gemini replies that were cut off, were declined or hold no text are now reported as errors, as 0.6.3 does for Anthropic.
* The plugin now waits up to 240 seconds for OpenAI and Gemini too (it was 60).
* The meta box no longer asks Gemini for JSON. Control Desk still does.

= 0.6.3 =
* An Anthropic (Claude) reply that stops early is now reported as an error. A reply cut off at the output limit, or a request the provider declined, used to be shown as if it were complete. Control Desk no longer stores such a reply as a suggestion.
* Raised the Anthropic output limit for one reply from 4096 to 16000 tokens, so a long package is less likely to be cut off. If the saved model does not accept the higher limit, the request is sent once more with the earlier limit.
* The plugin now waits up to 240 seconds for an Anthropic reply (it was 60), so a long reply has time to finish. A reply that does not arrive in time is reported in a plain sentence.
* An Anthropic reply with no text in it is now reported as an error. It used to be shown, and stored by Control Desk, as "No text returned."
* The saved model, system prompt and provider settings are unchanged. OpenAI and Gemini requests are unchanged.
* Added `Tested up to` to the plugin header and to this file. `Stable tag` and this changelog are current again.

= 0.6.2 =
* Every name a person sees says LUNARA FILM: the plugin header, Settings > LUNARA FILM AI Classic, the LUNARA FILM AI meta box, the system prompt label, two provider error messages and the default system prompt.
* A saved system prompt is never rewritten. A site that saved settings keeps its own prompt text until it is edited in that settings field.

= 0.6.1 =
* The Gemini key is sent in the `x-goog-api-key` header. It is no longer placed in the request URL.
* Added a release contract test for credential transport and version metadata.

= 0.6.0 =
* Added an AI provider selector (Anthropic/Claude, OpenAI, Google Gemini, or Automatic). Choosing a provider routes every task to it so one API key is enough. The main Generate box previously required OpenAI specifically; it now uses the selected provider.
* Automatic mode picks whichever provider has a key (Claude preferred) and keeps smart per-task routing when several keys are set, falling back gracefully when a preferred provider has no key.
* Settings now show which provider is currently active and warn when the active provider has no key.
