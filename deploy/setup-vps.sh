#!/usr/bin/env bash
# One-time setup of a fresh Ubuntu 24.04 VPS for this app: Nginx, PHP 8.4, SQLite.
# Run as root:  sudo DOMAIN=inventory.example.com bash setup-vps.sh
# After this, every push to main is deployed by the GitHub Actions "deploy" job.
set -euo pipefail

DOMAIN="${DOMAIN:?Set DOMAIN, e.g. DOMAIN=inventory.example.com}"
REPO="${REPO:-git@github.com:syahmiabdulhalim/Inventory-system.git}"
DEPLOY_USER="${DEPLOY_USER:-deploy}"
APP_PATH="${APP_PATH:-/var/www/inventory}"
SSH_PORT="${SSH_PORT:-22}"
CERTBOT_EMAIL="${CERTBOT_EMAIL:-}"    # set to get HTTPS from Let's Encrypt
CI_PUBLIC_KEY="${CI_PUBLIC_KEY:-}"    # public half of the VPS_SSH_KEY secret
PHP=8.4

[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)." >&2; exit 1; }
as_deploy() { sudo -u "$DEPLOY_USER" -H bash -c "cd '$APP_PATH' && $1"; }

echo "==> Installing packages"
export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y software-properties-common curl git unzip sqlite3 nginx ufw
add-apt-repository -y ppa:ondrej/php
curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
apt-get install -y nodejs "php$PHP-fpm" "php$PHP-cli" "php$PHP-sqlite3" "php$PHP-mbstring" \
    "php$PHP-xml" "php$PHP-curl" "php$PHP-zip" "php$PHP-gd" "php$PHP-bcmath" "php$PHP-intl"

if ! command -v composer >/dev/null; then
    echo "==> Installing Composer"
    expected="$(curl -fsSL https://composer.github.io/installer.sig)"
    curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
    actual="$(sha384sum /tmp/composer-setup.php | cut -d' ' -f1)"
    [ "$expected" = "$actual" ] || { echo "Composer installer checksum mismatch." >&2; exit 1; }
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm /tmp/composer-setup.php
fi

echo "==> Creating user $DEPLOY_USER"
id "$DEPLOY_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos "" "$DEPLOY_USER"
DEPLOY_HOME="$(getent passwd "$DEPLOY_USER" | cut -d: -f6)"
sudo -u "$DEPLOY_USER" mkdir -p "$DEPLOY_HOME/.ssh"
chmod 700 "$DEPLOY_HOME/.ssh"
if [ -n "$CI_PUBLIC_KEY" ] && ! grep -qF "$CI_PUBLIC_KEY" "$DEPLOY_HOME/.ssh/authorized_keys" 2>/dev/null; then
    echo "$CI_PUBLIC_KEY" | sudo -u "$DEPLOY_USER" tee -a "$DEPLOY_HOME/.ssh/authorized_keys" >/dev/null
    chmod 600 "$DEPLOY_HOME/.ssh/authorized_keys"
fi

# Key the VPS uses to pull the private repo from GitHub.
if [ ! -f "$DEPLOY_HOME/.ssh/id_ed25519" ]; then
    sudo -u "$DEPLOY_USER" ssh-keygen -t ed25519 -N "" -C "$DEPLOY_USER@$DOMAIN" -f "$DEPLOY_HOME/.ssh/id_ed25519"
fi
ssh-keyscan -H github.com 2>/dev/null | sudo -u "$DEPLOY_USER" tee -a "$DEPLOY_HOME/.ssh/known_hosts" >/dev/null

if [ ! -d "$APP_PATH/.git" ]; then
    echo
    echo "Add this key in GitHub: repo Settings > Deploy keys > Add deploy key (read-only):"
    echo
    cat "$DEPLOY_HOME/.ssh/id_ed25519.pub"
    echo
    read -rp "Press Enter once the deploy key is added... "

    echo "==> Cloning $REPO"
    mkdir -p "$APP_PATH"
    chown "$DEPLOY_USER:$DEPLOY_USER" "$APP_PATH"
    sudo -u "$DEPLOY_USER" -H git clone "$REPO" "$APP_PATH"
fi

echo "==> Setting up the app"
as_deploy "composer install --no-dev --optimize-autoloader --no-interaction"
if [ ! -f "$APP_PATH/.env" ]; then
    url="http://$DOMAIN"; [ -n "$CERTBOT_EMAIL" ] && url="https://$DOMAIN"
    as_deploy "cp .env.example .env && chmod 600 .env && sed -i \
        -e 's|^APP_ENV=.*|APP_ENV=production|' \
        -e 's|^APP_DEBUG=.*|APP_DEBUG=false|' \
        -e 's|^APP_URL=.*|APP_URL=$url|' .env"
    # Over HTTPS, the login cookie must never travel over plain HTTP.
    [ -n "$CERTBOT_EMAIL" ] && as_deploy "echo SESSION_SECURE_COOKIE=true >> .env"
    as_deploy "php artisan key:generate --force"
fi
as_deploy "touch database/database.sqlite"
as_deploy "php artisan migrate --force && php artisan db:seed --class=RoleSeeder --force"
as_deploy "php artisan storage:link || true"
as_deploy "npm ci && npm run build && php artisan optimize"

echo "==> Configuring PHP-FPM"
# Own pool running as the deploy user, so deploys and the web app share file ownership.
cat > "/etc/php/$PHP/fpm/pool.d/inventory.conf" <<EOF
[inventory]
user = $DEPLOY_USER
group = $DEPLOY_USER
listen = /run/php/inventory.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
EOF
systemctl restart "php$PHP-fpm"

echo "==> Queue worker"
# Runs background jobs such as sending stock to Shopify. Deploys restart it with queue:restart.
cat > /etc/systemd/system/inventory-queue.service <<EOF
[Unit]
Description=Inventory queue worker
After=network.target

[Service]
User=$DEPLOY_USER
WorkingDirectory=$APP_PATH
ExecStart=/usr/bin/php $APP_PATH/artisan queue:work --sleep=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable --now inventory-queue

echo "==> Scheduler"
# Runs timed tasks such as the Walmart sync every 15 minutes.
echo "* * * * * $DEPLOY_USER cd $APP_PATH && /usr/bin/php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/inventory-schedule
chmod 644 /etc/cron.d/inventory-schedule

echo "==> Configuring Nginx"
cat > /etc/nginx/sites-available/inventory <<EOF
server {
    listen 80;
    server_name $DOMAIN;
    root $APP_PATH/public;
    index index.php;
    client_max_body_size 10M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/inventory.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
ln -sf /etc/nginx/sites-available/inventory /etc/nginx/sites-enabled/inventory
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx

echo "==> Firewall"
ufw allow "$SSH_PORT/tcp"
ufw allow "Nginx Full"
ufw --force enable

if [ -n "$CERTBOT_EMAIL" ]; then
    echo "==> HTTPS"
    apt-get install -y certbot python3-certbot-nginx
    certbot --nginx -d "$DOMAIN" -m "$CERTBOT_EMAIL" --agree-tos --non-interactive --redirect
fi

echo
echo "Done: http${CERTBOT_EMAIL:+s}://$DOMAIN"
echo "GitHub Actions secrets: VPS_HOST=$DOMAIN VPS_USER=$DEPLOY_USER VPS_APP_PATH=$APP_PATH VPS_PORT=$SSH_PORT"
[ -n "$CI_PUBLIC_KEY" ] || echo "Not set: CI_PUBLIC_KEY. Add the VPS_SSH_KEY public key to $DEPLOY_HOME/.ssh/authorized_keys."
