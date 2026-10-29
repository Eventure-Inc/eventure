# Eventure

Eventure is a private event planner for the people in your life: family, friends, and coworkers. Every event is invitation-only and nothing is public. There is no feed, no discovery, and no content from strangers. You connect with the people you know and plan gatherings with them.

Eventure is the CIT capstone project for Team 6 at the University of Michigan-Flint.

> **Status:** Early development. The repository currently contains the application scaffold (Laravel, Inertia, Vue, Fortify). Domain features are being built over the Fall 2026 semester, with a working demo targeted for December 2026.

## Features

These are planned features; see [`planning/`](planning/) for the full project plan.

- **Connections.** Add people by email. Existing users receive a connection request; anyone else receives an invite link with a referral token. Two users must be connected before either can invite the other to an event.
- **Private events.** Hosts create an event with a name, description, date and time, venue, optional capacity, and a reminder. They invite connections from a searchable checklist. Only invitees can see the event.
- **RSVP and waitlist.** Invitees respond Going or Can't go. When an event with a set capacity is full, later acceptances join a waitlist and are promoted automatically when a spot opens.
- **Event chat.** Each event has one real-time chat, limited to the host and invitees.
- **Notifications and reminders.** In-app notifications, email for important changes, and scheduled reminders at the host's chosen time.
- **Calendar.** A month view of the events you're hosting or attending.
- **Venues.** Google Places search when creating an event, with a map and directions on the event page.

## Tech stack

| Layer    | Technology                                                                                                                     |
| -------- | ------------------------------------------------------------------------------------------------------------------------------ |
| Backend  | [Laravel 13](https://laravel.com), [Fortify](https://laravel.com/docs/fortify) for authentication                              |
| Frontend | [Vue 3](https://vuejs.org) with [Inertia.js v3](https://inertiajs.com), TypeScript, [Tailwind CSS v4](https://tailwindcss.com) |
| Routing  | [Wayfinder](https://github.com/laravel/wayfinder) for typed route helpers in TypeScript                                        |
| Tooling  | Vite+ (build, lint, format), Pest, Pint, Larastan                                                                              |
| Database | SQLite by default for local development (any Laravel-supported database works); PostgreSQL planned for production              |

## Requirements

- PHP 8.3 or later (CI runs PHP 8.5)
- Composer 2
- Node.js 22 and npm

## Getting started

Clone the repository and run the setup script:

```bash
git clone https://github.com/Eventure-Inc/eventure.git
cd eventure
composer setup
```

`composer setup` installs PHP and JavaScript dependencies, creates `.env` from `.env.example`, generates the application key, runs the database migrations, and builds the frontend assets.

The default configuration uses SQLite, so no database server is needed. To use a different database such as PostgreSQL or MySQL, create `.env` from `.env.example` and set the `DB_*` values before running `composer setup`.

Then start the development environment:

```bash
composer dev
```

This runs the Laravel server, queue worker, log viewer, and Vite dev server together. The app is available at <http://localhost:8000>.

## Development

### Testing

Tests are written with [Pest](https://pestphp.com). Tests always run against an in-memory SQLite database, whatever database you use for development (see `phpunit.xml`).

```bash
php artisan test --compact                                # run the test suite
php artisan test --compact tests/Feature/ExampleTest.php  # run one file
php artisan test --compact --filter="test name"           # run matching tests
```

### Code style and static analysis

```bash
composer lint          # format PHP with Pint
composer types:check   # static analysis with Larastan (level 7)
npm run check:fix      # lint and format frontend code with Vite+
npm run types:check    # type-check Vue and TypeScript with vue-tsc
```

### Full check

Run this before opening a pull request. It is the same check CI runs:

```bash
composer ci:check
```

This runs frontend lint and type checks, then `composer test`, which clears config and runs Pint (check mode), Larastan, and the test suite.

## Continuous integration

GitHub Actions runs `composer setup` followed by `composer ci:check` on every pull request and on pushes to `main`. See [`.github/workflows/tests.yml`](.github/workflows/tests.yml).

## Deployment

Eventure deploys on [Laravel Cloud](https://cloud.laravel.com).

`VITE_GOOGLE_MAPS_API_KEY` must be set under the production environment's **Environment Variables** in the Laravel Cloud dashboard. Cloud writes environment variables into `.env` before running the build command, and Vite inlines `VITE_*` values into the compiled JS from there — so this works the same way it does locally, with no extra build configuration needed. Without it, the Google Places autocomplete on event locations silently falls back to a plain text field for every user. Use a production key restricted (by HTTP referrer, in Google Cloud Console) to the production domain — not the key used for local development.

## Project structure

| Path                                            | Contents                                                                                     |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------- |
| `app/`                                          | Laravel application code (models, controllers, actions)                                      |
| `app/Actions/Fortify/`                          | Registration, password, and profile actions used by Fortify                                  |
| `routes/web.php`                                | Web routes, which render Inertia pages                                                       |
| `resources/js/pages/`                           | Vue page components                                                                          |
| `resources/js/actions/`, `resources/js/routes/` | Wayfinder-generated route helpers; do not edit by hand                                       |
| `database/migrations/`                          | Database schema                                                                              |
| `tests/`                                        | Pest feature and unit tests                                                                  |
| `planning/`                                     | Project plan, task list, ER and architecture diagrams, use cases, test cases, and UI mockups |

## Team

Team 6: Tyler Judd, Grace LaBelle, Jason Rogers, Ethan Hunt, Omar Alhallak, and Drew Conner.
