# RATTIL deployment checklist

## Before deployment

1. Run `composer audit --locked` and `php artisan test` from the release checkout. The feature tests use the in-memory SQLite database configured in `phpunit.xml` and do not modify the live database.
2. Back up the production database before applying migrations.
3. Configure the web server document root to the project's `public/` directory. Never expose the project root or use `php artisan serve` as the production web server. The root `.htaccess` blocks common private paths as a fallback for Apache; Nginx and other servers need equivalent deny rules.
4. Create a dedicated MySQL database and a database account with access only to that database. Do not use the XAMPP `root` account in production.

## First deployment

1. Install the release dependencies:

   ```sh
   composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
   ```

2. Create `.env` from `.env.example`. Set `APP_ENV=production`, `APP_DEBUG=false`, the HTTPS `APP_URL`, database credentials, and `SESSION_SECURE_COOKIE=true`. Keep `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, and `SESSION_ENCRYPT=true`. Set `LOG_LEVEL=warning` or `error`.
3. Generate `APP_KEY` once for a new installation with `php artisan key:generate`. Never replace it on an existing installation; doing so invalidates encrypted cookies and data.
4. Set `RATTIL_ADMIN_NAME`, `RATTIL_ADMIN_USERNAME`, and a unique `RATTIL_ADMIN_PASSWORD` of at least 12 characters in `.env`. Run the migrations and create the first administrator before building the config cache:

   ```sh
   php artisan migrate --force
   php artisan db:seed --force
   ```

   The seeder refuses weak credentials and does not overwrite an existing username. After the first administrator is created, remove `RATTIL_ADMIN_PASSWORD` (and the other bootstrap values if no longer needed) from `.env` before caching configuration.

5. Ensure the web server account can write to `storage/` and `bootstrap/cache/`, and no other project directories. If uploads are introduced later, create the storage link with `php artisan storage:link`.
6. Build Laravel's production caches:

   ```sh
   php artisan optimize
   ```

7. Verify `https://your-domain/up`, sign in with the first administrator, and confirm a student and teacher account can reach only their own permitted pages.

## Routine releases

1. Back up the database and deploy the new release with `.env` retained outside source control.
2. Install production Composer dependencies, then apply additive migrations with `php artisan migrate --force`.
3. Run `php artisan optimize` and reload PHP-FPM/Apache workers if OPcache is enabled.
4. Check `/up`, sign-in, role-specific access, and the application logs. Keep `APP_DEBUG=false` in production.

The current UI loads the pinned Bootstrap RTL stylesheet from jsDelivr, so browsers need access to that CDN. The application's own styles are served from `public/assets/css/rattil.css`; no Vite build is currently required. The application does not currently schedule background work, so a queue worker is not required for the implemented features.
