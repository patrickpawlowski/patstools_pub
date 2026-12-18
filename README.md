# patstools_pub

## Note attachment reconciliation

Run `cna` inside sugarutils for a monthly comparison of active Notes with local
attachment files. Use `cna daily` to pinpoint the boundaries of a missing period.
This is a manual command, not part of the startup or quick Sugar Checkup.

The command reads Notes with a nonempty filename and scans the configured
`upload_dir` (default `upload`) once recursively. It matches each Note ID to a
regular-file basename, supporting both flat and hashed directory layouts.
Periods use `notes.date_entered` as stored, not filesystem modification dates.
Deleted Notes are excluded. Directories named after IDs do not count as files;
zero-byte files do. Duplicate file basenames count only once in the inventory.

Each successful run prints counts and creates a private, uniquely named
`sugarutils-note-attachments-*` directory under the system temporary directory:

- `summary.tsv`: period, attachment count, present and missing counts, plus totals.
- `missing.tsv`: Note ID, original filename, creation date, Note name and parent
  type/ID. A no-missing result produces a header-only file, never a stale report.
- `context.txt`: instance, scan time, upload path and comparison limitations.

The database and upload contents are not modified. Reports contain customer
metadata; retain/share them appropriately and remove them when no longer needed.
An unreadable directory, nested symbolic link, or failed query aborts the check
instead of producing misleading missing counts. The upload root itself may be a
symlink to a local directory. Remote/object storage is not checked. This is an
existence comparison, not proof that files are readable or intact. Run while
uploads/restores are idle; filesystem and database reads are not an atomic
snapshot. Note creation time may differ from attachment upload/replacement time.

Regression tests: `php tests/NoteAttachmentsTest.php`.

## Documents extraction

In sugarutils, enter `untar filename.tar.gz`, or enter `untar` to be prompted
for the downloaded archive path. Requires
Python 3 on the instance host; no extra helper download or root access is needed.
Run from the Sugar instance root as the instance user.

Automatic extraction recognizes names such as
`example_cloud_2026_12_03T16_40+00_00_v26.2.1_docs.tar.gz` and samples up to ten
regular files for the `upload/` layout, including files directly inside upload.
Unknown names or nested customer layouts are shown for manual investigation;
the command does not guess a strip-components value.

After `EXTRACT` confirmation, extraction runs in the foreground and replaces
matching regular files under upload. It retains other files and the archive.
Every entry is checked, not just the sample: paths outside upload, links,
special files and sparse files are rejected. Existing destination directories
must not be symlinks. Archive ownership and permission metadata are not applied;
new directories/files are private to the instance user. Do not run concurrent
restores or change destination paths during extraction.

Elapsed minutes and outcomes are appended to `cloud_support/untar.log` as JSON
lines. Failures can leave already-extracted files in place; there is no rollback.
Inspect the result before retrying or manually deleting the archive. These
durations are not automatically sent to Wheelhouse.

Publish/deploy the updated `sugarutils.php` through the existing distribution
process, then download a fresh sugarutils on the instance before testing.
Local regression tests: `python3 tests/DocumentsExtractorTest.py`.
# Session prompt and launcher

Source `sugarutils-shell.bash` in Bash to define the `sugarutils` command.
On its first successful instance lookup, it sets the current shell prompt to
`YYYY-MM-DD HH:MM [instance folder]$`. A non-exported shell variable prevents
repeat lookups. Failed lookups are retried on the next launch. No profile files
are changed. Each launch downloads and runs a fresh copy of sugarutils; failed
downloads do not run a stale copy. The downloaded temporary script is removed
when PHP exits. Source this helper only once per shell session; then use
`sugarutils` instead of the old download-and-run command.

The PHP command's own prompt also shows the date/time, short instance name and
folder. PHP cannot change its parent shell prompt without the sourced helper.
