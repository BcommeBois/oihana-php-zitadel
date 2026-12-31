# Changelog

All notable changes to **oihana/php-zitadel** are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `ZitadelClient::listUserKeys( $userId )` (2026-12-31), the keys of a service account, every page read. A key that Zitadel
  accepts and that the application no longer knows can now be found, then deleted with `deleteUserKey()`. A refused request
  throws a `ZitadelRequestException`, it is never read as an account without keys. Endpoint : `ZitadelEndpoint::USER_KEYS_SEARCH`.
- `ZitadelErrorId::USER_NOT_LOCKABLE` and `ZitadelErrorId::USER_NOT_LOCKED` (2026-12-30), what Zitadel answers when a user
  is locked twice, or unlocked without being locked. Both are a `400`, never a `409` : the identifier alone tells them from
  a request that is wrong.

## [0.2.0] - 2026-12-29

This release makes the sessions and the listings more reliable. A session can now record the client
address already vetted by the application, and tell whether it comes from a new device. The lists of
roles and applications read every page, and `ZitadelClient` can count the administrator roles of a
user. Renaming a user through `setUsername()` works again.

**Breaking —** `listUsers()`, `listRoles()` and `searchApplications()` now throw a
`ZitadelRequestException` when Zitadel refuses the request, instead of returning an empty array.

### Added

- Coverage tooling: composer `coverage` and `coverage:md` scripts plus `tools/clover-to-markdown.php` (PHPUnit Clover → Markdown summary under `build/coverage/`), matching the other `oihana/php-*` libraries. The unit suite now reaches **100% line, method and class coverage** (1190/1190 lines) — see the per-lot `### Tests` entries below for how the Zitadel client surface, session plumbing and Console command were brought under test without a live Zitadel instance.
- Continuous integration: GitHub Actions `ci.yml` (composer validate + PHPUnit on PHP 8.4) and `docs.yml` (phpDocumentor build + GitHub Pages deploy) workflows.
- `SessionCreatorTrait::createSession()`: new optional `?string $clientIp`
  parameter — the client address already vetted by the caller, stored on
  insert and on every refresh. When omitted, the address is still resolved
  through `getClientIp( $request )` as before.
- `DeviceMemory`, what remembers the devices of the users : `remember( $userKey , $userAgent )` tells whether a device is new.
  A host of `SessionCreatorTrait` that declares `?DeviceMemory $deviceMemory` gets `session.newDevice` on each session it
  creates. A session that goes on keeps what it said. A memory that fails is logged, and the session is created without it ;
  a host that declares nothing works as before.
- `ZitadelRequestException` (`oihana\zitadel\exceptions`), thrown when Zitadel refuses a
  listing : it carries the HTTP verb, the path, the error tag of `ZitadelError` and the HTTP status
  (`0` when no answer was received).
- `ZitadelClientTrait::LIST_PAGE_LIMIT` (100), the results asked per page when a list is read page
  after page, and the two protected helpers that read the `_search` endpoints : `requestPage()` (one
  page) and `requestAllPages()` (every page, until a short one).
- `ZitadelClientAdministratorTrait::countAdministratorRoles( $userId )`, used by `ZitadelClient` : the
  number of administrator roles of a user (instance, organization, project, project grant), read
  from the `totalResult` of the v2 `ListAdministrators` call. Zitadel lists only the roles the service
  account may read, but counts them all : the count tells whether a user administers something,
  whatever the service account sees. A refused call, or an answer that cannot be read, throws a
  `ZitadelRequestException` ; an answer without `totalResult` and without any administrator counts
  zero, as the JSON mapping of protobuf leaves a zero out. With it : `ZitadelEndpoint::ADMINISTRATORS`,
  `ZitadelConnect` (the Connect protocol version header the call asks for) and the `Zitadel`
  constants of its body (`FILTERS`, `IN_USER_IDS_FILTER`, `IDS`, `PAGINATION`, `TOTAL_RESULT`,
  `ADMINISTRATORS`).
- `ZitadelClientTrait::requestRaw()`: new optional `array $headers` parameter, sent after the
  authorization and the content type.

### Changed

