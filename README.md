# Link

***Link*** is a lightweight, self-hosted Delicious (`del.icio.us`) replacement for bookmarking and organizing web pages with tags.

## Features

- **Bookmark management**: Add, edit inline, and delete saved links with title, URL, description, and comma-separated tags.
- **Per-link privacy**: Links are **Private** by default and can be marked **Public** individually. Unauthenticated visitors only see public links and public tags.
- **Tagging**: Tags are normalized to lowercase, deduplicated per link, shown with link counts (scoped to the signed-in user), and automatically cleaned up when no longer referenced.
- **Live search & instant filtering**: Search across title, URL, and description, combine search with tag filters, and navigate filters without full page reloads (`History API` + active filter chips).
- **Infinite scroll**: Loads bookmarks in batches as you scroll.
- **Security**: Prepared PDO statements, `password_hash` authentication, optional 30-day persistent login ("Keep me signed in") with hashed rotating tokens (`HttpOnly`, `SameSite=Lax`), session regeneration, CSRF protection on state-changing requests, and restricted access to `data/` and `backend/`.

## Setup

Requires PHP with **PDO SQLite** enabled (`mbstring` recommended for UTF-8 truncation and tag normalization).

- The SQLite database is created automatically at `data/link.sqlite` with `WAL` journal mode, `busy_timeout`, foreign keys, and versioned schema migrations (`PRAGMA user_version`).
- Apache must be able to write to the `data` directory. Direct HTTP access to `data/` and `backend/` is denied via `data/.htaccess` and `backend/.htaccess`.
- Ensure Apache allows `.htaccess` overrides for the project directory (`AllowOverride AuthConfig` or `AllowOverride All`).
- Table names and registration settings are configured in `backend/mysql_login.ini.php` (you can also override the SQLite path with the `LINK_SQLITE_PATH` environment variable).

Registration is disabled by default. To create the first account, temporarily enable it in `backend/mysql_login.ini.php`:

```php
$mysql_settings_allow_registration = true;
```

After registering the initial account, set it back to `false`.

## Progressive Web App

Serve the application from `localhost` or over HTTPS to enable the service worker. On supported browsers, use the browser's install option to add Link to the home screen or desktop. The app shell uses a network-first strategy with offline cache fallback; authentication and link data still require a server connection.

## Todo

- Mark posted links as dead (link checker)
- Automatic title/description/image metadata fetching
- Import and export bookmarks (Netscape HTML / JSON)
- PWA Web Share Target support for saving links from mobile browsers
