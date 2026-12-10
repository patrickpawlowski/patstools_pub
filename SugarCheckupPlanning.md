# Sugar Checkup planning

Shelved on 2026-12-06 for discussion on Friday, 2026-12-11. This is a plan,
not authorization to implement fixes, remove files, or deploy anything.

## Goal

Grow sugarutils' own useful, read-only Health Check incrementally. Whenever we
find a recurring issue, consider a detection check, its cost, and actionable
guidance. Share checks between standalone commands and checkup modes.

## Proposed run levels

- Automatic on startup: very cheap checks and concise warnings only.
- `scu`: manually invoked quick check.
- `scu full`: deep check, taking as long as necessary. Add options for expensive
  checks when actual needs emerge. Reuse startup results where appropriate.

## Quick checks

- Existing enum fields missing dropdown lists and database collation checks.
- Root anomalies from What's this (`wt`). Whitelist only the specific hidden
  files: .bash_history, .htaccess, .mysql_history, .viminfo, .wget-hsts.
  Do not blanket-ignore hidden files.
- Standalone wt retains file details. Checkup shows recursive file counts per
  unexpected directory: (1 file), (19 files), (empty). Report unreadable paths
  distinctly rather than calling them empty. Inspect current implementation
  before deciding counting and symlink behavior.
- Sizes of the two main language-extension folders; confirm exact paths and
  thresholds from existing assessment code. Suggest `lea` for details when
  suspicious. Do not run the full slow assessment in quick mode.
- Detect forked core modules and legacy Customer Journey files. Compact findings
  only, no full file list and no automatic cleanup.

## Deep checks

- Bean registration: identify registered bean classes that do not extend
  SugarBean. Account for known non-bean exceptions such as Configurator. Isolate
  class-loading failures and review bootstrap side effects before implementation.
- Core vardef conflicts against the applicable core version: changes to field
  types, especially character to text, and database-backed fields changed to
  non-db. Findings require investigation, not automatic fixes.
- Full language assessment and future expensive checks.

## Legacy Marketo investigation

Current example: caltechdev has files from old Sugar 7 Marketo packages across
Ext, clients, include, metadata, and themes. Current integration support status
is not established. Capture reliable package names/versions and distinctive
file or vardef signatures during investigation. Do not classify every Marketo
filename as obsolete or safe to remove. Detection should advise reviewing
package history and active integrations before removal.

## Output

Linux boot-style progress: show 'Checking ...' transiently, then replace that
line with a permanent result. User requested green check, warning, and stop
symbols for success, suspicious findings, and errors. Multiple warnings remain
visible while the next check runs. Redirected logs use plain lines without
cursor controls. Distinguish failures from checks that could not run; finish
with a concise summary. Unexpected files are not necessarily unsafe files.

## Next discussion

Review current scu/wt implementations and existing startup checks. Agree which
checks belong in the automatic tier, then implement in small tested increments.
All proposed checks are observational; remediation remains a separate deliberate
action. Avoid loading arbitrary custom PHP in the main checker without isolation.