- No magic string left in the client calls : the HTTP verbs, the keys of `requestRaw()`'s output, the keys of the
  endpoint placeholders, of the request bodies and of the objects the client returns now go through `HttpMethod`,
  `ZitadelOutput`, `ZitadelEndpointPlaceholder` and the `Zitadel` constants. New : the `Zitadel` traits
  `ApplicationTrait`, `MachineTrait`, `PasswordTrait`, `ResourceTrait` and `TargetTrait` ; the endpoints of the
  actions (`ZitadelEndpoint::TARGETS`, `TARGET_BY_ID`, `TARGETS_SEARCH`, `EXECUTIONS`) with the `TARGET_ID`
  placeholder, the target by id now resolved through `resolveEndpoint()` ; `ZitadelClientTargetTrait::PAYLOAD_TYPE_JSON`
  and `TIMEOUT_FORMAT` ; `ZitadelClientRoleTrait::DEFAULT_ROLE_GROUP`. Every value is unchanged : the requests and the
  results are the same.
- **Breaking —** `listUsers()`, `listRoles()` and `searchApplications()` throw a
  `ZitadelRequestException` when Zitadel refuses the request, where they returned `[]`. A refused
  listing read as an empty one let a caller comparing it with its own records take every record for
  an orphan. An answer without a `result` list is still an empty list.
  `findApplicationByClientId()` keeps its contract : it answers `null` when the listing is refused.
  `searchApplications()` now sends the `query` of the page (offset and limit) where it sent an empty
  body.

- CI (`docs.yml`): bumped the GitHub Pages actions to their Node 24 releases
  to clear the "Node.js 20 is deprecated" runner warnings —
  `actions/configure-pages` v5 → v6, `actions/upload-pages-artifact` v3 → v5
  (which now wraps `actions/upload-artifact` v7), and `actions/deploy-pages`
  v4 → v5. No behaviour change.
- Dev dependency: bumped `phpunit/phpunit` from `^12` to `^13` (13.2.1).
  The suite passes unchanged at 100% coverage; the only required change was
  dropping the now-deprecated `->expects( $this->any() )` invocation-count
  expectation from the mock builders in favour of the plain stub style
  (`->method( … )->willReturn*( … )`), which PHPUnit 13 will enforce in
  PHPUnit 14. No production code changed.
- Test config (`phpunit.xml`): now fails the suite on deprecations
  (`failOnDeprecation` + `failOnPhpunitDeprecation`), matching the existing
  strict gates (`failOnRisky` / `failOnWarning` / `failOnSkipped` / …), and
  bumped the schema reference from `12.0` to `13.0`. The suite stays green.
- Test config (`phpunit.xml`), PHPUnit 13.3: the schema moves to `13.3`,
  `cacheResult` (deprecated, dropped in 14) becomes
  `recordTestRunHistory="false"`, and `executionOrder` drops `defects`, which
  cannot sort without a recorded history and was inert anyway. `composer test`
  exited 1 on a fully green suite once 13.3 was installed. Aligns with
  `oihana/php-core` and `oihana/php-middleware`; no test code changed.
- Test config (`phpunit.xml`), PHPUnit 13.5: the schema moves to `13.5` and
  `executionOrder="depends"` (deprecated, dropped in 14) becomes
  `resolveDependencies="true"`. The CI, which installs the latest `^13`,
  exited 1 on a fully green suite once 13.5 was released. The dev dependency
  `phpunit/phpunit` moves from `^13` to `^13.5`, the first release that knows
  this schema; no test code changed.
- `ZitadelClientTrait`: the internal Guzzle client is now built through a
  single overridable `protected createHttpClient( array $config ): Client`
  factory instead of two inline `new Client( … )` calls in `refreshToken()`
  and `requestRaw()`. Pure testability seam — production behaviour is
  unchanged (the factory just wraps `new Client( $config )`) and the public
  API is untouched. It lets the token-refresh and request plumbing be unit
  tested against a Guzzle `MockHandler` without a live Zitadel instance.

### Fixed

- `listRoles()` and `searchApplications()` read every page of the project. `listRoles()` read the
  first 100 roles only, and `searchApplications()` the first page Zitadel answers by default : a role
  or an application past it was never seen.

- `ZitadelClientUserTrait::setUsername()`: the V2 UpdateUser endpoint
  (`PATCH /v2/users/{userId}`) resolves the user type from a `oneof type`
  (`human` | `machine`) discriminator carried by the request body. The
  method used to send only the top-level `username`, which left the oneof
  unset — Zitadel rejected every call with HTTP 501
  `user type is not implemented` and the login key was never updated
  (silently for callers that ignored the structured result). The body now
  ships an empty `human` object next to the `username`, selecting the human
  branch without touching any profile / email / phone field. Verified
  against a live Zitadel instance: 501 before the fix, 200 + effective
  rename after. The unit test that asserted the *absence* of the `human`
  key (and thereby locked in the broken payload) is inverted accordingly.

