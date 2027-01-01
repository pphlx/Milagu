# Milagu Module Developer & AI Agent Guide

Milagu is designed so developers and AI agents can build full production-scale apps inside `modules/<slug>/` **without ever editing `core/`** — keeping every site in **`Managed`** mode and able to receive signed Core security patches automatically.

## 1. Scaffold a New Module (1 second)
```bash
php tools/make-module.php booking app
```
Generates a Contract v1 module in `modules/booking/`:
- `module.json` (`origin: "custom"`, `tablePrefix: "booking_"`, optional `DB_BOOKING_DSN`)
- `migrations/001_booking_init.php`
- `BookingRepository.php`
- `BookingModule.php` (wired with `AdminShell`, CSRF, and scoped Agent API)

## 2. Core Primitives Available via `ModuleContext`
| Primitive | Access | Purpose |
| :--- | :--- | :--- |
| **Database** | `$context->dbFor('booking')` | Shared 1-DB default; auto-splits if `DB_BOOKING_DSN` is set in `site/.env` |
| **Migrations** | `modules/<slug>/migrations/*.php` | Independent `(module, version)` track; run automatically before deploy swap |
| **EventBus** | `$context->events->emit(...)` / `subscribe(...)` | Idempotent outbox (`milagu_events`) — **zero cross-module SQL joins** |
| **Scheduler** | `$context->scheduler->register($name, $fn, 'hourly')` | Driven by one cron: `* * * * * php tools/cron.php` (also retries failed events) |
| **Member Auth** | `$context->members` | Shared end-user accounts (`/account/login`, `/account/register`, password reset) |
| **Staff Auth & Scopes** | `$context->auth` | Admin/Editor RBAC + dynamic module Agent API scopes (`booking:read`, `booking:write`) |
| **Mail & Audience** | `$context->mail->send($channel, $msg)` | Single `.env` config routed per service (`auth`, `billing`, `commerce`, `lms`, `forms`) |
| **Admin Shell** | `AdminShell::render(...)` | Reuses Milagu sidebar, topbar, dark mode, flash alerts, and strict CSP |

## 3. Non-Negotiable Rules (For Humans & AI Agents)
1. **Never edit `core/`** — custom apps belong in `modules/<slug>/`, custom designs in `themes/<slug>/`.
2. **Never join another module's tables** — emit/listen to `EventBus` domain events instead.
3. **Never trust client totals or expose secrets** — use integer cents, CSRF on POSTs, `Flash::consume()`, and `htmlspecialchars()` on all output.
4. **Strict CSP (`script-src 'self'`)** — zero inline `<script>` tags or `onclick=` handlers.
5. **Preserve custom code on deploy** — mark custom modules/themes `"origin": "custom"` in `module.json` / `theme.json`.
6. **Verify before pushing:**
   ```bash
   php tests/smoke.php
   php tests/db_integration.php
   ```
