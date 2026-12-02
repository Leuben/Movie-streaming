# Isolated RwandaFlix test environment

The test connection is selected only for the dedicated `rwandaflix-test` Linux
identity and its trusted CLI wrapper or PHP-FPM pool. It reads
`/etc/rwandaflix-test/database.json`, then verifies `DATABASE()` and
`CURRENT_USER()` on every connection. A test-context failure never falls back
to the production connection. The test identity remains
`rwandaflix_test@localhost` on `RWANDAFLIX_test`.

The HTTP database identity endpoint is reachable only through the isolated
loopback vhost and requires trusted pool configuration plus a protected token.
It returns a boolean proof result, not the database identity or configuration.
The verification command checks CLI and HTTP identity before any integration
suite is allowed to mutate fixtures.

## Explicit source snapshot preparation

The test vhost and pool serve a versioned, root-controlled source snapshot at
`/opt/rwandaflix-test/snapshots/<sha256>`. They do not serve PHP from the
working repository or the deployed application. Snapshot preparation is a
separate, explicit administrator operation:

```sh
sudo env -i PATH=/usr/sbin:/usr/bin:/sbin:/bin /bin/bash /var/www/RwandaFlix/scripts/install_isolated_test_environment.sh --prepare-source-snapshot
```

The command prints the snapshot path and its 64-character source-manifest
digest. Record that digest and pass it explicitly to installation:

```sh
sudo env -i PATH=/usr/sbin:/usr/bin:/sbin:/bin /bin/bash /var/www/RwandaFlix/scripts/install_isolated_test_environment.sh --install-from-snapshot <64-character-snapshot-id>
```

Preparation copies only API PHP files, backend PHP source, the database
connection PHP file, test PHP/JavaScript files, frontend source files, and the
expiry CLI source. It does not copy `backend/config/database.env`, uploaded
media, build output, dependencies, or Git metadata. In the copied PHP sources,
absolute backend include paths are rewritten to the selected snapshot, and the
production storage fallback is rewritten to isolated test storage.

Snapshots are content-addressed and immutable. Repeating preparation with
unchanged inputs verifies the existing snapshot without overwriting it. Source
changes produce a new digest and a new snapshot; installation recomputes both
the working-source manifest and snapshot-content manifest and refuses a
missing, changed, writable, symlinked, non-root-owned, or stale snapshot. To
refresh, explicitly run `--prepare-source-snapshot` again and retain the new
digest. The trusted test wrapper also recomputes the current source manifest
before every suite and refuses to run if the working tree no longer matches
the installed snapshot. The installer does not overwrite an already installed
vhost or pool; switching an existing installation to a newer snapshot requires
a separately reviewed update procedure. Old snapshots are not automatically
deleted.

The snapshot tree and manifests are owned by `root:root`; directories are mode
`0555` and files are mode `0444`. Apache and the isolated PHP-FPM pool receive
read/traverse access through those modes, with no write access to the snapshot
or its parent. No ownership, permission, or ACL changes are made to `/`,
`/var`, `/var/www`, the working repository, or the deployed application.

## Installation preflight and rollback

The installation command requires the explicit snapshot digest. Preflight
checks the selected digest against the current working tree, checks the
snapshot’s per-file integrity manifest, and verifies that the source snapshot
does not include production database configuration. It no longer requires
`/var/www` ownership changes or grants ACLs on repository files. The isolated
vhost remains bound to `127.0.0.1:8008`; the test pool uses
`/run/php-fpm/rwandaflix-test.sock` and a PHP `open_basedir` limited to the
snapshot, isolated configuration, test home and required system data.

Other preflight checks cover port availability, existing Apache/PHP-FPM
configuration, required modules and SELinux policy access, conflicting accounts/pools,
canonical root-controlled system destinations, and required utilities. It
validates candidate Apache and PHP-FPM configurations before creating the test
account or installation resources. The actual complete configurations are
validated again before reload. It makes no database grant, schema, or record
changes.

When SELinux is enabled, the installer adds only missing exact local policy
mappings and applies them with `restorecon`:

| Path or resource | SELinux type | Purpose |
|---|---|---|
| `/opt/rwandaflix-test/snapshots(/.*)?` | `httpd_sys_content_t` | Read-only API and test source |
| `/etc/rwandaflix-test(/.*)?` | `httpd_config_t` | PHP-FPM read access to isolated DB configuration |
| `/var/lib/rwandaflix-test` | `httpd_sys_content_t` | Traverse the protected test home |
| Test `storage`, `sessions`, `uploads`, `tmp`, and `runs` subtrees | `httpd_sys_rw_content_t` | PHP-FPM runtime writes, limited to test paths |
| `/var/log/rwandaflix-test(/.*)?` | `httpd_log_t` | Apache/PHP-FPM test logs |
| TCP `8008` | `http_port_t` | Bind the loopback-only test vhost |

An existing matching file-context rule or `http_port_t` assignment is reused
and is not tracked for removal. A conflicting custom file-context rule or a
port already assigned another SELinux type causes preflight to fail without
overwriting that policy. The socket needs no custom rule: preflight verifies
that `/run/php-fpm` and the prospective socket resolve to `httpd_var_run_t`,
so the socket inherits the standard PHP-FPM runtime label. Standard Apache
and PHP-FPM configuration paths retain their existing labels. No SELinux
boolean, policy module, production path, or global type is changed.

Every local file-context rule and port mapping newly added by this attempt is
tracked. On rollback, after service/process quiescence is verified, the
installer removes only those rules and restores default labels on the exact
affected test paths. If a rule changes concurrently, a service remains active,
or restoration fails, the installer preserves the rule/path and reports the
manual recovery needed. On success, the narrow mappings remain installed for
the isolated environment. When SELinux is disabled, SELinux policy operations
are skipped; the installer never changes enforcement mode. Database
connectivity policy is not changed: any required existing database-access
boolean must be reviewed separately by the administrator.

The installer records added versus reused mappings in
`/etc/rwandaflix-test/selinux-changes.txt` and prints that inventory after its
read-only identity verification succeeds. During a later approved removal,
stop the isolated services first. Remove only entries marked `added` in that
inventory. For each added file-context pattern, run `semanage fcontext -d
'<exact-pattern>'`, then run `restorecon -RF` on the corresponding path from
the table above. If the inventory marks the port as added, remove it with
`semanage port -d -p tcp 8008`. Never remove entries marked `reused`.

On handled failure or `INT`/`TERM`, rollback removes only files and directories
created during that operation whose recorded identity and metadata still
match; directories are removed only when empty. A failed snapshot preparation
tracks its generated files and directories for the same guarded cleanup. A
successfully prepared snapshot is an intentional standalone resource and is
preserved if a later installation attempt fails. No recursive deletion is
used. Nonempty or changed resources are preserved and reported for manual
review. `SIGKILL`, power loss, kernel failure, or filesystem failure cannot
run shell rollback and may leave partial resources; the next attempt refuses
to adopt them.

## Database privilege verification prerequisite

Repository configuration contains no test-account grant provisioning command
or administrator credential source. Do not use the test account’s client
options as an administrator connection. Before treating the environment as
ready, a DBA must use the approved protected authentication method to run this
read-only statement, without printing credentials:

```sql
SHOW GRANTS FOR 'rwandaflix_test'@'localhost';
```

Review direct grants for `RWANDAFLIX.*`, global privileges on `*.*`, and role
grants. Recursively inspect every granted role with `SHOW GRANTS FOR
<role-name>;`. Isolation is established only when no direct or inherited
grant permits access to `RWANDAFLIX` or global objects and required access is
limited to `RWANDAFLIX_test.*`. This procedure does not inspect password
hashes or change grants. Grant verification has not been performed by this
installer work.

## Later test stage

Fixture preparation is a separate database-writing operation and must only
follow successful source/database identity verification:

```sh
/usr/local/sbin/rwandaflix-test verify
/usr/local/sbin/rwandaflix-test fixtures
```

The wrapper accepts only approved suite names and runs them as
`rwandaflix-test`; it uses the source snapshot selected during installation.
The API, subscription, and media suites require isolated database fixtures.
The subscription suite launches the expiry CLI as part of integration
coverage. These commands were not run during installer preparation.

The available suites are:

```sh
/usr/local/sbin/rwandaflix-test api
/usr/local/sbin/rwandaflix-test subscriptions
/usr/local/sbin/rwandaflix-test media
/usr/local/sbin/rwandaflix-test frontend
```

No test suite or expiry task may be run until the owner authorizes the testing
stage. The frontend checks also read the deployed static build; that path is
not used as the PHP source or modified by this installer.
