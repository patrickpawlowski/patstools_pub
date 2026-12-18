#!/usr/bin/env bash
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
export TMPDIR=$work
instance-info() { echo call >> "$work/lookups"; printf '%s\n' "${test_instance:-henpicked.sugaropencloud.uk}"; }
wget() { return 0; }
php() { return 0; }
source "$root/sugarutils-shell.bash"
PS1=original
sugarutils
[[ $PS1 == '\D{%Y-%m-%d %H:%M} [henpicked \W]\$ ' ]]
sugarutils
[[ $(wc -l < "$work/lookups") -eq 1 ]]
[[ $(declare -p _sugarutils_prompt_configured) != 'declare -x '* ]]
unset _sugarutils_prompt_configured
test_instance='$(touch BAD).example.com'
PS1=original
sugarutils
[[ $PS1 == original && ${_sugarutils_prompt_configured:-} != 1 ]]
[[ ! -e BAD ]]
echo 'Shell prompt tests passed.'