### Security

- `SessionCreatorTrait::createSession()` resolved the session address itself
  through `getClientIp()` with no trusted-proxy list, which believes
  forwarding headers as sent : it kept the first `X-Forwarded-For` entry,
  written by the client. A client calling the API directly could therefore
  record the address of its choice in its own session. An application that
  resolves the address once against its trusted proxies can now pass it
  through `$clientIp`, and the session records the same address as the rest
  of the application. Callers that do not pass it keep today's behaviour.

### Tests

- Coverage drive (lot 1 — foundations, no HTTP): full unit coverage for the
  helper `getZitadelClient()` (every DI resolution branch: direct instance,
  `init` array, PSR-11 service name, default fallback), the `ZitadelOutput`
  and `ZitadelOutcome` structured-response factories, `ZitadelScope`
  (`compose()` / `projectAudience()`), `ZitadelMessageKeyword::bodyMatchesAny()`,
  `ZitadelOutcomeTrait::extractZitadelMessage()` and the DI side of
  `ZitadelClientTrait`. The `enums/` and `helpers/` directories now sit at
  100% line coverage; overall line coverage rises 37.17% → 40.37%.
- Coverage drive (lot 2 — client traits, group 1): full unit coverage for
  `ZitadelClientUserTrait` (`getUser`, `deleteUser`, `findUserByEmail`,
  `listUsers`, `updateUserProfile` and the `setEmail(verified: true)`
  admin-trusted branch — completing the trait to 100%),
  `ZitadelClientTargetTrait` (Targets + Executions: `createTarget` body
  shape / Go-duration timeout clamping, `deleteTarget`, `listTargets`,
  `setEventExecution`), `ZitadelClientPasswordTrait` (reset-code, reset-link
  with/without URL template, current-password and verification-code change
  flows) and the last two branches of `ZitadelClientServiceTrait`
  (`createUserKey` / `grantUserOnProject` empty-success-body guards). The
  four traits sit at 100% line coverage; overall line coverage rises
  40.37% → 50.71%. No production code changed.
- Coverage drive (lot 3 — client traits, group 2): full unit coverage for
  `ZitadelClientRoleTrait` (project-scoped create/delete/update/grant/list,
  default vs explicit group, immutable-key invariant, empty/failed list
  guards), `ZitadelClientApplicationTrait` (`getProjectName` resolution +
  memoization + null guards, `deleteApplication`, `searchApplications`
  empty/non-array guards, `findApplicationByClientId` matching on
  oidcConfig/apiConfig + active-state mapping) and
  `ZitadelClientSessionTrait` (`getSession`, `getSessionRaw` + timeout
  forwarding, `listUserSessions` query shape, `revokeSession` + timeout).
  The three traits sit at 100%; `traits/client` reaches 83.9% (only the
  base `ZitadelClientTrait` HTTP layer remains). Overall line coverage
  rises 50.71% → 61.14%. No production code changed.
- Coverage drive (lot 4 — base HTTP layer): full unit coverage for the base
  `ZitadelClientTrait` via the new `createHttpClient()` seam and a Guzzle
  `MockHandler` — `resolveEndpoint()` (single/multiple/no/unmatched
  placeholders), `getAccessToken()` + `refreshToken()` (fetch, caching,
  missing `expires_in` default, missing `access_token`, transport failure +
  logging), `requestRaw()` (JSON decode, empty body, Bearer + JSON wire
  shape, timeout forwarding/default, NO_TOKEN / HTTP_ERROR / TRANSPORT_ERROR
  mapping) and `request()` (body on success, null on failure). `traits/client`
  reaches 100%; overall line coverage rises 61.14% → 67.73%.
- Coverage drive (lot 5 — partially-covered traits): completed
  `SessionCreatorTrait` (lifecycle gate refusing non-active / null-status
  users, app-label refresh on session update, best-effort error swallowing
  in `createSession`, the `isSidRevoked` lookup-failure branch, and the
  previously-untested `recordSuccessfulLogin` — early returns, counter bump
  on subsequent login, first-login activation, update-failure swallowing —
  plus `markInvitationAccepted` pending/no-pending/failure paths) and
  `OAuthClientResolver` (`upsertLocal` missing-clientId no-op and
  storage-failure swallowing, Zitadel-fetch and local-lookup failure
  branches). The `(root)`, `traits` and `traits/client` directories now sit
  at 100%; overall line coverage rises 67.73% → 74.12%. No production code
  changed — every uncovered line was a guard or best-effort catch behaving
  as documented.
