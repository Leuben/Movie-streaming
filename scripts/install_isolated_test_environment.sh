#!/bin/bash
set -Eeuo pipefail
umask 077
set -o noclobber
PATH=/usr/sbin:/usr/bin:/sbin:/bin
export PATH

PROJECT=/var/www/RwandaFlix
SNAPSHOT_HOME=/opt/rwandaflix-test
SNAPSHOT_BASE="$SNAPSHOT_HOME/snapshots"
SNAPSHOT_ID=''
SNAPSHOT_DIR=''
MODE=''
SELINUX_MODE=Disabled
PASSWORD_SOURCE=/root/rwandaflix_test_db_password
TEST_USER=rwandaflix-test
TEST_GROUP=rwandaflix-test
TEST_HOME=/var/lib/rwandaflix-test
ETC_DIR=/etc/rwandaflix-test
POOL=/etc/php-fpm.d/rwandaflix-test.conf
VHOST=/etc/httpd/conf.d/rwandaflix-test.conf
APP_DB_CONFIG="$ETC_DIR/database.json"
RUNNER_CONFIG="$ETC_DIR/runner.env"
WRAPPER=/usr/local/sbin/rwandaflix-test
TEST_PORT=8008
TEST_SOCKET=/run/php-fpm/rwandaflix-test.sock
LOG_DIR=/var/log/rwandaflix-test
APACHE_ERROR_LOG="$LOG_DIR/apache-error.log"
APACHE_ACCESS_LOG="$LOG_DIR/apache-access.log"
PHP_ERROR_LOG="$LOG_DIR/php-error.log"

declare -a CREATED_FILES=()
declare -a CREATED_FILE_IDS=()
declare -a CREATED_FILE_META=()
declare -a CREATED_DIRS=()
declare -a CREATED_DIR_IDS=()
declare -a CREATED_DIR_META=()
declare -a ROLLBACK_REPORT=()
declare -a MANUAL_STEPS=()
declare -A CREATED_FILE_INDEX=()
declare -A CREATED_DIR_INDEX=()
declare -a CREATED_SELINUX_FCONTEXTS=()
declare -a CREATED_SELINUX_FCONTEXT_TYPES=()
declare -a CREATED_SELINUX_FCONTEXT_PATHS=()
declare -a REUSED_SELINUX_FCONTEXTS=()
declare -a REUSED_SELINUX_FCONTEXT_TYPES=()
SELINUX_PORT_ADDED=0
SELINUX_PORT_REUSED=0

STAGE_DIR=''
STAGE_DIR_ID=''
VERIFY_RUN_DIR=''
CREATED_USER=0
CREATED_GROUP=0
RELOAD_ATTEMPTED=0
RELOADS_OK=1
INSTALL_COMPLETE=0
ROLLING_BACK=0
TEST_UID=''
TEST_GID=''

restore_signal_traps() {
    trap 'on_signal INT' INT
    trap 'on_signal TERM' TERM
}

path_is_canonical_non_symlink() {
    local path=$1 type=$2 resolved
    [[ ! -L "$path" ]] || return 1
    resolved=$(realpath -e -- "$path") || return 1
    [[ "$resolved" == "$path" ]] || return 1
    if [[ "$type" == directory ]]; then [[ -d "$path" ]]; else [[ -f "$path" ]]; fi
}

source_file_list() {
    (
        cd "$PROJECT"
        find api -type f -name '*.php' -print0
        find backend/src -type f -name '*.php' -print0
        printf '%s\0' backend/config/database.php scripts/expire_subscriptions.php
        find tests -type f \( -name '*.php' -o -name '*.mjs' \) -print0
        find src -type f \( -name '*.js' -o -name '*.jsx' -o -name '*.mjs' \
            -o -name '*.ts' -o -name '*.tsx' -o -name '*.scss' -o -name '*.css' \) -print0
    ) | sort -zu
}

source_manifest() {
    (cd "$PROJECT" && source_file_list | xargs -0 --no-run-if-empty sha256sum --zero)
}

refresh_file_identity() {
    local path=$1 index=${CREATED_FILE_INDEX[$1]:-}
    [[ -n "$index" ]] || return 1
    CREATED_FILE_IDS[$index]=$(file_identity "$path")
    CREATED_FILE_META[$index]=$(safe_stat_meta "$path")
}

track_snapshot_tree() {
    local root=$1 path
    while IFS= read -r -d '' path; do
        [[ ! -L "$path" ]] || { fail "symlink appeared while constructing snapshot: $path"; return 1; }
        if [[ -d "$path" ]]; then
            if [[ -z "${CREATED_DIR_INDEX[$path]:-}" ]]; then record_directory_identity "$path"; fi
        elif [[ -f "$path" ]]; then
            [[ "$(stat -c '%h' -- "$path")" == 1 ]] || {
                fail "hard-linked source file is not allowed in snapshot: $path"; return 1;
            }
            if [[ -z "${CREATED_FILE_INDEX[$path]:-}" ]]; then record_created_file "$path"; fi
        else
            fail "unexpected object in source snapshot: $path"; return 1
        fi
    done < <(find "$root" -mindepth 1 -print0 | sort -z)
}

snapshot_content_manifest() {
    local root=$1
    (cd "$root" && find . -type f ! -name .source-manifest ! -name .snapshot-manifest -print0 \
        | sort -z | xargs -0 --no-run-if-empty sha256sum --zero)
}

selinux_custom_fcontext_type() {
    local pattern=$1 output
    output=$(semanage fcontext -l -C 2>/dev/null) || return 2
    awk -v wanted="$pattern" '$1 == wanted { n=split($NF, part, ":"); if (n >= 3) print part[3]; else exit 2 }' <<<"$output"
}

selinux_port_type() {
    local port=$1 output
    output=$(semanage port -l 2>/dev/null) || return 2
    awk -v wanted="$port" '
        function inspect_spec(spec, type, n, values, i, bounds) {
            n = split(spec, values, ",")
            for (i = 1; i <= n; i++) {
                gsub(/[[:space:]]/, "", values[i])
                if (values[i] ~ /^[0-9]+-[0-9]+$/) {
                    split(values[i], bounds, "-")
                    if (wanted >= bounds[1] && wanted <= bounds[2]) range_match[type] = 1
                } else if (values[i] ~ /^[0-9]+$/ && wanted == values[i]) exact_match[type] = 1
            }
        }
        $2 == "tcp" {
            for (i = 3; i <= NF; i++) inspect_spec($i, $1)
        }
        END {
            for (type in exact_match) { selected = type; exact_count++ }
            if (exact_count > 1) exit 2
            if (exact_count == 1) { print selected; exit 0 }
            for (type in range_match) { selected = type; range_count++ }
            if (range_count > 1) exit 2
            if (range_count == 1) print selected
        }
    ' <<<"$output"
}

selinux_preflight() {
    local command pattern expected actual socket_context run_context
    SELINUX_MODE=$(getenforce 2>/dev/null) || { fail 'could not read SELinux mode'; return 1; }
    [[ "$SELINUX_MODE" == Enforcing || "$SELINUX_MODE" == Permissive || "$SELINUX_MODE" == Disabled ]] || {
        fail "unexpected SELinux mode: $SELINUX_MODE"; return 1;
    }
    [[ "$SELINUX_MODE" != Disabled ]] || return 0

    for command in semanage restorecon matchpathcon ls; do
        command -v "$command" >/dev/null 2>&1 || { fail "SELinux utility unavailable: $command"; return 1; }
    done
    semanage fcontext -l >/dev/null 2>&1 && semanage port -l >/dev/null 2>&1 || {
        fail 'SELinux policy store is unavailable'; return 1;
    }

    while IFS='|' read -r pattern expected; do
        actual=$(selinux_custom_fcontext_type "$pattern") || {
            fail "could not inspect custom SELinux file-context rule: $pattern"; return 1;
        }
        if [[ -n "$actual" && "$actual" != "$expected" ]]; then
            fail "conflicting custom SELinux type for $pattern: $actual"; return 1
        fi
    done <<EOF
/opt/rwandaflix-test/snapshots(/.*)?|httpd_sys_content_t
/etc/rwandaflix-test(/.*)?|httpd_config_t
/var/lib/rwandaflix-test|httpd_sys_content_t
/var/lib/rwandaflix-test/(storage|sessions|uploads|tmp|runs)(/.*)?|httpd_sys_rw_content_t
/var/log/rwandaflix-test(/.*)?|httpd_log_t
EOF

    actual=$(selinux_port_type "$TEST_PORT") || { fail 'could not inspect SELinux TCP port mappings'; return 1; }
    if [[ -n "$actual" && "$actual" != http_port_t ]]; then
        fail "TCP port $TEST_PORT is already assigned SELinux type $actual; refusing to alter an existing port mapping"; return 1
    fi
    socket_context=$(matchpathcon -n "$TEST_SOCKET" 2>/dev/null) || {
        fail 'could not determine the expected SELinux label for the PHP-FPM socket'; return 1;
    }
    run_context=$(matchpathcon -n /run/php-fpm 2>/dev/null) || {
        fail 'could not determine the expected SELinux label for the PHP-FPM socket directory'; return 1;
    }
    matchpathcon -V /run/php-fpm >/dev/null 2>&1 || {
        fail 'PHP-FPM socket directory has a nonstandard SELinux label; refusing to relabel the shared directory'; return 1;
    }
    [[ "${socket_context#*:*:}" == httpd_var_run_t:* \
        && "${run_context#*:*:}" == httpd_var_run_t:* ]] || {
        fail 'PHP-FPM socket path does not inherit the expected httpd_var_run_t label'; return 1;
    }
}

selinux_validate_snapshot_labels() {
    local proposed
    [[ "$SELINUX_MODE" != Disabled ]] || return 0
    proposed=$(restorecon -nRv "$SNAPSHOT_DIR" 2>/dev/null) || {
        fail 'could not inspect existing snapshot SELinux labels'; return 1;
    }
    [[ -z "$proposed" ]] || {
        fail 'snapshot already has non-policy SELinux labels; refusing to overwrite them'; return 1;
    }
}

