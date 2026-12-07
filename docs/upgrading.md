# Upgrading

PDNS Console versions are numbered **1.YYMMDD** — release
`1.261130` is the November 30, 2026 release — and published as tags
and GitHub Releases. Upgrading is a code pull plus an automatic
database migration; there is nothing to re-install.

## Before you upgrade

1. **Back up the database.** Everything that matters — zones, records,
   users, settings, license — is in the one MySQL/MariaDB database:

    ```bash
    mysqldump -u root -p pdnsconsole > ~/pdnsconsole-backup-$(date +%F).sql
    ```

2. **Back up your configuration.** `config/config.php` and
   `config/app.php` are yours (they're git-ignored and never
   overwritten by a pull), but a copy costs nothing:

    ```bash
    cp -a config/ ~/pdnsconsole-config-backup/
    ```

3. **Read the release notes** in the
   [changelog](https://github.com/andersonit/pdnsconsole/releases) —
   anything that needs a manual step will be called out there.

4. Optionally, enable **Maintenance Mode** (Admin → System Settings)
   so users aren't mid-edit while the code changes. Super admins can
   still log in.

## Upgrade

```bash
cd /var/www/pdnsconsole
sudo -u pdnsconsole git pull
sudo -u pdnsconsole composer install   # if dependencies changed
```

If you installed from a release download instead of git, unpack the
new release over the existing tree, preserving your `config/`
directory.

## Schema migrations are automatic

When a release changes the database schema, the changes ship as
numbered files in `db/migrations/`. On the first page load after the
upgrade, the application applies any pending migrations itself:

- Applied versions are recorded in the `schema_migrations` table.
- Application is serialized with a MySQL advisory lock, so a busy
  site with many web workers can't run a migration twice.
- Migrations are written to be defensive and safe to re-run.

You never import migration files by hand, and fresh installs converge
to the same schema via `db/complete-schema.sql`. (The first migration,
`0001`, added the `api_keys` table for the REST API.)

## After the upgrade

1. Log in as a super admin and confirm **Admin → System Information**
   and a zone page load normally.
2. Check **Admin → License** still shows your expected status —
   upgrades don't touch your license or installation identity.
3. Turn Maintenance Mode back off.
4. If anything looks wrong, the audit log and your web server's PHP
   error log are the first places to check; see
   [Troubleshooting](troubleshooting.md).

Rolling back is the reverse: check out the previous tag and restore
the database backup if the release's migration changed tables your
old code can't read — which is why the backup in step 1 is not
optional.
