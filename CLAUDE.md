# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

@AGENTS.md

`AGENTS.md` (Laravel Boost guidelines, imported above) is the source of truth for conventions, skills activation, Boost MCP tool usage, and `.ai/rules` handling. Don't duplicate it here.

## Project

Eventure is a CIT capstone project: a social event-planning app where users host events, invite connections, RSVP (with waitlists), chat per event, and get reminders. The code started from the Laravel blank Vue starter kit (Laravel 13, Inertia v3 + Vue 3, Tailwind v4, Fortify, Wayfinder, Pest 5). Built so far: user accounts and auth pages, email invites (referral signups), Connections with the People page (`/people`, `/i/{token}`), events (create/edit/cancel, multi-day, cover photos, Google Places location with map), event invitations with RSVP/waitlist, per-event chat (Reverb, with system messages), the Calendar page and ICS feed, in-app and email notifications and reminders, the admin Users page (create/edit/lock/impersonate/delete), and the AI event planner (`app/Actions/EventPlanner`: Gemini + Google Places venue and theme suggestions, AI-generated covers and event backgrounds). Remaining work is tracked in `planning/Eventure_Task_Division.xlsx`.

Design artifacts live in `planning/` (binary docs/PDFs/PNGs, not code):

- `planning/ER Diagram/Eventure Database ER diagram.png` — target schema: `users` (first/last name, phone, timezone, invite token), `connections` (user pair stored with `user_1_id` = smaller id, `user_2_id` = larger id; `requested_by`, status pending/accepted), `email_invites` (invites to people without accounts, tokenized signup link), `events` (host, location + Google `place_id`/`formatted_address`, starts/ends, nullable capacity = unlimited, `reminder_offset` minutes, `cancelled_at`), `event_invitations` (composite PK event+user; status invited/going/declined/waitlisted/cancelled; waitlist `position`), `messages` (per event, nullable user, type user/system).
- `planning/Architecture/Eventure Low Level Architecture.png` — modules: auth & accounts, connections, events & invites, event chat, notifications & reminders; external Google Maps and email delivery; PostgreSQL planned for production.
- `planning/Use Cases/` and `planning/Test Cases/` — per-feature use cases and test cases written by team members.

Consult these when implementing domain features so models/migrations match the agreed design. The primary plan is `planning/eventure-project-plan-fall-2026.docx`; where it conflicts with older docs (use cases, the architecture doc, the HTML mockups), the plan and the decisions below win.

Users table so far: `first_name`, `last_name`, `display_name` (nullable), `email`, `phone_number` (nullable), `password`, `timezone` (IANA, defaults to `app.timezone`), `invite_token` (unique, auto-generated, hidden from serialization), `is_admin` (not mass-assignable). `display_name` isn't on the ER diagram yet — update it when its source is next touched.