- Coverage drive (lot 6 — `ZitadelWebhookCommand`, final): end-to-end
  coverage of the Symfony Console command via `CommandTester` with the
  Zitadel V2 API mocked at the `ZitadelClient` boundary — `execute()` guards
  (missing client / catalog, unknown action, default `list`, the catch-all
  error handler) and every action handler (`list` incl. `--mine` filter,
  `delete` incl. interactive picker / confirm / cancel, `install`,
  `rotate`, `show`, `uninstall` incl. `--purge-config`) with their success,
  permission-denied (403 + remediation hint), descriptor-missing,
  context-missing and listing/creation-failure branches, plus the
  `writeSecretOrWarn` file-I/O failure paths (unreadable target, backup
  write failure, target write failure). The `commands/` directory reaches
  100%; **overall coverage reaches 100% line / method / class
  (1190/1190 lines)**. No production code changed — no bug surfaced.
- Session client address: three tests — the address passed through
  `$clientIp` wins over a forged `X-Forwarded-For` on insert and on refresh,
  and the request's own address is still used when none is passed. The first
  two fail against the previous code.

## [0.1.0] - 2026-06-21

### Changed

- `ZitadelWebhookCommand`: the public-reachability check now delegates to the
  new `oihana\http\helpers\url\isPublicUrl()` helper from oihana/php-http
  (dev-main ≥ `22df5e7`) instead of the in-class `isPublicBaseUrl()`. Behaviour
  is a strict superset of the old method: IP literals are handed to
  `isPublicIp()`, so private / reserved IPv6 ranges (RFC 4193 `fd00::/8`, …) are
  now rejected too, and bracketed IPv6 hosts (`[::1]`) are normalised before the
  test. All previously covered cases (FQDN, public IPv4, `localhost` /
  `*.localhost`, loopback, RFC 1918, `172.x` boundaries, empty / malformed
  input) behave identically.
- `ZitadelWebhookCommand`: the descriptor secret is now written to a
  caller-injected config file (new `CONFIG_FILE` init key) instead of a
  guessed project-root `config.toml`. A missing target file is created; an
  existing one is backed up to `<file>.bak` before the in-place rewrite. When
  no target is injected the snippet is printed for manual paste. Removed the
  `findRootConfigPath()` filesystem walk (and `CONFIG_LOOKUP_DEPTH`) and the
  project-specific `config.toml` / `bun refresh` wording from messages and
  docblocks — the command is now path-agnostic.
- docs(`wiki/{fr,en}/webhooks.md`): synced the webhook guide with the
  path-agnostic command. Dropped the stale `--inject` flag (the secret is
  written automatically on `install` / `rotate`), rewrote the actions/options
  tables to the real CLI surface (`--endpoint`, `--mine`, `--purge-config`,
  `--yes`; positional `<key>`; default action `list`), and genericised the
  project-specific wording (hard-coded `config.toml`, `bun refresh`) into
  neutral "your configuration" / "rebuild your configuration" language.
- Dependencies: dropped the now-unused `oihana/php-system` requirement. `php-zitadel` consumes no `php-system` namespace directly; the focused split packages it needs (e.g. `oihana/php-logging`, `oihana/php-traits`) are pulled transitively through `oihana/php-arango`, `oihana/php-auth` and `oihana/php-commands`. Removes the heavy Slim/Twig/Symfony stack from the dependency tree. No code or public-API change.

### Added

