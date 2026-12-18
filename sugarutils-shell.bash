# Source this file in Bash; executing it cannot change the parent shell's prompt.
unalias sugarutils 2>/dev/null || true
sugarutils() {
    if [[ ${_sugarutils_prompt_configured:-} != 1 ]]; then
        local instance_name
        if instance_name=$(instance-info -i) && [[ -n $instance_name ]]; then
            instance_name=${instance_name%%.*}
            # Only accept literal hostname characters in a prompt expanded by Bash.
            if [[ $instance_name =~ ^[a-zA-Z0-9_-]+$ ]]; then
                PS1='\D{%Y-%m-%d %H:%M} ['"$instance_name"' \W]\$ '
                _sugarutils_prompt_configured=1
                export -n _sugarutils_prompt_configured
            fi
        fi
    fi
    (
        script=$(mktemp "${TMPDIR:-/tmp}/sugarutils.XXXXXXXX.php") || exit 1
        trap 'rm -f -- "$script"' EXIT
        wget -q --https-only \
            https://raw.githubusercontent.com/patrickpawlowski/patstools_pub/refs/heads/main/sugarutils.php \
            -O "$script" || exit 1
        php "$script" "$@"
    )
}