selinux_add_fcontext() {
    local pattern=$1 type=$2 target=$3 existing
    [[ "$SELINUX_MODE" != Disabled ]] || return 0
    existing=$(selinux_custom_fcontext_type "$pattern") || return 1
    [[ -z "$existing" || "$existing" == "$type" ]] || return 1
    if [[ "$existing" == "$type" ]]; then
        REUSED_SELINUX_FCONTEXTS+=("$pattern")
        REUSED_SELINUX_FCONTEXT_TYPES+=("$type")
        if [[ "$target" == "$SNAPSHOT_DIR" ]]; then
            local proposed
            proposed=$(restorecon -nRv "$target" 2>/dev/null) || return 1
            [[ -z "$proposed" ]] || { fail 'snapshot labels differ from an existing SELinux rule'; return 1; }
            return 0
        fi
        restorecon -R "$target"
        return
    fi
    trap '' INT TERM
    if ! semanage fcontext -a -t "$type" "$pattern"; then
        restore_signal_traps
        fail "could not add SELinux file-context rule for $pattern"; return 1
    fi
    CREATED_SELINUX_FCONTEXTS+=("$pattern")
    CREATED_SELINUX_FCONTEXT_TYPES+=("$type")
    CREATED_SELINUX_FCONTEXT_PATHS+=("$target")
    if ! restorecon -R "$target"; then
        restore_signal_traps
        fail "could not apply SELinux file context to $target"; return 1
    fi
    restore_signal_traps
}

selinux_apply_install_rules() {
    local current
    [[ "$SELINUX_MODE" != Disabled ]] || return 0
    current=$(selinux_port_type "$TEST_PORT") || return 1
    if [[ -z "$current" ]]; then
        trap '' INT TERM
        if ! semanage port -a -t http_port_t -p tcp "$TEST_PORT"; then
            restore_signal_traps
            fail "could not label TCP port $TEST_PORT as http_port_t"; return 1
        fi
        SELINUX_PORT_ADDED=1
        restore_signal_traps
    elif [[ "$current" != http_port_t ]]; then
        fail "TCP port $TEST_PORT no longer has the preflight-verified SELinux type"; return 1
    else
        SELINUX_PORT_REUSED=1
    fi

    selinux_add_fcontext '/opt/rwandaflix-test/snapshots(/.*)?' httpd_sys_content_t "$SNAPSHOT_DIR" || return 1
    selinux_add_fcontext '/etc/rwandaflix-test(/.*)?' httpd_config_t "$ETC_DIR" || return 1
    selinux_add_fcontext '/var/lib/rwandaflix-test' httpd_sys_content_t "$TEST_HOME" || return 1
    selinux_add_fcontext '/var/lib/rwandaflix-test/(storage|sessions|uploads|tmp|runs)(/.*)?' httpd_sys_rw_content_t "$TEST_HOME" || return 1
    selinux_add_fcontext '/var/log/rwandaflix-test(/.*)?' httpd_log_t "$LOG_DIR" || return 1
}

