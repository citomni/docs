# ADR 0007: Moments in UTC instead of the app's local time

## Context

A `DATETIME` column of MySQL and MariaDB holds no time zone, so everything that writes, compares or shows its values has to agree on one. The zone of the app is the obvious candidate: Its times look right in every tool, and a template can print them as they are.

Local time does not always say which moment is meant, though. When daylight saving time ends, an hour comes twice, and two moments an hour apart get the same value. The packages of an app cannot choose for themselves either: They share its database connection, and their times meet on the same pages.

## Decision

What a time means decides how it is stored:

- **A moment** is one point in time, wherever it is read: A row was created, a token expires, a page goes public. It is a `DATETIME` in UTC.
- **A local time** is what the clock on the wall will show in one place, such as a concert at 19:00. It is a `DATETIME` as it was typed and is never converted, so the concert stays at 19:00 for a reader in another zone, and even if the rules for daylight saving time change. The place follows the zone of the app, unless the data name another.
- **A date** is a day in the calendar, such as a date of birth. It is a `DATE` and is never converted.

Nearly every `DATETIME` is a moment, also when a person types it, such as the time at which a notice is to appear. So UTC is the rule and local time the exception. The value itself does not tell them apart, so the exception is marked in the name: A column with a local time ends in `_local`.

PHP and the database session of the app run in UTC in every mode, and no cfg changes that. `locale.timezone` is the zone of the app's local time: People read and type times in it, and a day begins at its midnight. A db service that an app registers for a database with a zone of its own gets that zone as an option.

A moment that a person types in the repeated hour is the first of the two, as in [iCalendar](https://www.rfc-editor.org/rfc/rfc5545#section-3.3.5), and a time in the hour that is skipped in spring is refused. A form field that comes back as it was shown keeps the stored moment.

## Rejected alternatives

- **The local time of the app in every column.** It saves a conversion when a time is shown. The price is the repeated hour, a `NOW()` that is right only while the connection follows the zone of the app, and a zone that every other program has to be told.
- **UTC only where the exact moment matters**, such as for logins, and local time elsewhere. `NOW()`, `DEFAULT current_timestamp()` and `$dt()` would be right for one half of the columns and wrong for the other, without an error. An ORM can mix them, because it knows the type of every column. CitOmni passes strings ([ADR 0003](./0003-arrays-not-orm.md)), so one rule has to hold for all of them.
- **A suffix such as `_utc` on every moment.** Nearly every name would repeat what is always so, and the few local times, where a reader can go wrong, would be marked only by its absence.
- **The offset in a column of its own.** Every moment takes two columns, and SQL needs both to compare or sort.
- **`TIMESTAMP` columns.** The server stores them in UTC, but a query gets them in the zone of its connection, so that zone would have to be fixed anyway. In MySQL they [end in January 2038](https://dev.mysql.com/doc/refman/8.4/en/datetime.html).
- **Unix time in an integer.** It is as exact, but nobody can read it in a dump, and the date functions of SQL need a conversion. A table whose times are only compared and counted, such as that of the [brute-force protection](https://github.com/citomni/infrastructure#brute-force-protection) in citomni/infrastructure, may still use it.
- **UTC as a default that cfg can change.** The setting of one app would shift the times of every package in it.
- **The choice of PHP in the repeated hour.** Its functions disagree: For 02:30 on 25 October 2026 in Denmark, the constructor of `\DateTimeImmutable` gives the second moment in PHP 8.5, and `setTime()` the first.

## Consequences

- A stored moment means the same in every app, package and dump. Moments sort in the order in which they happened, and compare correctly with `NOW()`, however long the connection has been open.
- PHP's zone does not convert an object that was made with another one, so a Repository converts a `\DateTimeImmutable` to UTC before it formats it. A moment that leaves the app, as in JSON, states its zone: `2027-01-01T21:14:00Z`.
- Log lines, and the database read by hand, show UTC. In Denmark, that is one or two hours behind the clock on the wall.
- A moment that a template prints without `$dt()` appears in UTC. Nothing fails, so review has to find it.
- What day it is depends on a zone. For the first hour or two of a Danish day, `\date('Y-m-d')` still gives the day before, so code that means the local date asks for it in `locale.timezone`. Another zone there moves the day of what is already stored, so a zone that each user could choose for reading would be a setting of its own.
- A local time is compared with the local time of now, which PHP passes as a parameter, never with `NOW()`.
- A database that holds moments in local time is converted once, together with the code that reads it. Which moment a value from a repeated hour meant cannot be told from the value alone.

## Where the rule lives

- [Time](https://github.com/citomni/kernel#time) in the citomni/kernel README: The rule for the code of an app, how `LocalTime` reads a typed time, and how `Moment` writes a moment that leaves the app.
- [sql/README.md](https://github.com/citomni/demo-app/blob/main/sql/README.md), the [Repository guide](https://github.com/citomni/demo-app/blob/main/src/Repository/README.md) and [templates/README.md](https://github.com/citomni/demo-app/blob/main/templates/README.md) in citomni/demo-app, and the same files in citomni/demo-provider: How a time is stored, compared and shown, and how a database that holds local times is converted.
- [Runtime Modes](../concepts/runtime-modes.md), and [Time zone of the session](https://github.com/citomni/infrastructure#time-zone-of-the-session) in the citomni/infrastructure README: Where PHP and the database session get their zone.
