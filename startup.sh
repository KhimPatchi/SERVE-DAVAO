#!/bin/bash

# Navigate to project root
cd /home/site/wwwroot

# Ensure all Laravel storage directories exist with write permissions
echo "Creating missing storage directories..."
mkdir -p storage/app/public
mkdir -p storage/framework/cache/data
mkdir -p storage/framework/sessions
mkdir -p storage/framework/views
mkdir -p storage/logs
mkdir -p bootstrap/cache

echo "Setting permissions..."
chmod -R 777 storage bootstrap/cache

# Clear and rebuild cache (if view fails, we ignore it)
php artisan config:clear
php artisan route:clear
php artisan view:clear || true

# Run production configurations
php artisan config:cache
php artisan route:cache
php artisan event:cache

# Run database migrations on live database
php artisan migrate --force

# Link storage (fallback/temp)
php artisan storage:link

# Ensure log files exist and are writable
touch storage/logs/reverb.log storage/logs/queue.log
chmod 666 storage/logs/reverb.log storage/logs/queue.log || true

echo "Starting supervised queue worker and Laravel Reverb..."
if command -v supervisord >/dev/null 2>&1; then
    mkdir -p /etc/supervisor/conf.d
    cat << 'EOF' > /etc/supervisor/conf.d/servedavao.conf
[program:servedavao-reverb]
command=php /home/site/wwwroot/artisan reverb:start --host=0.0.0.0 --port=8081
directory=/home/site/wwwroot
autostart=true
autorestart=true
startretries=10
stderr_logfile=/home/site/wwwroot/storage/logs/reverb.log
stdout_logfile=/home/site/wwwroot/storage/logs/reverb.log

[program:servedavao-queue]
command=php /home/site/wwwroot/artisan queue:work --sleep=3 --tries=3 --max-time=3600
directory=/home/site/wwwroot
autostart=true
autorestart=true
startretries=10
stderr_logfile=/home/site/wwwroot/storage/logs/queue.log
stdout_logfile=/home/site/wwwroot/storage/logs/queue.log
EOF
    if pgrep -x supervisord >/dev/null 2>&1; then
        supervisorctl reread || true
        supervisorctl update || true
        supervisorctl restart servedavao-reverb servedavao-queue || true
    else
        supervisord -c /etc/supervisor/supervisord.conf
    fi
else
    pkill -f "artisan reverb:start" || true
    pkill -f "artisan queue:work" || true

    nohup sh -c 'cd /home/site/wwwroot && while true; do php artisan queue:work --sleep=3 --tries=3 --max-time=3600 >> storage/logs/queue.log 2>&1; echo "[$(date -Is)] queue:work exited with $?; restarting in 2s" >> storage/logs/queue.log; sleep 2; done' > /dev/null 2>&1 &

    nohup sh -c 'cd /home/site/wwwroot && while true; do php artisan reverb:start --host=0.0.0.0 --port=8081 >> storage/logs/reverb.log 2>&1; echo "[$(date -Is)] reverb:start exited with $?; restarting in 2s" >> storage/logs/reverb.log; sleep 2; done' > /dev/null 2>&1 &
fi

echo "Waiting for Reverb readiness on 127.0.0.1:8081..."
REVERB_READY=0
for i in $(seq 1 30); do
    if php -r '$s = @fsockopen("127.0.0.1", 8081, $e, $err, 1); if ($s) { fclose($s); exit(0); } exit(1);'; then
        REVERB_READY=1
        echo "Reverb is listening on port 8081 (attempt $i)."
        break
    fi
    sleep 0.5
done
if [ "$REVERB_READY" -ne 1 ]; then
    echo "WARNING: Reverb did not pass readiness check on port 8081 within 15s."
    tail -n 30 storage/logs/reverb.log || true
fi

echo "Applying custom Nginx configuration..."
# Copy our custom Nginx config over the Azure default config
cp /home/site/wwwroot/nginx.conf /etc/nginx/sites-available/default
cp /home/site/wwwroot/nginx.conf /etc/nginx/sites-enabled/default

# Validate and reload nginx service to apply changes
nginx -t && (service nginx reload || nginx -s reload)
echo "Nginx reloaded successfully."