- Initial scaffold: Composer manifest, PHPUnit 12 + phpDocumentor 3 configuration, MPL-2.0 license, README, CHANGELOG, sibling-aligned folder layout (`src/`, `tests/`, `wiki/`, `assets/`), one `autoload.files` entry (`getZitadelClient.php`).
- Source code under `src/oihana/zitadel/` (35 PHP files):
  - `ZitadelClient.php` — entry-point Guzzle client composed of 8 trait families.
  - `OAuthClientResolver.php` — TTL-bound in-process cache + ArangoDB `oauth_clients` mirror + Zitadel Management API fallback.
  - `commands/ZitadelWebhookCommand.php` — Symfony Console command for declarative webhook sync.
  - `enums/` (14 files): `ZitadelAppAuthMethod`, `ZitadelCookie`, `ZitadelEndpoint`, `ZitadelEndpointPlaceholder`, `ZitadelError`, `ZitadelErrorId`, `ZitadelGrant`, `ZitadelMessageKeyword`, `ZitadelOutcome`, `ZitadelOutput`, `ZitadelQueryMethod`, `ZitadelScope`, `ZitadelSessionField`, `ZitadelSessionSearchParam`.
  - `helpers/getZitadelClient.php` — DI helper that resolves the Zitadel client from a PSR-11 container.
  - `schema/constants/Zitadel.php` + `schema/constants/traits/` (3 traits): `QueryTrait`, `RoleTrait`, `UserTrait`.
  - `traits/SessionCreatorTrait.php` — ArangoDB session lifecycle (upsert, sid anchoring, first-login activation, invitation acceptance).
  - `traits/ZitadelClientTrait.php` + `traits/ZitadelOutcomeTrait.php` — base client composition + outcome enum routing.
  - `traits/client/` (8 traits): `ZitadelClientApplicationTrait`, `ZitadelClientPasswordTrait`, `ZitadelClientRoleTrait`, `ZitadelClientServiceTrait`, `ZitadelClientSessionTrait`, `ZitadelClientTargetTrait`, `ZitadelClientTrait`, `ZitadelClientUserTrait`.
  - `webhooks/` (2 files): `ZitadelWebhookCatalog`, `ZitadelWebhookDescriptor`.
- Test suite under `tests/oihana/zitadel/` (8 PHP files): `OAuthClientResolverTest`, `commands/ZitadelWebhookCommandTest`, `enums/ZitadelErrorIdTest`, `traits/SessionCreatorTraitTest`, `traits/client/ZitadelClientServiceTraitTest`, `traits/client/ZitadelClientUserTraitTest`, `webhooks/ZitadelWebhookCatalogTest`, `webhooks/ZitadelWebhookDescriptorTest`. Unit-only — no live Zitadel instance required.
- Bilingual user guides under `wiki/{fr,en}/`: README index + webhooks page (existing). Further pages (getting-started, OIDC flow, sessions) to be added in subsequent commits.
- `ZitadelWebhookCommand` — permission-aware feedback: when a management call is refused with HTTP 403, the command prints an actionable remediation hint (grant the service account a manager role allowed to manage Actions/Targets — an instance-level capability, typically *IAM Owner*). Wired on Target creation, Execution binding, Target listing and Target deletion.
- `ZitadelWebhookCommand` — least-privilege reminder printed after a successful `install` / `rotate`, inviting the operator to revoke the elevated, instance-level role that day-to-day API traffic does not need.
- `ZitadelWebhookCommand::isPermissionDenied()` — public static predicate that detects an HTTP 403 (Forbidden) outcome in a structured client result.

### Removed

- `ZitadelWebhookCommand::isPublicBaseUrl()` — superseded by oihana/php-http's `oihana\http\helpers\url\isPublicUrl()`. Its dedicated unit tests were dropped as well, the helper being covered by php-http's own suite.

### Changed

- `ZitadelWebhookCommand::findTargetByName()` is now a pure search over a pre-loaded Target list (`(array $targets, string $name)`); callers fetch the instance Targets through `loadTargets()` first. A listing failure (e.g. HTTP 403) now surfaces the permission hint and aborts, instead of being silently treated as "Target not found" — fixing the misleading "run install first" message on `rotate` when the service account lacks rights. Removes the duplicated listing path.
- `SessionCreatorTrait::extractClaimsFromAccessToken()` decodes the JWT payload through `oihana\core\encoding\base64UrlDecode()` (strict base64url alphabet validation) and returns `null` when decoding fails, rather than passing non-validated bytes to `json_decode()`.
- `ZitadelWebhookCommand` housekeeping: removed an unused import and migrated structured-result key access to `ZitadelOutput::*` constants.

### Tests

- `ZitadelWebhookCommandTest` — added coverage for `isPermissionDenied()`, the permission and least-privilege hints, and the pure `findTargetByName()` lookup.
- `SessionCreatorTraitTest` — added coverage for `extractClaimsFromAccessToken()` (valid JWT, wrong segment count, malformed base64url payload, non-object payload).
