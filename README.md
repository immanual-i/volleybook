# VolleyHub

A volleyball session booking and attendance app for private groups. Organisers manage games and player requests, while members book places and track their upcoming sessions.

## Features

- Admin-managed membership with player, organiser and admin roles.
- Session creation, publishing, cancellation and a monthly calendar.
- Booking requests, approvals, waitlists and capacity limits.
- Guest players and attendance tracking.
- Weekly recurring sessions generated as private drafts for review.
- Personal dashboards, booking history and email/in-app notifications.

## Stack

Laravel 13, PHP 8.4, Livewire 4, Blade, Tailwind CSS 4, Flux, Vite and MySQL. Tests use Pest with Larastan for static analysis and Pint for formatting.

## Requirements

- PHP 8.4 or later with Laravel's required extensions, PDO MySQL and PDO SQLite for tests.
- Composer 2.
- Node.js 22.12 or later and npm.
- MySQL 8.

## Setup

For a fresh installation:

```sh
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Create a MySQL database and update the database settings in `.env`:

```dotenv
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=volleyball_booking
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
```

Then migrate, seed the default group and build the assets:

```sh
php artisan migrate --seed
npm run build
```

The default seeder creates the group without creating user accounts.

## Development

```sh
composer run dev
```

Open [localhost:8000](http://localhost:8000). Run the scheduler in a separate terminal for recurring session generation:

```sh
php artisan schedule:work
```

### First admin

Register an account and verify its email, then run:

```sh
php artisan volleyhub:bootstrap-admin admin@example.com
```

Use the email of the verified account. This command appoints the first admin only. Admins can then add existing verified users through **Group members** and manage their roles. Registration alone does not grant group access.

### Notifications

The default `MAIL_MAILER=log` writes emails to `storage/logs/laravel.log`, including verification links. Configure SMTP to use Mailpit or an email provider.

Booking and session notifications are queued. When running the app without `composer run dev`, start a worker separately:

```sh
php artisan queue:work --tries=3 --timeout=60
```

The notification inbox has a **Refresh** button to load new updates.

## Checks

```sh
composer lint
composer test
npm run build
```

`composer test` runs formatting checks, static analysis and Pest. Tests use SQLite in memory by default. MySQL integration tests require a separate database whose name ends in `_test`; never run tests against the application database.
