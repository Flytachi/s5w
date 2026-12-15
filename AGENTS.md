# AGENTS.md

@vendor/flytachi/winter-ai/INDEX.md

Before any task, read `vendor/flytachi/winter-ai/INDEX.md` and every guide it marks as
required. It says how this framework is used here and which rules always hold.

## This project

- Namespace: `Main\` → `main/` (`composer.json`).
- Entry point: `bootstrap.php` — only extend it, never rewrite it.
- Console: `./call` (`./call help` — the list of commands).
