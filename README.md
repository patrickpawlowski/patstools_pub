# patstools_pub

## Documents extraction

In sugarutils, enter `untar` and supply the downloaded archive path. Requires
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
