# Part 03 QA acceptance matrix

| Scenario | Expected | Test |
|---|---|---|
| New registration no user until OTP | Password hash encrypted; 202 | AuthenticationFlowTest |
| Correct OTP once | Verified user+session; replay reject | AuthenticationFlowTest |
| 5 wrong codes | Lock and persist increments | AuthenticationFlowTest |
| Password login | Auth token and logout revocation | AuthenticationFlowTest |
| OTP login | Existing verified mobile only | AuthenticationFlowTest |
| Unknown mobile | Generic start; no send | AuthenticationFlowTest |
| Password reset | One-time short grant; revoke tokens | AuthenticationFlowTest |
| MSG91 POST | Template payload, key only server | OtpDeliveryTest |
| Redacted Admin audit | Requires `audit.read` permission | Manual + pending integration test |
| Retry after transport fault | Queue retry, no leaked code | Manual staging test |
| Real WhatsApp delivery | Approved template, delivery receipt | **Not verified** |
| Old users migrate | Hash, verified phone/session mapping | Part 15 |
| Android 25 visual screens | Reference image review | Part 14 |
| Original 25 PNG ZIP | User uploaded exact archive; archive CRC, per-screen SHA-256, extracted copies verified | **25/25 embedded** |

### Environment limitations
This execution environment has PHP CLI and can run `php -l`, but no Composer vendor installation, PDO MySQL/SQLite extensions, MySQL/Redis service or Android SDK. PHP syntax/static tests are not substitutes for Laravel Feature/Integration tests. Running `composer install && php artisan test` with a real DB is a release blocker.
