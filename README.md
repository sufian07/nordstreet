# Nordstreet

Appointment booking, built with Symfony 7.4, MySQL 8.4, nginx and PHP-FPM 8.5.

![A week of free times, drawn as a street: each day is a house and each free time is a lit window](docs/booking.jpg)

| Choose a person | Book a time | Staff bookings, in dark mode |
|---|---|---|
| ![Two houses, one for each person who can be booked](docs/people.jpg) | ![The booking form next to a house with one lit window showing the time](docs/details.jpg) | ![Upcoming bookings grouped by day](docs/staff.jpg) |

Customers pick a free time without making an account, get a confirmation email, and can cancel with the link in it. Staff sign in to set their working hours and see their bookings.

For background jobs and talking to an unreliable outside system, see [Clearance](https://github.com/sufian07/clearance).

## Run

You need Docker.

```sh
docker compose up -d --build
docker compose exec php php bin/console app:load-demo
```

The first start takes a few minutes while the packages install.

| Address | What it is |
|---|---|
| <http://127.0.0.1:8096> | Booking pages |
| <http://127.0.0.1:8096/login> | Staff sign-in. The second command prints the demo addresses and password |
| <http://127.0.0.1:8097> | A test inbox that catches every email, so nothing is really sent |

To add a real person: `docker compose exec php php bin/console app:create-staff "Ana Example" ana@example.com --timezone=Europe/Paris`

## How it stops double bookings

Two customers can press "Book" on the same time at the same moment. Checking that the time is free and then saving is not enough, because both can check before either one saves. There are two protections:

1. **A lock.** Booking first locks the staff member's row. The second customer waits, then sees that the time has gone. The free time itself has no row to lock, because free times are calculated and never stored.
2. **A unique index** on staff member, start time and `active`, in case any other code forgets the lock. `active` is `NULL` for cancelled bookings. MySQL allows many `NULL`s in a unique index, so a cancelled time can be booked again while its history stays.

The lock also covers what the index cannot: bookings that overlap but start at different times, which can happen after someone changes their appointment length.

[RaceTest](app/tests/RaceTest.php) starts 12 processes that try to book the same time together. With both protections removed, all 12 succeed. With either one in place, exactly one does.

## Other choices

- **Time zones:** working hours belong to the staff member's time zone, bookings are stored in UTC, and customers see their own zone. On the day the clocks change, a time that does not exist is not offered and every appointment keeps its full length.
- **The cancel link** holds a random secret, and the database stores only its hash. Opening the link never cancels anything, because mail scanners open links. The customer has to press a button.
- **Emails are sent after the booking is saved.** If the mail server is down, the booking stands, the customer still sees their page, and the error is logged.
- **Abuse:** at most 10 bookings an hour from one connection, and sign-in slows down after 5 wrong passwords.
- **The design** is one CSS file and no framework. It follows light and dark mode, and works on phones and without JavaScript.

## Test

```sh
docker compose exec php vendor/bin/phpunit
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php vendor/bin/php-cs-fixer check
```

## Limits

- It is set up for local use only: passwords are local defaults, and the code is mounted from your disk.
- Emails are sent while the customer waits, so booking is slow when the mail server is down (12 seconds in my test). A failed email is logged, not sent again. A queue would fix both.
- One set of hours per weekday: no lunch breaks or holidays yet.
- The customer's email address is not checked before booking.
- No payments, calendar sync or text messages.
