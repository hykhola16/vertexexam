# Production Environment Checklist

Do not auto-apply these values blindly on a live server. Verify secrets, domains, and infrastructure first.

## Required App Values

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://vertexexam.in
```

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

## Cache / Optimize Commands

Run after final `.env` and config verification:

```bash
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Optional:

```bash
composer dump-autoload -o
```

Run that only when the target machine has enough RAM and the deploy window allows it.
