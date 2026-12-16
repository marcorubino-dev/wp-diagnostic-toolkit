# RuleResult contract (migration v1)

**Status:** Implementation-aligned contract for the current normalized diagnostic result model. This document records the migration contract; it does not imply that every future integration or consumer described elsewhere is implemented.

## Purpose

Normalize diagnostic output so collectors, rules, reporting, and the admin UI do not depend on module-specific associative arrays. This document defines the normalized result contract used by the current migration implementation. Legacy diagnostic arrays are adapted by `LegacyResultAdapter`, normalized results are validated by `RuleResult`, and `DiagnosticResultPresenter` maintains compatibility with the existing admin templates.

## Required fields

- `id`: explicitly declared, stable machine-readable identifier in the form `<module_id>.<check_id>` (for example, `environment.php_version`). The check segment uses lowercase `snake_case`, starts with a letter, and must not be derived from presentation text by native producers.
- `title`: concise human-readable label.
- `outcome`: `pass`, `finding`, `error`, or `skipped`.
- `error_code`: optional stable machine-readable category for manager-generated or native error results. Supported values are `module_execution`, `module_output`, `invalid_result`, and `duplicate_result`; it is valid only when `outcome` is `error`.
- `severity`: `none`, `info`, `warning`, or `critical`.
- `description`: what was checked and what the result means.
- `value`: scalar or null; the observed value, when applicable.
- `recommendation`: string or null; a proposed next step, not an automatic action.
- `evidence`: legacy string, legacy unversioned array, or a versioned structured evidence record. Evidence must explain what supports the result without exposing secrets.
- `module`: stable module identifier such as `environment`, `plugins`, or `server`. Module IDs start with a lowercase letter and use lowercase letters, digits, underscores, and hyphens; dots are reserved as the separator in finding IDs.

## Legacy adapter input validation

`LegacyResultAdapter::adapt()` is a compatibility boundary, not a permissive type-coercion layer:

- `module_id` must be a stable lowercase module identifier without dots.
- `name` must be a non-empty string and `status` must be one of the four explicitly mapped legacy statuses.
- An explicitly supplied `id` must be a non-empty string. A valid unnamespaced check ID is qualified with the supplied module; an already namespaced ID must use that same module. Invalid explicit IDs are rejected rather than replaced.
- When `id` is omitted, a compatibility ID may be derived from `name`. This fallback is not a stability guarantee and is not permitted for new native producers.
- `description`, when supplied, must be a string. When omitted, the adapter supplies a compatibility description.
- `value` must be scalar or null; `recommendation` must be a string or null; `evidence` must be a string, array, or null. Objects and other unsupported types are rejected by the normalized `RuleResult` validation rather than silently coerced.
- Legacy evidence strings and unversioned arrays are preserved during migration. Versioned evidence arrays are validated against the v1 envelope.

The adapter preserves valid legacy values; it does not sanitize arbitrary objects into displayable text. Bulk adaptation also rejects duplicate normalized IDs and returns an ordered list of `RuleResult` objects.

## Evidence structure

New producers should use the versioned `wpdt.evidence.v1` associative array:

- `schema`: required identifier, exactly `wpdt.evidence.v1`.
- `summary`: required human-readable statement describing the evidence.
- `source`: optional identifier for the value source, such as `PHP_VERSION`.
- `method`: optional API, function, constant, or operation used to obtain the evidence.
- `observed_value`: optional scalar or null; the value actually observed by the check.
- `limitations`: optional list of non-empty strings describing what the evidence does not establish.

The v1 envelope rejects unknown fields and malformed values. Legacy strings and unversioned arrays remain accepted during migration; they are not silently upgraded to structured evidence. The core regression suite also verifies that the documented minimal envelope remains valid when optional metadata is absent, rejects unknown fields and malformed observed values, and preserves the complete structured envelope through both the legacy adapter and admin presenter. Observation timestamps are intentionally excluded until producers can supply a reliable collection time. Structured evidence is formatted as readable text for existing admin templates while the original envelope remains available to integrations.

The environment loopback check records the WordPress HTTP API source, GET method, returned HTTP status when available, and limitations of interpreting that response. The environment regression suite validates the complete evidence envelope for every environment result and exercises loopback success, redirect, client error, server error, missing status, informational status, and transport failure paths. It does not expose raw transport error messages or claim that a successful home-page response verifies authenticated routes or background processing. The environment version, database version, debug constants, memory constant, and configured URL schemes also use structured evidence. The PHP & Server Configuration diagnostic records the runtime directives and PHP extension availability checks with their inspection methods and scope limitations. The HTTP & SSL diagnostic records the configured home URL response, request method, observed status, TLS verification outcome, and scope limitations in the same evidence envelope. It omits raw transport errors and redirect destinations. The Disk Space diagnostic records the filesystem capacity values returned for the WordPress installation location, while explicitly stating that these values may not represent hosting-account quotas or per-directory limits. It omits the absolute installation path. The WordPress Themes diagnostic records installed theme counts, active theme metadata, child-theme parent resolution, and cached update information using the same versioned evidence envelope. Update evidence is explicitly limited to the currently cached WordPress response and does not independently verify vendor releases or compatibility. The Multilingual & WooCommerce diagnostic records plugin inventory and runtime detection, cart/session inspection boundaries, and translation-mapping limitations in the same evidence envelope. When the plugin inventory cannot be retrieved, the module reports availability as undetermined rather than claiming supported integrations are absent. Detection of supported multilingual plugins does not verify translation configuration or product mappings.

