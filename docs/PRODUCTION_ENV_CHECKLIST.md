# Production Environment Checklist

Do not auto-apply these values blindly on a live server. Verify secrets, domains, and infrastructure first.

## Required App Values

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://vertexexam.in
DB_CONNECTION=mysql
# pgsql is also acceptable when production uses PostgreSQL
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
```

Infrastructure requirements:

- HTTPS enabled end-to-end
- PHP OPcache enabled
- Persistent queue workers running
- Scheduler running continuously
- Reverb service running if realtime features are enabled

## Website / API URLs

Use HTTPS-only public origins:

```env
APP_URL=https://vertexexam.in
EXPO_PUBLIC_API_URL=https://vertexexam.in/student-api
```

Notes:
- Android release builds must not use `localhost`, `127.0.0.1`, or LAN IP API URLs.
- Website checkout, webhook, and return URLs should all resolve to the live HTTPS domain.

## Session / Cookie Safety

Recommended production values:

```env
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
```

If multiple first-party domains/subdomains are in use, verify cookie domain/stateful-domain requirements before launch.

## HTTPS Only

- Use HTTPS for website routes
- Use HTTPS for API routes
- Use HTTPS for payment return/webhook URLs where supported
- Disable Android cleartext traffic for production builds

## Validation

Run after final `.env` and config verification:

```bash
php artisan ops:validate-production --smoke
```

This command does not reveal secrets. It validates:

- runtime expectations
- queue lane expectations
- monitoring hooks
- deployment artifacts
- smoke-route registration

## Deploy / Worker Docs

- Deploy runbook: [docs/production/deploy-runbook.md](C:/xampp/htdocs/vertexexamai/docs/production/deploy-runbook.md:1)
- Worker topology: [docs/production/worker-topology.md](C:/xampp/htdocs/vertexexamai/docs/production/worker-topology.md:1)
- Trusted proxy and security headers: [docs/security/trusted-proxy-runbook.md](C:/xampp/htdocs/vertexexamai/docs/security/trusted-proxy-runbook.md:1)

## Shared Hosting Warning

A once-per-minute cron is not enough for queued OTP delivery. Use persistent workers or a managed worker service.
