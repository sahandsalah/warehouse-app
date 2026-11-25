# Deployment guide

Step by step for a small **Ubuntu 24.04 VPS** (1 vCPU, 2 GB RAM, 25 GB disk is enough to start) with
**nginx, PHP 8.3, MySQL 8** and a free **Let's Encrypt** HTTPS certificate.

Replace these placeholders everywhere:

| Placeholder | Example |
|---|---|
| `warehouse.example.com` | your domain (point its DNS **A record** to the server's IP first) |
| `CHANGE_DB_PASSWORD` | a long random password for the database user |
| `/var/www/warehouse` | where the app lives on the server |

> The domain and host aren't chosen yet (Phase 0 open point #3). Any provider with Ubuntu works
> (Hetzner, DigitalOcean, Contabo, a local data centre…).

---

## 1. Prepare the server (as root, once)

```bash
apt update && apt upgrade -y
apt install -y nginx mysql-server git unzip curl ufw \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath php8.3-sqlite3
# Composer
curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
# Node.js 22 LTS (only needed to build CSS/JS)
curl -fsSL https://deb.nodesource.com/setup_22.x | bash - && apt install -y nodejs
# Firewall: SSH + web only
ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw --force enable
```

If your Ubuntu doesn't offer `php8.3-*`, add the PHP repository first:
`add-apt-repository ppa:ondrej/php && apt update`.

**PHP upload limit** (receipt photos up to 5 MB). Edit `/etc/php/8.3/fpm/php.ini`:

```ini
upload_max_filesize = 6M
post_max_size = 8M
memory_limit = 256M
```

Then run `systemctl restart php8.3-fpm`.

## 2. Database

```bash
mysql_secure_installation          # answer Y to the questions
mysql -u root -p
```

```sql
CREATE DATABASE warehouse CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'warehouse'@'localhost' IDENTIFIED BY 'CHANGE_DB_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES
  ON warehouse.* TO 'warehouse'@'localhost';
FLUSH PRIVILEGES;
```

## 3. Get the code

```bash
mkdir -p /var/www && cd /var/www
git clone <your repository URL> warehouse     # or upload the project folder (without vendor/ and node_modules/)
cd /var/www/warehouse
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
```

## 4. Settings (`/var/www/warehouse/.env`)

Change at least these lines:

```ini
APP_NAME="Warehouse"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://warehouse.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=warehouse
DB_USERNAME=warehouse
DB_PASSWORD=CHANGE_DB_PASSWORD

SESSION_LIFETIME=480
SESSION_SECURE_COOKIE=true

SEED_MANAGER_USERNAME=manager
SEED_MANAGER_PASSWORD=<a temporary password, at least 8 characters>

BACKUP_PATH=/var/backups/warehouse
BACKUP_KEEP_DAYS=30
MYSQLDUMP_PATH=mysqldump
```

`APP_DEBUG=false` is essential: with `true`, error pages would show internal details.

## 5. Tables and starting data

**A. New, empty system:**

```bash
php artisan migrate --force
php artisan db:seed --force        # roles, 34 items, 13 teams, the first Manager (must change password at first login)
```

**B. Or move the data you already entered on the office PC** (users, transactions, photos):

On the PC (PowerShell, in the project folder):

```powershell
C:\xampp\mysql\bin\mysqldump.exe -uroot --single-transaction warehouse_app > warehouse.sql
Compress-Archive -Path storage\app\private\receipts -DestinationPath receipts.zip
```

Copy both files to the server, for example with WinSCP. Then on the server:

```bash
mysql -u warehouse -p warehouse < warehouse.sql
php artisan migrate --force        # applies anything newer than the copied database
mkdir -p storage/app/private && unzip receipts.zip -d storage/app/private/
```

Don't run `db:seed` in this case: the roles, items, teams and users are already in the copied data.

## 6. Folder permissions and speed-ups

```bash
chown -R www-data:www-data /var/www/warehouse
chmod -R 775 storage bootstrap/cache
mkdir -p /var/backups/warehouse && chown www-data:www-data /var/backups/warehouse && chmod 750 /var/backups/warehouse
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
```

## 7. nginx

Create `/etc/nginx/sites-available/warehouse`:

```nginx
server {
    listen 80;
    server_name warehouse.example.com;
    root /var/www/warehouse/public;
    index index.php;

    client_max_body_size 8M;                       # receipt photo uploads
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location = /manifest.webmanifest { default_type application/manifest+json; }
    location = /sw.js { add_header Cache-Control "no-cache"; }
    location /build/ { expires 1y; add_header Cache-Control "public, immutable"; }

    location ~ /\.(?!well-known) { deny all; }      # hide .env, .git, …
}
```

```bash
ln -s /etc/nginx/sites-available/warehouse /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
```

## 8. HTTPS (Let's Encrypt)

```bash
apt install -y certbot python3-certbot-nginx
certbot --nginx -d warehouse.example.com --redirect --agree-tos -m <your email>
```

`--redirect` sends every `http://` visit to `https://`. The certificate renews itself; test that with
`certbot renew --dry-run`.

The app also forces https links in production, sends HSTS, and sets `SESSION_SECURE_COOKIE=true`.

## 9. Scheduler (daily backup)

```bash
crontab -u www-data -e
```

Add this line:

```cron
* * * * * cd /var/www/warehouse && php artisan schedule:run >> /dev/null 2>&1
```

The backup then runs every night at 02:00 Baghdad time. Test it once by hand:
`sudo -u www-data php artisan warehouse:backup`. See [BACKUP.md](BACKUP.md).

## 10. First login

Open `https://warehouse.example.com`, log in as `manager` with the temporary password from `.env`, and choose a
new password. Then **delete `SEED_MANAGER_PASSWORD` from `.env`** and run `sudo -u www-data php artisan config:cache`.

---

## Updating to a new version later

```bash
cd /var/www/warehouse
sudo -u www-data php artisan warehouse:backup      # backup first
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
chown -R www-data:www-data /var/www/warehouse
sudo -u www-data php artisan config:cache && sudo -u www-data php artisan route:cache && sudo -u www-data php artisan view:cache
php artisan up
```

## Forgot the last Manager's password?

There's no email reset (no email in this system). Any other Manager can reset it in **Settings → Users**.
If no Manager can log in, someone with server access runs (one line):

```bash
cd /var/www/warehouse && sudo -u www-data php artisan tinker --execute="App\Models\User::where('username','manager')->first()->update(['password'=>'Temp-Pass-2026','must_change_password'=>true,'is_active'=>true]);"
```

Then log in with `Temp-Pass-2026` and choose a new password straight away.