Connections table (built): `user_1_id`/`user_2_id` (smaller id first), `requested_by`, `status` (pending/accepted), `source` (`email`/`email_invite`/`personal_link`/null — one field beyond the ER diagram, used only to caption the People page's incoming-request rows), `requested_at`, `responded_at`. **The ER diagram PNG still needs a manual update to add `source`** — nothing in this session's tooling can edit that image.

## Decisions

Settled team decisions. Follow them unless the user changes one.

**Workflow**

- The app is deployed to production (Laravel Cloud): change the schema by adding new migrations. Never edit a migration that is already on `main`, because production has run it and won't re-run it. When merging branches, keep both sides' new migration files instead of folding columns into older migrations.
- Team members use different local databases (SQLite is the default); keep code portable across drivers. Tests use SQLite, so row-lock (`lockForUpdate`) behavior isn't truly exercised — accepted.
- Ask before installing any package (e.g. Reverb, Google Maps, Tabler icons), at the point a feature needs it.
- Business rules live in single-purpose action classes in `app/Actions/<Area>/` (like `app/Actions/Fortify`). No service layer. Controllers stay thin.

**UI**

- The PNG mockups in `planning/Website Mockups/` are the visual source of truth; the older `HTML/` mockups are only a guide to structure and spacing (their CSS variables are undefined).
- Dark-only: no light theme, toggle, or `dark:` variants. Tailwind is preferred for styling.
- Groups are dropped for initial development (may return later) — ignore Groups in the HTML mockups.
- Creating an event is a pop-up modal (from the Events page and the home page), not a separate page.
- Unread message counts and the event "View change log" are planned but low priority.

**Auth**

- Email verification is required for normal registration. 2FA and passkeys are disabled for now.
- Login, registration, password reset, and verify-email screens are built (`resources/js/pages/auth`) from the login mockup.
- Registration is a single page/form for both normal signups and referral (invite-link) signups.

**Connections**

- Adding a connection is one email field: an existing account gets a connection request; an unregistered email gets an `email_invites` row and an emailed referral link (`/i/{token}`).
- Registering through a referral link skips email verification — clicking the emailed link already proves control of that mailbox, so the account is created with `email_verified_at` already set. The new user then sees a pending connection-request prompt from the inviter (accept/decline).
- Referral links expire after 7 days.

**Events and invitations**

- Hosts may invite past capacity. Capacity limits acceptances only: once full, further acceptances go on the waitlist (overrides use case EvtUsr03, which rejects).
- An event invitation can be answered until the event ends.
- The suggested answers in the plan's section 10 "Open decisions" are adopted:
    - invitees get chat access on invitation
    - static placeholder ad banner
    - strict first-come-first-served waitlist
    - chat becomes read-only after the event ends
    - unanswered invites shown dimmed on the calendar
    - removing a connection keeps existing RSVPs
    - lowering capacity moves the most recent acceptances to the waitlist
    - blocking users is out of scope
    - event cover photos and AI backgrounds are stored on the `public` disk (a Laravel Cloud bucket in production); ask before adding any other kind of upload

## Commands

```bash
composer setup           # first-time install: deps, .env, key, migrate, npm build
composer dev             # runs `php artisan dev` (server, queue, logs, vite)
npm run build            # production frontend build (Vite+ via `vp`)

php artisan test --compact                          # tests only
php artisan test --compact tests/Feature/FooTest.php
php artisan test --compact --filter=testName

composer test            # config:clear + pint --test + phpstan + tests
composer ci:check        # what CI runs: npm check + vue-tsc + composer test

vendor/bin/pint --dirty --format agent   # format changed PHP files
composer types:check     # PHPStan/Larastan level 7 (app, config, database, routes)
npm run check            # Vite+ lint + format check (check:fix to fix)
npm run types:check      # vue-tsc
```

CI (`.github/workflows/tests.yml`) runs `composer setup` then `composer ci:check` on PHP 8.5 / Node 22.

## Architecture notes

- **Routing/pages**: `routes/web.php` renders Inertia pages from `resources/js/pages`. `HandleInertiaRequests` shares `name` and `auth.user` to every page.
- **Wayfinder**: the Vite plugin generates `resources/js/actions`, `resources/js/routes`, and `resources/js/wayfinder` from Laravel routes/controllers (form variants enabled). These are generated — don't hand-edit; import from `@/actions/...` or `@/routes/...` instead of hardcoding URLs.
- **Auth**: Fortify provides backend auth routes (registration, password reset, email verification, profile/password update; 2FA and passkeys are disabled for now but may be re-enabled, so their migrations and rate limiters are kept) via actions in `app/Actions/Fortify` wired in `FortifyServiceProvider`, which also defines `login`, `two-factor`, and `passkeys` rate limiters. Auth Vue pages live in `resources/js/pages/auth`.
- **Defaults** (`AppServiceProvider`): dates are `CarbonImmutable`, destructive DB commands are blocked in production, and strict password rules apply everywhere (the `uncompromised()` breach check runs only in production; `PasswordRequirements.vue` shows the rules as a live checklist).
- **Tests**: Pest; Feature tests use `RefreshDatabase` against in-memory SQLite (`phpunit.xml`).
- **Frontend tooling**: Vite+ (`vite-plus`, `vp` CLI) handles build, lint, and formatting (4-space indent, single quotes, Tailwind class sorting) — config is in `vite.config.ts`, not separate ESLint/Prettier files.
