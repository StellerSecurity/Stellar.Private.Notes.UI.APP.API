# Repository Guidelines for AI Contributors

## Scope

This repository is a PHP 8.2 and Laravel 12 application. Follow the global
Stellar security policy in addition to these project-specific instructions.

## Safety and dependencies

- Never run `composer install`, `composer update`, `npm install`, `npx`, or an
  equivalent dependency command without the required security review and the
  user's explicit approval.
- Reuse dependencies already present in the lockfiles and installed dependency
  directories. Do not introduce a package merely for convenience.
- Never inspect or modify real credentials, unrelated `.env` files, tokens,
  production data, signing keys, or private keys.
- Do not weaken authentication, authorization, encryption, TLS, validation,
  rate limiting, session handling, or fail-closed behavior to make a test pass.
- Never log secrets, bearer tokens, session identifiers, encryption material,
  or sensitive request and response bodies.

## Laravel conventions

- Follow PSR-12 and the existing Laravel 12 conventions in the repository.
- Prefer typed properties, parameter types, and return types where compatible
  with the surrounding code.
- Keep controllers thin and place reusable behavior in the repository's
  existing services, actions, jobs, policies, or other abstractions.
- Validate all external input and authorize every protected action server-side.
- Avoid new global helpers, facades, or hidden container lookups unless the
  existing architecture already requires them.
- Prevent N+1 queries, unbounded result sets, and mass-assignment mistakes.
- Make schema changes additive and reversible where practical. Do not rewrite
  migrations that may already have run elsewhere.
- Preserve existing API and realtime event contracts unless a breaking change
  is explicitly requested and all affected callers are updated.

## Realtime and UI boundaries

- Treat websocket and broadcast payloads as public interfaces: minimize them,
  authorize channels, and never expose secrets or data from another tenant.
- Preserve reconnect, timeout, retry, and fallback behavior unless the task
  explicitly changes it. Retries must be bounded and safe to repeat.
- Keep server-rendered and client-visible error messages free of internal
  exception details and sensitive data.
- If a Notes body editor is changed, reuse Quill and preserve blank lines,
  formatting semantics, autosave, encryption, offline behavior, and sync.

## Verification

- Add focused PHPUnit coverage for every behavior change and regression fix.
- Use `composer test` when the installed dependencies are already available.
- Use existing frontend or formatting commands only when their dependencies
  are already installed; do not invoke `npx` as an implicit installer.
- Run the narrowest relevant tests first, then the broader suite when risk and
  available services permit it. Report any checks that could not be run.
- Do not claim browser, websocket, deployment, or cross-device verification
  from unit tests alone.

## Git and documentation

- Keep changes small and focused. Do not modify unrelated user work.
- Prefix new working branches with `stellar/`.
- Do not add AI or Codex coauthor attribution to commits or pull requests.
- Never commit dependency directories, secrets, generated credentials,
  downloaded binaries, or local runtime artifacts.
- Keep Markdown files local and untracked. Do not commit, push, or upload them.
- Use short, present-tense commit summaries, normally no longer than 72
  characters, and explain important security or compatibility decisions in
  the commit body when a commit is requested.
