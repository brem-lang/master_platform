# master_platform

## Trading data sync

Queued jobs copy client data from one or more trading platforms into the `trading_*` tables, and the admin pages under `/trading` read those tables. The sync only reads from the platforms, which must all use the same API.

| Schedule           | What runs, for every active platform |
| ------------------ | ------------------------------------ |
| Every 10 minutes   | Client list, changes only            |
| Every 30 minutes   | All data of every non-demo client    |
| Daily at 03:05 UTC | Full client list                     |
| Daily at 03:35 UTC | All data of every demo client        |

Platforms are added, edited, paused and deleted on the **Platforms** page. Pausing keeps the synced data; deleting permanently removes the platform, its secret and everything synced from it, including edits made here. Their secrets are encrypted with `APP_KEY`; if that key changes, enter them again. The ids in our tables and URLs are our own, so platforms that use the same ids stay apart. `remote_id` holds the platform's id.

Admins can edit a client's name, email, phone and country, or delete one or more clients. This changes only this app, never the trading platform. The sync keeps edited fields until **Use platform values** is chosen, and skips deleted clients until they are restored from the **Deleted** list.

Every list page has a search, dropdown filters and a date range. Dates are whole days in UTC.

### Setup

1. Run `php artisan migrate`.
2. Create the first admin with `php artisan db:seed --class=AdminSeeder`. It uses `ADMIN_EMAIL` and `ADMIN_PASSWORD`; without a password it creates a random one and shows it once. On a live server, set `ADMIN_EMAIL` to an address you own.
3. Give an existing user access with `php artisan user:admin someone@example.com`. Add `--revoke` to remove it.
4. Log in, open **Platforms** and add a platform with its API URL and secret. The connection is tested, and its first sync is queued.

To queue a sync by hand, run `php artisan trading:dispatch-sync`. Add a client's user id to sync only them, or `--only=live` or `--only=demo`.

### Running it locally

`composer dev` processes the queue. Run `php artisan schedule:work` as well to start syncs on schedule.

### Running it on a Linux server

Cron, as the web user:

```cron
* * * * * cd /var/www/your-laravel && php artisan schedule:run >> /dev/null 2>&1
```

Supervisor, in `/etc/supervisor/conf.d/trading-worker.conf`:

```ini
[program:trading-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/your-laravel/artisan queue:work --queue=trading --sleep=3 --max-time=3600
numprocs=3
autostart=true
autorestart=true
user=www-data
stopwaitsecs=330
redirect_stderr=true
stdout_logfile=/var/www/your-laravel/storage/logs/trading-worker.log
```

Run `php artisan queue:restart` after each deploy. If `DB_QUEUE_RETRY_AFTER` is set, keep it above 300 seconds, the longest job timeout.
