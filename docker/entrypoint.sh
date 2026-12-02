#!/bin/sh
# Container start-up. The same image runs in one of four roles, chosen with APP_ROLE:
#
#   web        (default) serve HTTP
#   worker     run queued jobs
#   scheduler  run the scheduled tasks every minute
#   release    apply database migrations, then exit (for hosts with a release step)
#
# If any step fails the container exits, the host keeps the previous release
# serving, and the pipeline's "wait until live" step fails.
set -e

migrate() {
    php artisan migrate --force

    # Optionally create the demo data. The seeder does nothing if it already
    # exists, so leaving RUN_DEMO_SEED=true never resets live data.
    if [ "$RUN_DEMO_SEED" = "true" ]; then
        php artisan db:seed --class=DemoSeeder --force
    fi
}

cache() {
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
}

case "${APP_ROLE:-web}" in
    release)
        migrate
        ;;
    worker)
        cache
        exec php artisan queue:work --tries=3 --timeout=120 --max-time=3600
        ;;
    scheduler)
        cache
        exec php artisan schedule:work
        ;;
    web)
        # On a single-instance host the web container applies migrations itself.
        # With a release step (or more than one instance) set RUN_MIGRATIONS=false,
        # so two containers never migrate at the same time.
        if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
            migrate
        fi
        cache
        # Point the Telegram bot at this address, if a bot is configured. A failure must not stop the site.
        if [ -n "$TELEGRAM_BOT_TOKEN" ]; then
            php artisan telegram:set-webhook || echo "Telegram webhook not set; notifications by Telegram stay off until it is." >&2
        fi
        exec frankenphp run --config /app/docker/Caddyfile --adapter caddyfile
        ;;
    *)
        echo "Unknown APP_ROLE: ${APP_ROLE}" >&2
        exit 1
        ;;
esac