## Optional metadata

- `confidence`: `direct`, `inferred`, or `unknown`. It describes the basis for the result, not its technical impact or severity. The default is `unknown`; producers must not claim direct observation or inference unless their implementation can support that distinction.
- The admin interface and copied reports render these values as **Direct observation**, **Inferred**, and **Not assessed**. Legacy results remain `unknown` until their producers provide an explicit confidence value.

## Semantics

- `pass` means the check ran and its configured condition passed. Severity must be `none`.
- `finding` means the check ran and found a condition worth reporting. Severity must be `info`, `warning`, or `critical`.
- `error` means the check could not produce a trustworthy result because its execution failed. It must not be reported as a confirmed site defect; include safe diagnostic evidence where possible.
- `skipped` means the check was intentionally not run, for example because a prerequisite was unavailable.
- Severity describes technical impact; priority is a later report-level decision and must not be inferred from severity alone.
- A recommendation is advisory. The plugin remains read-only and must not change site configuration or execute repairs.

## Legacy mapping

The current Toolkit uses `status` values `pass`, `info`, `warning`, and `critical` in result arrays.

| Legacy status | New outcome | New severity |
| --- | --- | --- |
| `pass` | `pass` | `none` |
| `info` | `finding` | `info` |
| `warning` | `finding` | `warning` |
| `critical` | `finding` | `critical` |

The legacy mapping is intentionally explicit. The manager represents module execution failures and malformed outputs as `error` results. These results expose an optional `error_code` (`module_execution`, `module_output`, `invalid_result`, or `duplicate_result`) so consumers can branch on a stable category rather than parsing a title. Manager-generated errors use the `wpdt.evidence.v1` envelope with `DiagnosticManager` as the source, a safe summary, and an explicit limitation; raw exception classes and messages are not exposed. Native `RuleResult` instances may also use `skipped` when a check is intentionally not applicable. The legacy presenter maps both to an informational or warning-compatible status while retaining the normalized `outcome` field.

## Stable identifier rules

1. Every `RuleResult` ID must match `<module_id>.<check_id>` and its prefix must equal the result's `module` field.
2. The check segment must match lowercase `snake_case` (`[a-z][a-z0-9]*(?:_[a-z0-9]+)*`).
3. Native diagnostic producers must declare IDs explicitly. Titles, descriptions, values, severity, and translations must never determine identity.
4. An ID identifies the check, not its current state. It remains unchanged when the outcome or severity changes.
5. IDs are unique across the complete diagnostic snapshot, not merely within one module.
6. Once exposed through a published integration contract, an ID is immutable. A necessary rename requires a documented migration rather than silent replacement.
7. `LegacyResultAdapter` temporarily qualifies old explicit check IDs with their module and can derive a fallback from a legacy title. This is a compatibility bridge only; those fallback IDs are not a stability guarantee and must not be used by new native producers.
8. Synthetic manager errors use the same namespace and check-segment grammar (for example, `environment.error_module_execution`).

## Existing identifier migration

The multilingual and WooCommerce diagnostic previously exposed four explicit, unnamespaced IDs. Their check segments are preserved; only the module namespace is added.

| Previous ID | Stable ID |
| --- | --- |
| `woocommerce_detected` | `multilingual_woocommerce.woocommerce_detected` |
| `multilingual_plugin_detection` | `multilingual_woocommerce.multilingual_plugin_detection` |
| `cart_session_scope` | `multilingual_woocommerce.cart_session_scope` |
| `translation_mapping` | `multilingual_woocommerce.translation_mapping` |

Other integrated diagnostics previously relied on the legacy adapter's title-derived fallback and did not expose explicit check IDs. Their new IDs are now declared by the diagnostic producers and covered by exact-set regression tests.

## Non-goals for v1

- No global health score or severity weighting.
- No database persistence or audit history.
- No automatic remediation.
- No breaking change to the legacy presenter shape while diagnostic IDs are migrated.
- No assumptions that all collectors can run outside WordPress.

## Acceptance criteria

1. The contract is documented before runtime refactoring.
2. Existing diagnostics can be adapted without losing valid legacy labels, values, descriptions, recommendations, or evidence; malformed optional fields are rejected rather than silently coerced.
3. Versioned structured evidence validates its schema, required summary, optional source and method, observed value, and limitations; legacy evidence remains compatible.
4. Unknown outcomes and severities are rejected; they are not silently presented as healthy.
5. Reporting can count passed checks, findings by severity, errors, and skipped checks separately.
6. Unit tests cover valid states, invalid combinations, and legacy mapping before the new contract becomes the dashboard's source of truth.
7. Every integrated diagnostic check declares an explicit namespaced ID, including checks generated from bounded runtime inventories.
8. A `RuleResult` with a missing module prefix, mismatched module prefix, or invalid check segment is rejected.
9. Module registration rejects IDs containing the reserved namespace separator.
10. Synthetic error results conform to the same ID grammar.