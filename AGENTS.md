# Repository Guidelines for AI Contributors

## Scope

This is a Composer-based PHP project in the Stellar workspace. Inspect its
`composer.json`, lockfile, existing architecture, and local conventions before
making changes. Follow the global Stellar security policy in addition to these
project instructions.

## Safety and dependencies

- Never install, update, download, or execute a new third-party dependency,
  package, CLI, plugin, binary, or remote script without completing the required
  security review and receiving the user's explicit approval.
- This includes `composer install`, `composer update`, `npm install`, `npx`,
  and equivalent commands. Do not run install-time lifecycle scripts implicitly.
- Reuse the standard library and dependencies already installed and locked.
  Do not introduce a package merely for convenience.
- Never inspect unrelated `.env` files, credentials, tokens, production data,
  signing keys, private keys, browser data, or cloud credentials.
- Never weaken authentication, authorization, encryption, TLS, validation,
  rate limiting, audit controls, or fail-closed behavior to make a test pass.
- Never log secrets, credentials, bearer tokens, session identifiers,
  encryption material, or sensitive request and response bodies.

## PHP and Laravel conventions

- Follow PSR-12 and the PHP and Laravel versions declared by the project.
- Prefer typed properties, parameters, and return values where compatible with
  the supported PHP version and existing public APIs.
- Keep methods and classes focused. Reuse the repository's existing services,
  actions, jobs, policies, clients, and dependency-injection patterns.
- Validate external input and authorize every protected operation server-side.
- Avoid new global helpers, hidden mutable state, service locators, and facades
  unless the established project architecture explicitly requires them.
- Prevent N+1 queries, unbounded result sets, mass-assignment mistakes, replay,
  tenant data leakage, and inconsistent state transitions.
- Make database changes additive and reversible where practical. Do not rewrite
  migrations that may already have run in another environment.
- Preserve existing API, event, package, and persistence contracts unless a
  breaking change is explicitly requested and all affected callers are updated.
- Keep outbound requests bounded with explicit timeouts. Retry only safe,
  idempotent operations and use bounded backoff.

## Notes behavior

- When the project handles Notes content, preserve encryption, autosave,
  offline, sync, formatting, and user-created empty lines.
- Notes body editing must reuse the established Quill integration and conversion
  semantics; do not create a competing textarea, contenteditable editor, or
  custom rich-text engine.
- Do not claim desktop/mobile round-trip compatibility from unit tests alone.

## Verification

- Add focused tests for every behavior change and regression fix, including
  denial and boundary paths for security-sensitive changes.
- Use only test, analysis, and formatting tools already defined and installed
  in the repository. Do not install a missing tool without approval.
- Run the narrowest relevant checks first, then the broader existing suite when
  risk and available services permit it.
- Do not invoke `npx` as an implicit installer.
- Report every check that could not be run. Do not claim live integration,
  deployment, browser, or cross-service verification from unit tests alone.

## Git and documentation

- Keep changes small and focused. Preserve unrelated user work.
- Prefix every new working branch with `stellar/`.
- Do not add AI or Codex coauthor attribution to commits or pull requests.
- Never commit dependency directories, credentials, keys, tokens, downloaded
  binaries, production data, or local runtime artifacts.
- Keep all Markdown files local and untracked. Do not commit, push, or upload
  them to GitHub.
- Use short, present-tense commit summaries, normally no longer than 72
  characters. Explain material security and compatibility decisions in the
  commit body when a commit is requested.

