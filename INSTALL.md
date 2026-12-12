# Run HRMS locally

This portfolio demo uses Laravel migrations and a seeder to create an isolated platform database and a fictional company database. Use PHP 8.3 or newer with PDO MySQL, Composer 2, and a local MySQL 8 or MariaDB server.

```sh
git clone https://github.com/Fayistn/HRMS.git
cd HRMS
composer install
```

1. Copy `.env.demo` to `.env`. Set `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD` for your local database server.
2. Create an empty utf8mb4 database named `hrms_portfolio`. The database user needs access to it and permission to create and migrate `hrms_portfolio_demo`. Keep these databases separate from your existing HRMS installation.
3. Run these commands from the project folder.

```sh
php artisan key:generate
php artisan migrate --database=landlord --path=database/migrations/landlord
php artisan db:seed --database=landlord --class=PortfolioDemoSeeder
php artisan serve --host=127.0.0.1 --port=8001
```

Open [the demo accounts page](http://localhost:8001/demo). Open the two portals using the links below. The company portal uses a `.localhost` subdomain to exercise the same tenant routing as the application. If your browser cannot resolve `demo.localhost`, add a local hosts entry for `127.0.0.1 demo.localhost`.

| Role | Email | Login |
| --- | --- | --- |
| Platform administrator | `admin@hrms.test` | [/landlord/login](http://localhost:8001/landlord/login) |
| Company administrator | `company@example.test` | [demo.localhost/login](http://demo.localhost:8001/login) |

Both use `PortfolioDemo2026!`. The demo company includes a fictional employee record and default roles, permissions, leave types, and a schedule. Keep this demo on your own machine. Its accounts have publicly documented passwords.