write_selinux_inventory() {
    local index
    {
        printf 'mode=%s\n' "$SELINUX_MODE"
        for ((index=0; index<${#CREATED_SELINUX_FCONTEXTS[@]}; index++)); do
            printf 'added_fcontext|%s|%s\n' "${CREATED_SELINUX_FCONTEXTS[$index]}" "${CREATED_SELINUX_FCONTEXT_TYPES[$index]}"
        done
        for ((index=0; index<${#REUSED_SELINUX_FCONTEXTS[@]}; index++)); do
            printf 'reused_fcontext|%s|%s\n' "${REUSED_SELINUX_FCONTEXTS[$index]}" "${REUSED_SELINUX_FCONTEXT_TYPES[$index]}"
        done
        if (( SELINUX_PORT_ADDED )); then printf 'added_port|tcp|%s|http_port_t\n' "$TEST_PORT"; fi
        if (( SELINUX_PORT_REUSED )); then printf 'reused_port|tcp|%s|http_port_t\n' "$TEST_PORT"; fi
        if [[ "$SELINUX_MODE" == Disabled ]]; then printf 'no_selinux_policy_changes\n'; fi
    } | create_file_from_stdin "$ETC_DIR/selinux-changes.txt" root root 0600
    if [[ "$SELINUX_MODE" != Disabled ]]; then
        restorecon "$ETC_DIR/selinux-changes.txt"
    fi
}

selinux_rollback_changes() {
    local index pattern expected target actual port_list failed=0
    [[ "$SELINUX_MODE" != Disabled ]] || return 0
    if (( RELOAD_ATTEMPTED )) && (( RELOADS_OK == 0 || process_before_cleanup != 1 )); then
        MANUAL_STEPS+=('SELinux rules were retained because service/process quiescence was not verified.')
        return 1
    fi
    if (( RELOAD_ATTEMPTED )); then
        port_list=$(ss -H -ltn "sport = :$TEST_PORT") || port_list='unknown'
        if [[ -n "$port_list" ]]; then
            MANUAL_STEPS+=("SELinux port/file-context rules were retained because port $TEST_PORT may still be active.")
            return 1
        fi
    fi

    for ((index=${#CREATED_SELINUX_FCONTEXTS[@]}-1; index>=0; index--)); do
        pattern=${CREATED_SELINUX_FCONTEXTS[$index]}
        expected=${CREATED_SELINUX_FCONTEXT_TYPES[$index]}
        target=${CREATED_SELINUX_FCONTEXT_PATHS[$index]}
        actual=$(selinux_custom_fcontext_type "$pattern") || actual='unverifiable'
        if [[ "$actual" != "$expected" ]]; then
            MANUAL_STEPS+=("SELinux file-context rule $pattern changed or could not be verified; it was preserved.")
            failed=1
            continue
        fi
        trap '' INT TERM
        if ! semanage fcontext -d "$pattern"; then
            restore_signal_traps
            MANUAL_STEPS+=("Could not remove installer-created SELinux file-context rule: $pattern")
            failed=1
            continue
        fi
        if ! restorecon -R "$target"; then
            restore_signal_traps
            MANUAL_STEPS+=("Removed $pattern but could not restore the prior default labels under $target")
            failed=1
            continue
        fi
        restore_signal_traps
        ROLLBACK_REPORT+=("removed SELinux file-context rule and restored default labels: $pattern")
    done

    if (( SELINUX_PORT_ADDED )); then
        actual=$(selinux_port_type "$TEST_PORT") || actual='unverifiable'
        if [[ "$actual" != http_port_t ]]; then
            MANUAL_STEPS+=("Installer-created SELinux port mapping for $TEST_PORT changed or could not be verified; it was preserved.")
            return 1
        fi
        trap '' INT TERM
        if semanage port -d -p tcp "$TEST_PORT"; then
            restore_signal_traps
            SELINUX_PORT_ADDED=0
            ROLLBACK_REPORT+=("removed installer-created http_port_t mapping for TCP $TEST_PORT")
        else
            restore_signal_traps
            MANUAL_STEPS+=("Could not remove installer-created SELinux port mapping for TCP $TEST_PORT")
            return 1
        fi
    fi
    (( failed == 0 ))
}

verify_source_snapshot() {
    local expected_id=$1 root=$2 actual_id
    path_is_canonical_non_symlink "$root" directory || {
        fail "selected source snapshot is missing, symlinked, or non-canonical: $root"; return 1;
    }
    [[ "$(stat -c '%u:%g:%a' -- "$root")" == '0:0:555' ]] || {
        fail 'source snapshot root must be root-owned and read-only'; return 1;
    }
    [[ -f "$root/.source-manifest" && ! -L "$root/.source-manifest" \
        && -f "$root/.snapshot-manifest" && ! -L "$root/.snapshot-manifest" ]] || {
        fail 'source snapshot manifests are missing or unsafe'; return 1;
    }
    [[ "$(stat -c '%u:%g:%a' -- "$root/.source-manifest")" == '0:0:444' \
        && "$(stat -c '%u:%g:%a' -- "$root/.snapshot-manifest")" == '0:0:444' ]] || {
        fail 'source snapshot manifests must be root-owned and read-only'; return 1;
    }
    actual_id=$(sha256sum -- "$root/.source-manifest" | awk '{print $1}')
    [[ "$actual_id" == "$expected_id" ]] || { fail 'snapshot ID does not match its source manifest'; return 1; }
    if find "$root" -type l -print -quit | grep -q .; then
        fail 'symlink found in selected source snapshot'; return 1
    fi
    if find "$root" -mindepth 1 \( -type f -o -type d \) -perm /0022 -print -quit | grep -q .; then
        fail 'source snapshot contains a group/world-writable path'; return 1
    fi
    if find "$root" -type d ! -perm 0555 -print -quit | grep -q . \
        || find "$root" -type f ! -perm 0444 -print -quit | grep -q .; then
        fail 'source snapshot files and directories must be read-only'; return 1
    fi
    if find "$root" -mindepth 1 \( -type f -o -type d \) ! -user root -print -quit | grep -q .; then
        fail 'source snapshot contains a non-root-owned path'; return 1
    fi
    snapshot_content_manifest "$root" | cmp -s - "$root/.snapshot-manifest" || {
        fail 'source snapshot content does not match its integrity manifest'; return 1;
    }
    source_manifest | cmp -s - "$root/.source-manifest" || {
        fail 'working source changed since snapshot creation; explicitly prepare and select a fresh snapshot'; return 1;
    }
    for required in api/test_database_identity.php backend/config/database.php \
        backend/src/api_bootstrap.php tests/verify_database_isolation.php; do
        [[ -f "$root/$required" && ! -L "$root/$required" ]] || {
            fail "required snapshot file is missing: $required"; return 1;
        }
    done
    [[ ! -e "$root/backend/config/database.env" && ! -L "$root/backend/config/database.env" ]] || {
        fail 'production database configuration must not be included in the snapshot'; return 1;
    }
}

preflight_snapshot_source() {
    local command source_dir path mode
    (( EUID == 0 )) || { fail 'run snapshot preparation as an administrator'; return 1; }
    for command in realpath stat find sort xargs sha256sum tar sed chown chmod cmp mktemp \
        mkdir rmdir rm awk cat mv grep; do
        command -v "$command" >/dev/null 2>&1 || { fail "required snapshot command unavailable: $command"; return 1; }
    done
    path_is_canonical_non_symlink "$PROJECT" directory || { fail 'working repository path is unsafe'; return 1; }
    for source_dir in "$PROJECT/api" "$PROJECT/backend/src" "$PROJECT/backend/config" \
        "$PROJECT/tests" "$PROJECT/scripts" "$PROJECT/src"; do
        path_is_canonical_non_symlink "$source_dir" directory || { fail "unsafe source directory: $source_dir"; return 1; }
        path=$(find "$source_dir" -type l -print -quit) || { fail "cannot inspect source symlinks: $source_dir"; return 1; }
        [[ -z "$path" ]] || { fail "source snapshot refuses symlinks: $path"; return 1; }
        path=$(find "$source_dir" -type f -links +1 -print -quit) || { fail "cannot inspect source hard links: $source_dir"; return 1; }
        [[ -z "$path" ]] || { fail "source snapshot refuses hard-linked files: $path"; return 1; }
    done
    for path in "$PROJECT/backend/config/database.php" "$PROJECT/scripts/expire_subscriptions.php" \
        "$PROJECT/api/test_database_identity.php" "$PROJECT/tests/verify_database_isolation.php" \
        "$PROJECT/tests/frontend_checks.mjs"; do
        path_is_canonical_non_symlink "$path" file || { fail "required source file is unsafe: $path"; return 1; }
    done
    path_is_canonical_non_symlink /opt directory || { fail '/opt is missing or unsafe'; return 1; }
    [[ "$(stat -c '%u' /opt)" == 0 ]] || { fail '/opt must be root-owned'; return 1; }
    mode=$(stat -c '%a' /opt)
    (( (8#$mode & 0022) == 0 )) || { fail '/opt must not be group/world writable'; return 1; }
    path_is_canonical_non_symlink /tmp directory || { fail '/tmp is missing or unsafe'; return 1; }
    [[ "$(stat -c '%u' /tmp)" == 0 ]] || { fail '/tmp must be root-owned'; return 1; }
    mode=$(stat -c '%a' /tmp)
    (( (8#$mode & 01000) != 0 )) || { fail '/tmp must have the sticky bit set'; return 1; }
    for path in "$SNAPSHOT_HOME" "$SNAPSHOT_BASE"; do
        if [[ -e "$path" || -L "$path" ]]; then
            path_is_canonical_non_symlink "$path" directory || { fail "snapshot path is unsafe: $path"; return 1; }
            [[ "$(stat -c '%u:%g:%a' "$path")" == '0:0:755' ]] || {
                fail "snapshot parent must be root-owned mode 0755: $path"; return 1;
            }
        fi
    done
    if [[ -d "$SNAPSHOT_BASE" ]] && find "$SNAPSHOT_BASE" -mindepth 1 -maxdepth 1 \
        -type d -name '.build.*' -print -quit | grep -q .; then
        fail 'an incomplete source snapshot build exists; inspect it before retrying'; return 1
    fi
}

prepare_source_snapshot() {
    local list="$STAGE_DIR/source.list" source_file="$STAGE_DIR/source.manifest"
    local id build target status path index build_identity
    preflight_snapshot_source
    source_file_list > "$list"
    source_manifest > "$source_file"
    id=$(sha256sum -- "$source_file" | awk '{print $1}')
    [[ "$id" =~ ^[a-f0-9]{64}$ ]] || { fail 'could not derive a valid source snapshot identifier'; return 1; }
    target="$SNAPSHOT_BASE/$id"

    # A content-addressed snapshot is immutable. Repeating preparation verifies
    # an identical snapshot; changed source produces a new ID and never overwrites it.
    if [[ -e "$target" || -L "$target" ]]; then
        verify_source_snapshot "$id" "$target" || return 1
        printf 'Verified existing source snapshot: %s (sha256 %s)\n' "$target" "$id"
        return 0
    fi

    if [[ ! -e "$SNAPSHOT_HOME" ]]; then create_directory "$SNAPSHOT_HOME" root root 0755; fi
    if [[ ! -e "$SNAPSHOT_BASE" ]]; then create_directory "$SNAPSHOT_BASE" root root 0755; fi
    build="$SNAPSHOT_BASE/.build.$id.$$"
    create_directory "$build" root root 0700
    trap '' INT TERM
    if tar --create --file=- --directory="$PROJECT" --null --files-from="$list" \
        | tar --extract --file=- --directory="$build"; then
        status=0
    else
        status=$?
    fi
    if ! track_snapshot_tree "$build"; then
        restore_signal_traps
        return 1
    fi
    restore_signal_traps
    (( status == 0 )) || { fail 'source files could not be copied into the private snapshot'; return 1; }
    source_manifest | cmp -s - "$source_file" || {
        fail 'working source changed while the snapshot was being created'; return 1;
    }

    # Rewrite only copied PHP files so this immutable snapshot resolves its own
    # backend includes and cannot fall back to production media storage.
    while IFS= read -r -d '' path; do
        trap '' INT TERM
        if ! sed -i "s|/var/www/RwandaFlix/backend/|$target/backend/|g" "$path"; then
            refresh_file_identity "$path" || true
            restore_signal_traps
            fail "could not rewrite copied backend path in $path"; return 1
        fi
        refresh_file_identity "$path" || { restore_signal_traps; return 1; }
        restore_signal_traps
    done < <(find "$build/api" "$build/scripts" -type f -name '*.php' -print0)
    trap '' INT TERM
    if ! sed -i 's|/var/www/RwandaFlix/storage|/var/lib/rwandaflix-test/storage|g' \
        "$build/backend/src/api_bootstrap.php"; then
        refresh_file_identity "$build/backend/src/api_bootstrap.php" || true
        restore_signal_traps
        fail 'could not isolate copied media storage path'; return 1
    fi
    refresh_file_identity "$build/backend/src/api_bootstrap.php" || { restore_signal_traps; return 1; }
    restore_signal_traps

    create_file_from_stdin "$build/.source-manifest" root root 0444 < "$source_file"
    chmod 0444 "$build/.source-manifest"
    refresh_file_identity_metadata "$build/.source-manifest"
    snapshot_content_manifest "$build" > "$STAGE_DIR/snapshot.manifest"
    create_file_from_stdin "$build/.snapshot-manifest" root root 0444 < "$STAGE_DIR/snapshot.manifest"
    chmod 0444 "$build/.snapshot-manifest"
    refresh_file_identity_metadata "$build/.snapshot-manifest"

    trap '' INT TERM
    while IFS= read -r -d '' path; do
        if ! chown root:root -- "$path"; then restore_signal_traps; fail "cannot make snapshot path root-owned: $path"; return 1; fi
        if [[ -d "$path" ]]; then
            if ! chmod 0555 -- "$path"; then refresh_directory_metadata "$path" || true; restore_signal_traps; fail "cannot make snapshot directory read-only: $path"; return 1; fi
        else
            if ! chmod 0444 -- "$path"; then refresh_file_identity "$path" || true; restore_signal_traps; fail "cannot make snapshot file read-only: $path"; return 1; fi
        fi
        if [[ -n "${CREATED_DIR_INDEX[$path]:-}" ]]; then refresh_directory_metadata "$path"; fi
        if [[ -n "${CREATED_FILE_INDEX[$path]:-}" ]]; then refresh_file_identity "$path"; fi
    done < <(find "$build" -mindepth 1 -print0 | sort -z)
    if ! chown root:root -- "$build" || ! chmod 0555 -- "$build"; then
        refresh_directory_metadata "$build" || true
        restore_signal_traps
        fail 'cannot finalize source snapshot permissions'; return 1
    fi
    refresh_directory_metadata "$build"
    restore_signal_traps
    build_identity=$(file_identity "$build")

    trap '' INT TERM
    if ! mv -T --no-clobber "$build" "$target"; then
        restore_signal_traps
        fail 'atomic source snapshot publication failed'; return 1
    fi
    if [[ ! -d "$target" || -L "$target" || "$(file_identity "$target")" != "$build_identity" ]]; then
        MANUAL_STEPS+=("Concurrent destination appeared at $target; it was preserved and must be reviewed.")
        restore_signal_traps
        fail 'snapshot publication did not install the recorded directory'; return 1
    fi
    INSTALL_COMPLETE=1
    restore_signal_traps
    printf 'Created immutable source snapshot: %s (sha256 %s)\n' "$target" "$id"
    printf 'Snapshot source manifest and transformed-content manifest are installed read-only.\n'
}

record_directory_identity() {
    local path=$1 identity metadata index
    identity=$(file_identity "$path") || return 1
    metadata=$(safe_stat_meta "$path") || return 1
    CREATED_DIRS+=("$path")
    CREATED_DIR_IDS+=("$identity")
    CREATED_DIR_META+=("$metadata")
    index=$((${#CREATED_DIRS[@]} - 1))
    CREATED_DIR_INDEX["$path"]=$index
}

refresh_file_identity_metadata() {
    local path=$1 index=${CREATED_FILE_INDEX[$1]:-}
    [[ -n "$index" ]] || return 1
    CREATED_FILE_META[$index]=$(safe_stat_meta "$path")
}

refresh_directory_metadata() {
    local path=$1 index=${CREATED_DIR_INDEX[$1]:-}
    [[ -n "$index" ]] || return 1
    CREATED_DIR_META[$index]=$(safe_stat_meta "$path")
}

group_is_unused() {
    local passwd_rows
    passwd_rows=$(getent passwd) || return 2
    awk -F: -v gid="$TEST_GID" '$4 == gid { found=1; exit } END { exit found ? 1 : 0 }' <<<"$passwd_rows"
}

create_stage_directory() {
    trap '' INT TERM
    if ! STAGE_DIR=$(mktemp -d /tmp/rwandaflix-installer.XXXXXXXX); then
        restore_signal_traps
        return 1
    fi
    if ! STAGE_DIR_ID=$(file_identity "$STAGE_DIR"); then
        rmdir -- "$STAGE_DIR" 2>/dev/null || true
        STAGE_DIR=''
        restore_signal_traps
        return 1
    fi
    chmod 0700 "$STAGE_DIR"
    restore_signal_traps
}

wait_for_test_log_quiescence() {
    local attempt status
    for ((attempt=0; attempt<20; attempt++)); do
        if fuser -s "$APACHE_ERROR_LOG" "$APACHE_ACCESS_LOG" "$PHP_ERROR_LOG" >/dev/null 2>&1; then
            status=0
        else
            status=$?
        fi
        if (( status == 1 )); then return 0; fi
        if (( status != 0 )); then return 1; fi
        sleep 0.25
    done
    return 1
}

safe_stat_meta() {
    stat -c '%u:%g:%a:%h' -- "$1"
}

fail() {
    printf 'Preflight/setup error: %s\n' "$1" >&2
    return 1
}

file_identity() {
    stat -c '%d:%i' -- "$1"
}

record_created_file() {
    local path=$1 identity metadata
    identity=$(file_identity "$path") || return 1
    metadata=$(safe_stat_meta "$path") || return 1
    CREATED_FILES+=("$path")
    CREATED_FILE_IDS+=("$identity")
    CREATED_FILE_META+=("$metadata")
    CREATED_FILE_INDEX["$path"]=$((${#CREATED_FILES[@]} - 1))
}

create_directory() {
    local path=$1 owner=$2 group=$3 mode=$4 identity metadata
    if [[ -e "$path" || -L "$path" ]]; then
        fail "refusing to reuse existing path: $path"
        return 1
    fi
    # Defer catchable signals until creation and identity tracking are complete.
    trap '' INT TERM
    if ! mkdir -m "$mode" -- "$path"; then
        restore_signal_traps
        return 1
    fi
    identity=$(file_identity "$path") || {
        rmdir -- "$path" 2>/dev/null || true
        restore_signal_traps
        return 1
    }
    CREATED_DIRS+=("$path")
    CREATED_DIR_IDS+=("$identity")
    CREATED_DIR_META+=("$(safe_stat_meta "$path")")
    CREATED_DIR_INDEX["$path"]=$((${#CREATED_DIRS[@]} - 1))
    if ! chown "$owner:$group" -- "$path"; then
        restore_signal_traps
        return 1
    fi
    refresh_directory_metadata "$path" || { restore_signal_traps; return 1; }
    if ! chmod "$mode" -- "$path"; then
        restore_signal_traps
        return 1
    fi
    refresh_directory_metadata "$path" || { restore_signal_traps; return 1; }
    restore_signal_traps
}

create_file_from_stdin() {
    local path=$1 owner=$2 group=$3 mode=$4
    if [[ -e "$path" || -L "$path" ]]; then
        fail "refusing to overwrite existing path: $path"
        return 1
    fi
    # Create exclusively, record its identity immediately, then populate it.
    # If writing or metadata setup fails, the ERR trap can safely remove it.
    trap '' INT TERM
    : > "$path"
    if ! record_created_file "$path"; then
        rm -- "$path"
        restore_signal_traps
        return 1
    fi
    cat >> "$path"
    chown "$owner:$group" -- "$path"
    refresh_file_identity_metadata "$path"
    chmod "$mode" -- "$path"
    refresh_file_identity_metadata "$path"
    restore_signal_traps
}

remove_created_file() {
    local path=$1 index=${CREATED_FILE_INDEX[$1]:-} actual metadata
    if [[ -z "$index" ]]; then
        MANUAL_STEPS+=("Could not verify installer ownership of $path; inspect it manually.")
        return 1
    fi
    if [[ ! -e "$path" && ! -L "$path" ]]; then
        ROLLBACK_REPORT+=("already absent: $path")
        return 0
    fi
    if [[ ! -f "$path" || -L "$path" ]]; then
        MANUAL_STEPS+=("$path changed type or became a symlink; it was not removed.")
        return 1
    fi
    actual=$(file_identity "$path") || {
        MANUAL_STEPS+=("Could not inspect $path; it was not removed.")
        return 1
    }
    if [[ "$actual" != "${CREATED_FILE_IDS[$index]}" ]]; then
        MANUAL_STEPS+=("$path no longer has the installer-created inode; it was not removed.")
        return 1
    fi
    case "$path" in
        "$APACHE_ERROR_LOG"|"$APACHE_ACCESS_LOG"|"$PHP_ERROR_LOG")
            if [[ -s "$path" ]]; then
                MANUAL_STEPS+=("Nonempty test log preserved for review: $path")
                return 1
            fi
            ;;
    esac
    metadata=$(safe_stat_meta "$path") || return 1
    if [[ "$metadata" != "${CREATED_FILE_META[$index]}" ]]; then
        MANUAL_STEPS+=("$path ownership, permissions, or link count changed; it was preserved.")
        return 1
    fi
    rm -- "$path"
    ROLLBACK_REPORT+=("removed installer-created file: $path")
}

remove_created_directory() {
    local path=$1 index=${CREATED_DIR_INDEX[$1]:-} actual metadata
    if [[ -z "$index" ]]; then
        MANUAL_STEPS+=("Could not verify installer ownership of directory $path; it was preserved.")
        return 1
    fi
    if [[ ! -e "$path" && ! -L "$path" ]]; then
        ROLLBACK_REPORT+=("already absent: $path")
        return 0
    fi
    if [[ ! -d "$path" || -L "$path" ]]; then
        MANUAL_STEPS+=("$path changed type or became a symlink; it was not removed.")
        return 1
    fi
    actual=$(file_identity "$path") || {
        MANUAL_STEPS+=("Could not inspect directory $path; it was preserved.")
        return 1
    }
    if [[ "$actual" != "${CREATED_DIR_IDS[$index]}" ]]; then
        MANUAL_STEPS+=("$path no longer has the installer-created inode; it was preserved.")
        return 1
    fi
    metadata=$(safe_stat_meta "$path") || return 1
    if [[ "$metadata" != "${CREATED_DIR_META[$index]}" ]]; then
        MANUAL_STEPS+=("$path ownership, permissions, or link count changed; it was preserved.")
        return 1
    fi
    if rmdir -- "$path" 2>/dev/null; then
        ROLLBACK_REPORT+=("removed empty installer-created directory: $path")
    else
        MANUAL_STEPS+=("$path is not empty; it was preserved. Inspect and remove only installer-created contents manually.")
        return 1
    fi
}

cleanup_stage() {
    [[ -n "$STAGE_DIR" && -d "$STAGE_DIR" && ! -L "$STAGE_DIR" ]] || return 0
    if [[ "$(file_identity "$STAGE_DIR")" != "$STAGE_DIR_ID" ]]; then
        MANUAL_STEPS+=("Staging directory $STAGE_DIR changed identity and was preserved.")
        return 1
    fi
    local path failed=0
    for path in "$STAGE_DIR/apache-vhost.conf" "$STAGE_DIR/php-fpm-pool.conf" \
        "$STAGE_DIR/identity-check.out" "$STAGE_DIR/source.list" \
        "$STAGE_DIR/source.manifest" "$STAGE_DIR/snapshot.manifest" \
        "$STAGE_DIR/php-fpm-pool-syntax.conf" "$STAGE_DIR/php-fpm-candidate.conf" \
        "$STAGE_DIR/apache-candidate.conf" "$STAGE_DIR/apache-vhost-syntax.conf" \
        "$STAGE_DIR/apache-error.log" "$STAGE_DIR/apache-access.log"; do
        if [[ -f "$path" && ! -L "$path" ]]; then
            if ! rm -- "$path"; then
                MANUAL_STEPS+=("Could not remove installer staging file $path; it was preserved.")
                failed=1
            fi
        elif [[ -e "$path" || -L "$path" ]]; then
            MANUAL_STEPS+=("Staging path $path changed type and was preserved.")
            failed=1
        fi
    done
    if rmdir -- "$STAGE_DIR" 2>/dev/null; then
        ROLLBACK_REPORT+=("removed private staging directory: $STAGE_DIR")
    else
        MANUAL_STEPS+=("Private staging directory $STAGE_DIR is not empty; inspect it manually.")
        failed=1
    fi
    (( failed == 0 ))
}

rollback_installation() {
    local index path failed=0 process_check=1 group_check process_before_cleanup=1
    (( ROLLING_BACK == 0 )) || return 0
    ROLLING_BACK=1
    trap - ERR INT TERM
    printf '\nInstallation failed; rolling back this attempt.\n' >&2

    # Remove protected config and wrapper paths first. Defer logs until after
    # any service reload so live workers cannot continue writing to them.
    for ((index=${#CREATED_FILES[@]}-1; index>=0; index--)); do
        path=${CREATED_FILES[$index]}
        case "$path" in
            "$APACHE_ERROR_LOG"|"$APACHE_ACCESS_LOG"|"$PHP_ERROR_LOG") continue ;;
        esac
        if ! remove_created_file "$path"; then failed=1; fi
    done

    if [[ -n "$VERIFY_RUN_DIR" ]]; then
        if ! remove_created_directory "$VERIFY_RUN_DIR"; then failed=1; fi
    fi

    # Restore running services only after removing the new configs.
    if (( RELOAD_ATTEMPTED )); then
        if systemctl reload php-fpm; then
            ROLLBACK_REPORT+=("reloaded php-fpm after removing the test pool")
        else
            MANUAL_STEPS+=("php-fpm could not be reloaded to the prior configuration")
            RELOADS_OK=0
            failed=1
        fi
        if systemctl reload httpd; then
            ROLLBACK_REPORT+=("reloaded httpd after removing the test virtual host")
        else
            MANUAL_STEPS+=("httpd could not be reloaded to the prior configuration")
            RELOADS_OK=0
            failed=1
        fi
    fi

    if (( CREATED_USER )); then
        if pgrep -u "$TEST_UID" >/dev/null 2>&1; then
            process_before_cleanup=0
        else
            process_before_cleanup=$?
        fi
    fi

    if ! selinux_rollback_changes; then failed=1; fi

    if [[ -e "$TEST_SOCKET" || -L "$TEST_SOCKET" ]]; then
        if [[ -S "$TEST_SOCKET" ]]; then
            MANUAL_STEPS+=("The test FPM socket remains at $TEST_SOCKET; it was preserved for manual service recovery.")
        else
            MANUAL_STEPS+=("Unexpected path remains at $TEST_SOCKET; it was preserved.")
        fi
        failed=1
    else
        ROLLBACK_REPORT+=("no test FPM socket remains")
    fi
    if (( RELOAD_ATTEMPTED )); then
        port_list=$(ss -H -ltn "sport = :$TEST_PORT") || port_list='unknown'
        if (( RELOADS_OK && process_before_cleanup == 1 )) \
            && [[ ! -e "$TEST_SOCKET" && ! -L "$TEST_SOCKET" ]] \
            && [[ -z "$port_list" ]] && wait_for_test_log_quiescence; then
            for path in "$PHP_ERROR_LOG" "$APACHE_ACCESS_LOG" "$APACHE_ERROR_LOG"; do
                if [[ -n "${CREATED_FILE_INDEX[$path]:-}" ]]; then
                    if ! remove_created_file "$path"; then failed=1; fi
                fi
            done
        else
            MANUAL_STEPS+=("Test service or log writers may still be active; test logs were preserved.")
            failed=1
        fi
    else
        for path in "$PHP_ERROR_LOG" "$APACHE_ACCESS_LOG" "$APACHE_ERROR_LOG"; do
            if [[ -n "${CREATED_FILE_INDEX[$path]:-}" ]]; then
                if ! remove_created_file "$path"; then failed=1; fi
            fi
        done
    fi

    if (( process_before_cleanup == 1 )); then
        for ((index=${#CREATED_DIRS[@]}-1; index>=0; index--)); do
            path=${CREATED_DIRS[$index]}
            if ! remove_created_directory "$path"; then failed=1; fi
        done
    else
        MANUAL_STEPS+=("The isolated account still has active processes or process state could not be verified; its directories were preserved.")
        failed=1
    fi

    if (( CREATED_USER )); then
        if pgrep -u "$TEST_UID" >/dev/null 2>&1; then
            process_check=0
        else
            process_check=$?
        fi
        if [[ -e "$TEST_HOME" || -L "$TEST_HOME" ]]; then
            MANUAL_STEPS+=("$TEST_HOME remains; the installer-created account was retained to avoid orphaning files.")
            failed=1
        elif (( process_check == 0 )); then
            MANUAL_STEPS+=("Processes still run as $TEST_USER; the account was retained until they exit.")
            failed=1
        elif (( process_check != 1 )); then
            MANUAL_STEPS+=("Could not verify whether processes still run as $TEST_USER; the account was preserved.")
            failed=1
        elif user_row=$(getent passwd "$TEST_USER"); then
            IFS=: read -r observed_user _ observed_uid observed_gid _ observed_home observed_shell <<<"$user_row"
            if [[ "$observed_user" == "$TEST_USER" && "$observed_uid" == "$TEST_UID" \
                && "$observed_gid" == "$TEST_GID" && "$observed_home" == "$TEST_HOME" \
                && "$observed_shell" == /sbin/nologin ]]; then
                if userdel "$TEST_USER"; then
                    ROLLBACK_REPORT+=("removed installer-created account: $TEST_USER")
                else
                    MANUAL_STEPS+=("Could not remove verified installer-created account $TEST_USER")
                    failed=1
                fi
            else
                MANUAL_STEPS+=("Account $TEST_USER no longer matches the installer-created identity; it was preserved.")
                failed=1
            fi
        else
            MANUAL_STEPS+=("Could not verify installer-created account $TEST_USER; it was preserved.")
            failed=1
        fi
    fi
    if (( CREATED_GROUP )); then
        if [[ -e "$TEST_HOME" || -L "$TEST_HOME" ]]; then
            MANUAL_STEPS+=("Group $TEST_GROUP was retained because its test home remains.")
            failed=1
        elif group_row=$(getent group "$TEST_GROUP"); then
            IFS=: read -r observed_group _ observed_gid observed_members <<<"$group_row"
            if [[ "$observed_group" == "$TEST_GROUP" && "$observed_gid" == "$TEST_GID" \
                && -z "$observed_members" ]] && ! getent passwd "$TEST_USER" >/dev/null; then
                if group_is_unused; then
                    if groupdel "$TEST_GROUP"; then
                        ROLLBACK_REPORT+=("removed installer-created group: $TEST_GROUP")
                    else
                        MANUAL_STEPS+=("Could not remove verified installer-created group $TEST_GROUP")
                        failed=1
                    fi
                else
                    group_check=$?
                    MANUAL_STEPS+=("Group $TEST_GROUP is in use or account membership could not be verified; it was preserved (check $group_check).")
                    failed=1
                fi
            else
                MANUAL_STEPS+=("Group $TEST_GROUP no longer matches the installer-created identity or remains in use; it was preserved.")
                failed=1
            fi
        fi
    fi

    if ! cleanup_stage; then failed=1; fi
    printf 'Rollback report:\n' >&2
    if ((${#ROLLBACK_REPORT[@]})); then
        printf '  - %s\n' "${ROLLBACK_REPORT[@]}" >&2
    else
        printf '  - no system resources had been created\n' >&2
    fi
    if ((${#MANUAL_STEPS[@]})); then
        printf 'Manual recovery required:\n' >&2
        printf '  - %s\n' "${MANUAL_STEPS[@]}" >&2
    else
        printf 'Manual recovery: none reported. A fresh installation attempt can be made.\n' >&2
    fi
    (( failed == 0 ))
}

on_error() {
    local status=$? line=${BASH_LINENO[0]:-unknown}
    if (( INSTALL_COMPLETE )); then return "$status"; fi
    printf 'Installation stopped at line %s (exit %s).\n' "$line" "$status" >&2
    rollback_installation || true
    exit "$status"
}

on_signal() {
    local signal=$1
    printf 'Installation interrupted by %s.\n' "$signal" >&2
    rollback_installation || true
    exit 130
}

preflight() {
    local command module module_list port_list php_modules required_module symlink_path
    if (( EUID != 0 )); then fail 'run this installer with administrative privileges'; return 1; fi

    for command in bash getenforce getent id groupadd groupdel useradd userdel mkdir rmdir rm chown chmod \
        stat find setfacl getfacl setpriv php php-fpm httpd systemctl openssl ss rg grep sed tail realpath \
        mktemp readlink cat cut env ln awk pgrep fuser sleep tar sha256sum sort xargs cmp; do
        command -v "$command" >/dev/null 2>&1 || { fail "required command unavailable: $command"; return 1; }
    done

    selinux_preflight || return 1
    path_is_canonical_non_symlink "$PASSWORD_SOURCE" file && [[ -r "$PASSWORD_SOURCE" ]] || {
        fail 'protected isolated-test password source is unavailable or not a regular file'; return 1;
    }
    [[ ! -L "$PROJECT" && -d "$PROJECT" && "$(realpath -e "$PROJECT")" == "$PROJECT" ]] || {
        fail 'working repository path does not resolve to the expected directory'; return 1;
    }
    local source_dir source_file system_dir mode
    for source_dir in "$PROJECT/api" "$PROJECT/backend" "$PROJECT/backend/src" \
        "$PROJECT/backend/config" "$PROJECT/tests" "$PROJECT/scripts" "$PROJECT/src"; do
        path_is_canonical_non_symlink "$source_dir" directory || {
            fail "source directory is missing, symlinked, or non-canonical: $source_dir"; return 1;
        }
    done
    for source_file in "$PROJECT/backend/config/database.php" \
        "$PROJECT/backend/src/api_bootstrap.php" \
        "$PROJECT/api/test_database_identity.php" "$PROJECT/tests/verify_database_isolation.php" \
        "$PROJECT/tests/database_isolation.php" "$PROJECT/tests/test_runtime.php" \
        "$PROJECT/tests/frontend_checks.mjs" "$PROJECT/scripts/expire_subscriptions.php"; do
        path_is_canonical_non_symlink "$source_file" file || {
            fail "required source file is missing, symlinked, or non-canonical: $source_file"; return 1;
        }
    done
    for source_dir in "$PROJECT/api" "$PROJECT/backend" "$PROJECT/tests" "$PROJECT/scripts" "$PROJECT/src"; do
        symlink_path=$(find "$source_dir" -type l -print -quit) || {
            fail "could not inspect symlinks beneath source directory: $source_dir"; return 1;
        }
        if [[ -n "$symlink_path" ]]; then
            fail "symlink found beneath privileged source directory: $source_dir"; return 1
        fi
        symlink_path=$(find "$source_dir" -type f -links +1 -print -quit) || {
            fail "could not inspect hard links beneath source directory: $source_dir"; return 1;
        }
        if [[ -n "$symlink_path" ]]; then
            fail "hard-linked file found beneath source directory: $source_dir"; return 1
        fi
    done

    # Never adopt or alter an account/group that predates this installation.
    if getent passwd "$TEST_USER" >/dev/null || getent group "$TEST_GROUP" >/dev/null; then
        fail "account or group $TEST_USER already exists; inspect it manually rather than modifying it"; return 1;
    fi

    # Every installer-owned destination must be absent, including dangling
    # symlinks. This prevents overwriting or changing a pre-existing resource.
    local path
    for path in "$TEST_HOME" "$ETC_DIR" "$POOL" "$VHOST" "$APP_DB_CONFIG" \
        "$RUNNER_CONFIG" "$WRAPPER" "$TEST_SOCKET" "$APACHE_ERROR_LOG" \
        "$APACHE_ACCESS_LOG" "$PHP_ERROR_LOG" "$LOG_DIR"; do
        if [[ -e "$path" || -L "$path" ]]; then
            fail "installer destination already exists: $path"; return 1
        fi
    done
    local stale_stage
    stale_stage=$(find /tmp -maxdepth 1 -type d -name 'rwandaflix-installer.*' -print -quit) || {
        fail 'could not inspect private installer staging paths'; return 1;
    }
    [[ -z "$stale_stage" ]] || {
        fail "an earlier installer staging path remains; review it before retrying: $stale_stage"; return 1;
    }
    for system_dir in /etc /etc/php-fpm.d /etc/httpd /etc/httpd/conf.d \
        /opt /usr/local /usr/local/sbin /var/lib /var/log /run /run/php-fpm /var/empty; do
        path_is_canonical_non_symlink "$system_dir" directory || {
            fail "required system directory is missing, symlinked, or non-canonical: $system_dir"; return 1;
        }
        [[ "$(stat -c '%u' -- "$system_dir")" == 0 ]] || {
            fail "privileged path parent is not root-owned: $system_dir"; return 1;
        }
        mode=$(stat -c '%a' -- "$system_dir") || { fail "cannot inspect directory: $system_dir"; return 1; }
        (( (8#$mode & 0022) == 0 )) || {
            fail "system destination parent is group/world writable: $system_dir"; return 1;
        }
    done
    path_is_canonical_non_symlink /tmp directory || {
        fail 'temporary directory is missing, symlinked, or non-canonical'; return 1;
    }
    mode=$(stat -c '%a' /tmp) || { fail 'cannot inspect temporary directory mode'; return 1; }
    [[ "$(stat -c '%u' /tmp)" == 0 ]] && (( (8#$mode & 01000) != 0 )) || {
        fail 'temporary directory must be root-owned with the sticky bit set'; return 1;
    }
    getent passwd apache >/dev/null || { fail 'Apache service account is missing'; return 1; }
    getent group apache >/dev/null || { fail 'Apache service group is missing'; return 1; }

    port_list=$(ss -H -ltn "sport = :$TEST_PORT") || {
        fail 'could not inspect listening TCP ports with ss'; return 1;
    }
    [[ -z "$port_list" ]] || { fail "TCP port $TEST_PORT is already occupied"; return 1; }
    if rg -n '^[[:space:]]*Listen[[:space:]].*8008([[:space:]]|$)' /etc/httpd --glob '*.conf' >/dev/null 2>&1; then
        fail 'Apache configuration already declares a listener on port 8008'; return 1
    else
        local rg_status=$?
        (( rg_status == 1 )) || { fail 'could not inspect Apache listener configuration'; return 1; }
    fi

    systemctl is-active --quiet httpd || { fail 'httpd is not active'; return 1; }
    systemctl is-active --quiet php-fpm || { fail 'php-fpm is not active'; return 1; }
    httpd -t >/dev/null 2>&1 || { fail 'existing Apache configuration does not validate'; return 1; }
    php-fpm -t >/dev/null 2>&1 || { fail 'existing PHP-FPM configuration does not validate'; return 1; }
    module_list=$(httpd -M 2>/dev/null) || { fail 'could not inspect loaded Apache modules'; return 1; }
    for module in alias_module proxy_module proxy_fcgi_module; do
        grep -q "$module" <<<"$module_list" || { fail "required Apache module is not loaded: $module"; return 1; }
    done

    php_modules=$(php -m 2>/dev/null) || { fail 'could not inspect PHP CLI modules'; return 1; }
    for required_module in PDO pdo_mysql curl posix mbstring fileinfo; do
        grep -Fxqi "$required_module" <<<"$php_modules" || {
            fail "required PHP CLI extension is unavailable: $required_module"; return 1;
        }
    done
    if rg -q '^\[rwandaflix_test\][[:space:]]*$|rwandaflix-test\.sock' /etc/php-fpm.d --glob '*.conf'; then
        fail 'a conflicting isolated PHP-FPM pool name or socket is already configured'; return 1
    else
        local rg_status=$?
        (( rg_status == 1 )) || { fail 'could not inspect PHP-FPM pool configuration'; return 1; }
    fi

    [[ -n "$SNAPSHOT_ID" && "$SNAPSHOT_ID" =~ ^[a-f0-9]{64}$ ]] || {
        fail 'provide an explicit source snapshot ID using --install-from-snapshot'; return 1;
    }
    SNAPSHOT_DIR="$SNAPSHOT_BASE/$SNAPSHOT_ID"
    path_is_canonical_non_symlink "$SNAPSHOT_HOME" directory || {
        fail 'source snapshot parent is unavailable; prepare a snapshot explicitly first'; return 1;
    }
    path_is_canonical_non_symlink "$SNAPSHOT_BASE" directory || {
        fail 'source snapshot directory is unavailable; prepare a snapshot explicitly first'; return 1;
    }
    [[ "$(stat -c '%u:%g:%a' "$SNAPSHOT_HOME")" == '0:0:755' \
        && "$(stat -c '%u:%g:%a' "$SNAPSHOT_BASE")" == '0:0:755' ]] || {
        fail 'snapshot parent directories must be root-owned mode 0755'; return 1;
    }
    verify_source_snapshot "$SNAPSHOT_ID" "$SNAPSHOT_DIR" || return 1
    selinux_validate_snapshot_labels || return 1
}

write_candidate_configs() {
    local token=$1
    cat > "$STAGE_DIR/php-fpm-pool.conf" <<EOF
[rwandaflix_test]
user = $TEST_USER
group = $TEST_GROUP
listen = $TEST_SOCKET
listen.owner = apache
listen.group = apache
listen.mode = 0660
pm = ondemand
pm.max_children = 5
pm.process_idle_timeout = 10s
clear_env = yes
env[RF_TEST_HTTP_CONTEXT] = 1
env[RF_TEST_MODE] = 1
env[RF_TEST_DATABASE_IDENTITY_ENABLED] = 1
env[RF_TEST_DATABASE_NAME] = RWANDAFLIX_test
env[RF_TEST_DATABASE_ACCOUNT] = rwandaflix_test@localhost
env[RF_TEST_DATABASE_IDENTITY_TOKEN] = $token
php_admin_value[session.save_path] = $TEST_HOME/sessions
php_admin_value[upload_tmp_dir] = $TEST_HOME/uploads
php_admin_value[sys_temp_dir] = $TEST_HOME/tmp
php_admin_value[error_log] = $PHP_ERROR_LOG
php_admin_value[open_basedir] = $SNAPSHOT_DIR/api:$SNAPSHOT_DIR/backend/src:$SNAPSHOT_DIR/backend/config/database.php:$ETC_DIR:$TEST_HOME:$LOG_DIR:/usr/share/zoneinfo:/usr/share/misc:/usr/share/file:/etc/pki/tls/certs
EOF
    cat > "$STAGE_DIR/apache-vhost.conf" <<EOF
Listen 127.0.0.1:$TEST_PORT
<VirtualHost 127.0.0.1:$TEST_PORT>
    ServerName 127.0.0.1
    DocumentRoot /var/empty
    AliasMatch ^/RwandaFlix/api/(.*\\.php)$ $SNAPSHOT_DIR/api/\$1
    <Directory /var/empty>
        Require all denied
    </Directory>
    <Directory $SNAPSHOT_DIR/api>
        Options -Indexes
        AllowOverride None
        Require ip 127.0.0.1
        <FilesMatch \\.php$>
            SetHandler "proxy:unix:$TEST_SOCKET|fcgi://localhost"
        </FilesMatch>
        <FilesMatch "(?i)\\.(?:original|bak|old|orig)$">
            Require all denied
        </FilesMatch>
    </Directory>
    ErrorLog $APACHE_ERROR_LOG
    CustomLog $APACHE_ACCESS_LOG combined
</VirtualHost>
EOF
    chmod 0600 "$STAGE_DIR/php-fpm-pool.conf" "$STAGE_DIR/apache-vhost.conf"
    sed -e "s/^user = $TEST_USER$/user = apache/" \
        -e "s/^group = $TEST_GROUP$/group = apache/" \
        "$STAGE_DIR/php-fpm-pool.conf" > "$STAGE_DIR/php-fpm-pool-syntax.conf"
    cat /etc/php-fpm.conf "$STAGE_DIR/php-fpm-pool-syntax.conf" > "$STAGE_DIR/php-fpm-candidate.conf"
    : > "$STAGE_DIR/apache-error.log"
    : > "$STAGE_DIR/apache-access.log"
    sed -e "s|$APACHE_ERROR_LOG|$STAGE_DIR/apache-error.log|g" \
        -e "s|$APACHE_ACCESS_LOG|$STAGE_DIR/apache-access.log|g" \
        "$STAGE_DIR/apache-vhost.conf" > "$STAGE_DIR/apache-vhost-syntax.conf"
    cat /etc/httpd/conf/httpd.conf "$STAGE_DIR/apache-vhost-syntax.conf" > "$STAGE_DIR/apache-candidate.conf"
    chmod 0600 "$STAGE_DIR/php-fpm-pool-syntax.conf" \
        "$STAGE_DIR/php-fpm-candidate.conf" "$STAGE_DIR/apache-candidate.conf" \
        "$STAGE_DIR/apache-vhost-syntax.conf"
}

validate_candidate_configs() {
    if ! httpd -t -f "$STAGE_DIR/apache-candidate.conf" >/dev/null 2>&1; then
        fail 'staged Apache candidate configuration did not validate'; return 1
    fi
    if ! php-fpm -t -y "$STAGE_DIR/php-fpm-candidate.conf" >/dev/null 2>&1; then
        fail 'staged PHP-FPM candidate configuration did not validate'; return 1
    fi
}

write_trusted_wrapper() {
    create_file_from_stdin "$WRAPPER" root root 0755 <<'RF_TRUSTED_WRAPPER'
#!/bin/sh
set -eu
umask 077
PATH=/usr/sbin:/usr/bin:/sbin:/bin
export PATH
unset ENV BASH_ENV CDPATH IFS LD_PRELOAD LD_LIBRARY_PATH LD_AUDIT LD_DEBUG \
    GCONV_PATH PHPRC PHP_INI_SCAN_DIR NODE_OPTIONS PYTHONPATH PYTHONHOME \
    PERL5OPT RUBYOPT CURL_HOME
IFS=$(printf ' \t\nx')
IFS=${IFS%x}

if [ "$(/usr/bin/id -u)" -ne 0 ]; then
    echo 'Invoke through the approved administrator command.' >&2
    exit 77
fi

if [ "$#" -ne 1 ]; then
    echo 'Usage: rwandaflix-test {verify|fixtures|api|subscriptions|media|frontend}' >&2
    exit 64
fi
suite=$1
case "$suite" in
    verify|fixtures|api|subscriptions|media|frontend) ;;
    *) echo 'Unsupported test suite.' >&2; exit 64 ;;
esac

runner_config=/etc/rwandaflix-test/runner.env
config_dir=/etc/rwandaflix-test
[ "$(/usr/bin/realpath -e "$config_dir" 2>/dev/null)" = "$config_dir" ] || exit 78
set -- $(/usr/bin/stat -c '%u %a' "$runner_config" 2>/dev/null) || exit 78
[ "$1" = 0 ] || exit 78
case "$2" in *[2367][0-7]|*[0-7][2367]) echo 'Runner configuration permissions are unsafe.' >&2; exit 78;; esac
[ -f "$runner_config" ] && [ ! -L "$runner_config" ] && [ -r "$runner_config" ] || exit 78

# This file is root-owned mode 0600 and created by the installer. No caller
# supplied environment is used to choose credentials, paths, or commands.
set -f
for name in $(/usr/bin/env | /usr/bin/cut -d= -f1); do
    case "$name" in ''|[!A-Za-z_]*|*[!A-Za-z0-9_]*) continue ;; esac
    unset "$name" 2>/dev/null || :
done
set +f
PATH=/usr/sbin:/usr/bin:/sbin:/bin
HOME=/var/lib/rwandaflix-test
TMPDIR=$HOME/tmp
TMP=$TMPDIR
TEMP=$TMPDIR
export PATH HOME TMPDIR TMP TEMP
. "$runner_config"

[ -n "${RF_TEST_SOURCE_ROOT:-}" ] || exit 78
/usr/bin/printf '%s\n' "$RF_TEST_SOURCE_ROOT" | /usr/bin/grep -Eq '^/opt/rwandaflix-test/snapshots/[a-f0-9]{64}$' || exit 78
[ "$(/usr/bin/stat -c '%u:%g:%a' /opt/rwandaflix-test 2>/dev/null)" = 0:0:755 ] || exit 78
[ "$(/usr/bin/stat -c '%u:%g:%a' /opt/rwandaflix-test/snapshots 2>/dev/null)" = 0:0:755 ] || exit 78
[ -d "$RF_TEST_SOURCE_ROOT" ] && [ ! -L "$RF_TEST_SOURCE_ROOT" ] || exit 78
[ "$(/usr/bin/stat -c '%u:%g:%a' "$RF_TEST_SOURCE_ROOT")" = 0:0:555 ] || exit 78
source_manifest_tmp=$(/usr/bin/mktemp /tmp/rwandaflix-source-check.XXXXXXXX) || exit 78
trap '/usr/bin/rm -f -- "$source_manifest_tmp"' EXIT HUP INT TERM
if ! (
    cd /var/www/RwandaFlix || exit 1
    {
        /usr/bin/find api -type f -name '*.php' -print0
        /usr/bin/find backend/src -type f -name '*.php' -print0
        /usr/bin/printf '%s\0' backend/config/database.php scripts/expire_subscriptions.php
        /usr/bin/find tests -type f \( -name '*.php' -o -name '*.mjs' \) -print0
        /usr/bin/find src -type f \( -name '*.js' -o -name '*.jsx' -o -name '*.mjs' \
            -o -name '*.ts' -o -name '*.tsx' -o -name '*.scss' -o -name '*.css' \) -print0
    } | /usr/bin/sort -zu | /usr/bin/xargs -0 --no-run-if-empty /usr/bin/sha256sum --zero
) > "$source_manifest_tmp"; then
    echo 'Could not verify current working source against the selected snapshot.' >&2
    exit 78
fi
if ! /usr/bin/cmp -s "$source_manifest_tmp" "$RF_TEST_SOURCE_ROOT/.source-manifest"; then
    echo 'Working source changed; prepare a fresh snapshot before running tests.' >&2
    exit 78
fi
/usr/bin/rm -f -- "$source_manifest_tmp"
trap - EXIT HUP INT TERM

[ "${RF_TEST_DATABASE_NAME:-}" = RWANDAFLIX_test ] || exit 78
[ "${RF_TEST_DATABASE_ACCOUNT:-}" = rwandaflix_test@localhost ] || exit 78
[ "${RF_TEST_DATABASE_IDENTITY_ENABLED:-}" = 1 ] || exit 78
[ "${RF_TEST_MODE:-}" = 1 ] || exit 78
[ "${#RF_TEST_DATABASE_IDENTITY_TOKEN}" -ge 32 ] || exit 78

project=$RF_TEST_SOURCE_ROOT
case "$suite" in
    verify) script=$project/tests/verify_database_isolation.php; export RF_API_TEST_BASE_URL ;;
    fixtures) script=$project/tests/prepare_isolated_fixtures.php; export RF_MEDIA_TEST_BASE_URL ;;
    api) script=$project/tests/api_tests.php; export RF_API_TEST_BASE_URL RF_API_TEST_DATABASE_NAME RF_API_TEST_ISOLATED ;;
    subscriptions) script=$project/tests/subscription_integrity_tests.php; export RF_SUBSCRIPTION_TEST_BASE_URL RF_SUBSCRIPTION_TEST_DATABASE_NAME RF_SUBSCRIPTION_TEST_ISOLATED ;;
    media)
        media_config=$HOME/media-fixtures.env
        [ -f "$media_config" ] && [ ! -L "$media_config" ] && [ -r "$media_config" ] || {
            echo 'Media fixture sessions have not been prepared.' >&2; exit 78;
        }
        script=$project/tests/media_access_tests.php
        export RF_MEDIA_TEST_BASE_URL RF_MEDIA_TEST_DATABASE_NAME RF_MEDIA_TEST_ISOLATED_DATABASE
        ;;
    frontend) script=$project/tests/frontend_checks.mjs ;;
esac
[ -f "$script" ] && [ ! -L "$script" ] && [ -r "$script" ] || exit 78

run_dir=$(/usr/bin/setpriv --reuid=rwandaflix-test --regid=rwandaflix-test --init-groups \
    /usr/bin/mktemp -d "$HOME/runs/$suite.XXXXXXXX")
echo "Private test run directory: $run_dir"
run_identity=$(/usr/bin/stat -c '%d:%i:%u:%g:%a' "$run_dir")
case "$run_dir" in "$HOME"/runs/"$suite".*) ;; *) echo 'Unsafe test run path.' >&2; exit 78;; esac
export RF_TEST_WORK_DIR=$run_dir RF_TEST_CLI_CONTEXT=1
unset RF_TEST_HTTP_CONTEXT || :
export RF_TEST_DATABASE_NAME RF_TEST_DATABASE_ACCOUNT RF_TEST_DATABASE_IDENTITY_ENABLED RF_TEST_MODE
export RF_TEST_DATABASE_IDENTITY_TOKEN
RF_TEST_PHP_OPEN_BASEDIR="$project/api:$project/backend/src:$project/backend/config/database.php:/etc/rwandaflix-test:$HOME:/var/log/rwandaflix-test:$project/tests:$project/scripts/expire_subscriptions.php:/usr/share/zoneinfo:/etc/pki/tls/certs"
export RF_TEST_PHP_OPEN_BASEDIR

cleanup_verify_run() {
    status=$?
    trap - EXIT HUP INT TERM
    if [ "$suite" = verify ]; then
        current_identity=$(/usr/bin/stat -c '%d:%i:%u:%g:%a' "$run_dir" 2>/dev/null || :)
        if [ "$current_identity" = "$run_identity" ]; then
            if ! /usr/bin/setpriv --reuid=rwandaflix-test --regid=rwandaflix-test --init-groups \
                /usr/bin/rmdir -- "$run_dir" 2>/dev/null; then
                echo "Verification run directory preserved for manual review: $run_dir" >&2
                status=1
            fi
        else
            echo "Verification run directory changed identity and was preserved: $run_dir" >&2
        fi
    fi
    exit "$status"
}
trap cleanup_verify_run EXIT
trap 'exit 129' HUP
trap 'exit 130' INT
trap 'exit 143' TERM

status=0
case "$suite" in
    frontend)
        /usr/bin/setpriv --reuid=rwandaflix-test --regid=rwandaflix-test --init-groups \
            /usr/bin/node "$script" || status=$? ;;
    media)
        /usr/bin/setpriv --reuid=rwandaflix-test --regid=rwandaflix-test --init-groups \
            /bin/sh -c '. "$1"; export RF_MEDIA_TEST_ADMIN_COOKIE RF_MEDIA_TEST_USER_COOKIE RF_MEDIA_TEST_DEMOTED_ADMIN_COOKIE RF_MEDIA_TEST_DEMOTED_ADMIN_USER_ID RF_MEDIA_TEST_PUBLISHED_ID RF_MEDIA_TEST_DRAFT_ID RF_MEDIA_TEST_ARCHIVED_ID RF_MEDIA_TEST_UNAVAILABLE_ID RF_MEDIA_TEST_PUBLISHED_THUMBNAIL RF_MEDIA_TEST_DRAFT_THUMBNAIL RF_MEDIA_TEST_ARCHIVED_THUMBNAIL RF_MEDIA_TEST_UNAVAILABLE_THUMBNAIL; exec /usr/bin/php -d "sys_temp_dir=$TMPDIR" -d "open_basedir=$RF_TEST_PHP_OPEN_BASEDIR" "$2"' \
            rwandaflix-media "$media_config" "$script" || status=$? ;;
    *)
        /usr/bin/setpriv --reuid=rwandaflix-test --regid=rwandaflix-test --init-groups \
            /usr/bin/php -d "sys_temp_dir=$TMPDIR" -d "open_basedir=$RF_TEST_PHP_OPEN_BASEDIR" "$script" || status=$? ;;
esac
exit "$status"
RF_TRUSTED_WRAPPER
}

install_resources() {
    local token=$1 path
    create_directory "$ETC_DIR" root "$TEST_GROUP" 0750
    create_directory "$LOG_DIR" root root 0750
    create_directory "$TEST_HOME" root root 0711
    create_directory "$TEST_HOME/storage" root root 0711
    for path in "$TEST_HOME/storage/posters" "$TEST_HOME/storage/movies" \
        "$TEST_HOME/storage/profiles" "$TEST_HOME/storage/images" \
        "$TEST_HOME/sessions" "$TEST_HOME/uploads" "$TEST_HOME/tmp" "$TEST_HOME/runs"; do
        create_directory "$path" "$TEST_USER" "$TEST_GROUP" 0700
    done
    setfacl -m "u:$TEST_USER:--x" "$LOG_DIR"
    refresh_directory_metadata "$LOG_DIR"

    # Build a complete private file first, then publish it with an atomic
    # no-overwrite hard link on the same filesystem.
    local staged_config="$ETC_DIR/.database.json.stage.$$"
    create_file_from_stdin "$staged_config" root "$TEST_GROUP" 0640 </dev/null
    php -r '
$raw = file_get_contents($argv[1]);
if ($raw === false) { fwrite(STDERR, "Protected test password source could not be read.\n"); exit(1); }
$password = rtrim($raw, "\r\n");
if ($password === "") { fwrite(STDERR, "Protected test password source is empty.\n"); exit(1); }
$config = ["DB_HOST" => "localhost", "DB_NAME" => "RWANDAFLIX_test", "DB_USER" => "rwandaflix_test", "DB_PASS" => $password];
$bytes = json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
if (fwrite(STDOUT, $bytes) !== strlen($bytes)) { exit(1); }
' "$PASSWORD_SOURCE" >| "$staged_config"
    chown "root:$TEST_GROUP" "$staged_config"
    chmod 0640 "$staged_config"
    refresh_file_identity_metadata "$staged_config"
    trap '' INT TERM
    if ! ln -- "$staged_config" "$APP_DB_CONFIG"; then
        restore_signal_traps
        return 1
    fi
    if ! record_created_file "$APP_DB_CONFIG"; then
        rm -- "$APP_DB_CONFIG"
        restore_signal_traps
        return 1
    fi
    rm -- "$staged_config"
    refresh_file_identity_metadata "$APP_DB_CONFIG"
    restore_signal_traps

    create_file_from_stdin "$RUNNER_CONFIG" root root 0600 <<EOF
RF_TEST_SOURCE_ROOT='$SNAPSHOT_DIR'
RF_TEST_DATABASE_NAME='RWANDAFLIX_test'
RF_TEST_DATABASE_ACCOUNT='rwandaflix_test@localhost'
RF_TEST_DATABASE_IDENTITY_TOKEN='$token'
RF_TEST_DATABASE_IDENTITY_ENABLED='1'
RF_TEST_MODE='1'
RF_API_TEST_BASE_URL='http://127.0.0.1:$TEST_PORT/RwandaFlix'
RF_API_TEST_DATABASE_NAME='RWANDAFLIX_test'
RF_API_TEST_ISOLATED='1'
RF_SUBSCRIPTION_TEST_BASE_URL='http://127.0.0.1:$TEST_PORT/RwandaFlix'
RF_SUBSCRIPTION_TEST_DATABASE_NAME='RWANDAFLIX_test'
RF_SUBSCRIPTION_TEST_ISOLATED='1'
RF_MEDIA_TEST_BASE_URL='http://127.0.0.1:$TEST_PORT/RwandaFlix'
RF_MEDIA_TEST_DATABASE_NAME='RWANDAFLIX_test'
RF_MEDIA_TEST_ISOLATED_DATABASE='1'
EOF

    create_file_from_stdin "$POOL" root root 0600 < "$STAGE_DIR/php-fpm-pool.conf"
    create_file_from_stdin "$VHOST" root root 0644 < "$STAGE_DIR/apache-vhost.conf"
    write_trusted_wrapper
    create_file_from_stdin "$APACHE_ERROR_LOG" root apache 0640 </dev/null
    create_file_from_stdin "$APACHE_ACCESS_LOG" root apache 0640 </dev/null
    create_file_from_stdin "$PHP_ERROR_LOG" root root 0600 </dev/null
    setfacl -m "u:$TEST_USER:rw-" "$PHP_ERROR_LOG"
    refresh_file_identity_metadata "$PHP_ERROR_LOG"

}

if [[ "$#" == 1 && "$1" == '--prepare-source-snapshot' ]]; then
    MODE=prepare
elif [[ "$#" == 2 && "$1" == '--install-from-snapshot' && "$2" =~ ^[a-f0-9]{64}$ ]]; then
    MODE=install
    SNAPSHOT_ID=$2
else
    printf 'Usage:\n  %s --prepare-source-snapshot\n  %s --install-from-snapshot <64-character-snapshot-id>\n' "$0" "$0" >&2
    exit 64
fi

trap on_error ERR
trap 'on_signal INT' INT
trap 'on_signal TERM' TERM

if [[ "$MODE" == prepare ]]; then
    preflight_snapshot_source
    create_stage_directory
    printf 'Preparing an explicit immutable source snapshot...\n'
    prepare_source_snapshot
    INSTALL_COMPLETE=1
    if cleanup_stage; then
        printf 'Snapshot preparation staging data removed.\n'
    else
        printf 'Snapshot created, but private staging cleanup needs administrator attention.\n' >&2
    fi
    trap - ERR INT TERM
    exit 0
fi

printf 'Preflighting isolated test backend prerequisites...\n'
preflight

# Candidate configs are generated in a root-private temp directory before any
# system account, config, ACL, or service change. The complete installed
# configurations are validated below before either service is reloaded.
create_stage_directory
IDENTITY_TOKEN=$(openssl rand -hex 32)
write_candidate_configs "$IDENTITY_TOKEN"
validate_candidate_configs

trap '' INT TERM
if ! groupadd --system "$TEST_GROUP"; then
    if getent group "$TEST_GROUP" >/dev/null; then
        MANUAL_STEPS+=("Group $TEST_GROUP exists after group creation failed; it was preserved for administrator review.")
    fi
    restore_signal_traps
    fail 'could not create isolated system group'
    exit 1
fi
CREATED_GROUP=1
group_row=$(getent group "$TEST_GROUP")
IFS=: read -r _ _ TEST_GID _ <<<"$group_row"
if ! useradd --system --gid "$TEST_GROUP" --home-dir "$TEST_HOME" --no-create-home \
    --shell /sbin/nologin "$TEST_USER"; then
    user_row=$(getent passwd "$TEST_USER" || true)
    if [[ -n "$user_row" ]]; then
        IFS=: read -r observed_user _ observed_uid observed_gid _ observed_home observed_shell <<<"$user_row"
        if [[ "$observed_user" == "$TEST_USER" && "$observed_gid" == "$TEST_GID" \
            && "$observed_home" == "$TEST_HOME" && "$observed_shell" == /sbin/nologin ]]; then
            CREATED_USER=1
            TEST_UID=$observed_uid
        else
            MANUAL_STEPS+=("A concurrently created or partial $TEST_USER account was preserved for administrator review.")
        fi
    fi
    restore_signal_traps
    fail 'could not create isolated system account'
    exit 1
fi
CREATED_USER=1
user_row=$(getent passwd "$TEST_USER")
IFS=: read -r _ _ TEST_UID _ _ _ _ <<<"$user_row"
restore_signal_traps
install_resources "$IDENTITY_TOKEN"
selinux_apply_install_rules
write_selinux_inventory

# Fail closed unless the dedicated identity is positively unable to read the
# production DB config (exit 1 is the expected unreadable result from test -r).
set +e
setpriv --reuid="$TEST_USER" --regid="$TEST_GROUP" --clear-groups \
    /bin/sh -c 'if [ -r "$1" ]; then exit 10; else exit 11; fi' rf-access-check \
    "$PROJECT/backend/config/database.env"
ACCESS_CHECK_STATUS=$?
set -e
case "$ACCESS_CHECK_STATUS" in
    10)
        fail 'test execution identity can read the production database configuration'
        rollback_installation || true
        exit 1
        ;;
    11) ;;
    *)
        fail 'could not verify test execution identity access to production DB config'
        rollback_installation || true
        exit 1
        ;;
esac

# Validate the actual installed candidates and the complete service configs
# before reloading either service.
if ! httpd -t >/dev/null 2>&1; then
    fail 'complete Apache configuration did not validate'
    rollback_installation || true
    exit 1
fi
if ! php-fpm -t >/dev/null 2>&1; then
    fail 'complete PHP-FPM configuration did not validate'
    rollback_installation || true
    exit 1
fi

RELOAD_ATTEMPTED=1
systemctl reload php-fpm
systemctl reload httpd

# This is a read-only database identity check, not fixture preparation or an
# integration suite. It verifies the CLI and HTTP paths before installation is
# considered complete.
VERIFY_STATUS=0
/usr/local/sbin/rwandaflix-test verify > "$STAGE_DIR/identity-check.out" 2>&1 || VERIFY_STATUS=$?
VERIFY_RUN_DIR=$(sed -n 's/^Private test run directory: //p' "$STAGE_DIR/identity-check.out" | tail -n 1 || true)
if [[ "$VERIFY_RUN_DIR" == "$TEST_HOME/runs/verify."* && ( -e "$VERIFY_RUN_DIR" || -L "$VERIFY_RUN_DIR" ) ]]; then
    MANUAL_STEPS+=("Verification run directory was not cleaned by the trusted wrapper and was preserved: $VERIFY_RUN_DIR")
    VERIFY_STATUS=1
fi
if (( VERIFY_STATUS != 0 )); then
    cat "$STAGE_DIR/identity-check.out" >&2
    fail 'post-reload isolated CLI/HTTP identity verification failed'
    rollback_installation || true
    exit 1
fi

INSTALL_COMPLETE=1
printf 'Isolated test PHP vhost and FPM pool installed; read-only database identity verification passed.\n'
printf 'No production database, database config, deployed app, media, schema, records, grants, or firewall rules were changed.\n'
printf 'SELinux change inventory (%s):\n' "$ETC_DIR/selinux-changes.txt"
cat "$ETC_DIR/selinux-changes.txt"
trap '' INT TERM
if cleanup_stage; then
    printf 'Private installer staging data removed.\n'
else
    printf 'Installation completed, but private staging cleanup needs administrator attention:\n' >&2
    printf '  - %s\n' "${MANUAL_STEPS[@]}" >&2
fi
trap - ERR INT TERM
exit 0
