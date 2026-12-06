# St. Lucy Food Project

A PHP and MySQL application for the St. Lucy Food Pantry, which supports the Catholic Charities Diocese of Arlington (CCDA). It tracks food inventory, item categories, barcodes, food orders, reports, and pantry staff accounts.

## Project Team

- Aiden D'Antuono
- Lucia Donley
- Rachael Hawkins
- Addai Tavara-Alonso

## Features

- Add and view inventory entries
- Track sorted and unsorted inventory
- View inventory history
- Scan and manage item barcodes
- Add, edit, and delete item categories
- Create individual and recurring food orders
- View and manage existing food orders
- Fill and download fillable St. Lucy food-order PDF forms
- Generate reports
- Export and view report PDFs
- Audit, add, and edit pantry users and permissions
- Profile editing and password changes
- Event calendar and sign-up
- Light and dark interface themes

## User Roles

The application uses the following role levels:

| Role | Access level | Summary |
|---|---:|---|
| Team Member | 1 | Standard inventory and workflow access |
| Food Scheduler | 2 | Additional scheduling and order access |
| Admin | 3 | Full administrative access |

The `vmsroot` account is hardcoded to receive Admin level 3 permissions in the application. The root account should only be used for system administration, and its default password should be changed immediately after installation.

## Technology

Much of the original application framework, page structure, and supporting code came from the previous codebase. Some technologies and files retained from that codebase may no longer be used by the current website or may exist only in pages and scripts that are not directly accessible from the current interface.

- PHP
- MySQL/MariaDB
- HTML, CSS, JavaScript
- jQuery
- Tailwind CSS
- Chart.js
- PHPMailer
- PhpSpreadsheet
- PhpPdf
- PHPUnit
- Playwright

## Local Setup

### Requirements

- XAMPP or another Apache, PHP, and MySQL/MariaDB environment
- PHP 8.4 or newer
- Composer
- Node.js and npm (only needed to run the Playwright tests)

### 1. Install the project

Clone the repository into XAMPP's `htdocs` directory:

```powershell
cd C:\xampp\htdocs
git clone https://github.com/rhawkins530/lucyFoodProject.git
cd lucyFoodProject
```

The project must be served through Apache from `htdocs`. It is not intended to be opened through the `file://` protocol.

### 2. Install PHP dependencies

```powershell
composer install
```

Node.js and npm are only needed for browser-based tests; install those dependencies as described in [Testing](#testing).

### 3. Create the database

1. Start Apache and MySQL/MariaDB in XAMPP.
2. Open `http://localhost/phpmyadmin/`.
3. Create a database named `stlucydb`.
4. Import `sql/stlucydb.sql` into the new database.

### 4. Configure the database connection

Update [`database/dbinfo.php`](database/dbinfo.php) for the local environment. The default local values in the project are:

```php
$host = "localhost";
$database = "stlucydb";
$user = "stlucydb";
$pass = "stlucydb";
```

Create a matching MySQL/MariaDB user in phpMyAdmin or update these values to credentials that already exist locally.

Make sure the PHP `mysqli` extension and the PHP extensions required by Composer packages are enabled.

Do not commit real production credentials. Production host and database credentials belong in the deployment configuration only.

### 5. Start the application

Start Apache and open:

```text
http://localhost/lucyFoodProject/
```

If the database dump includes the root account, its default login is:

```text
Username: vmsroot
Password: vmsroot
```

Change the default password before using the system with real data.

If the root account is missing, delete any stale root row if necessary and open:

```text
http://localhost/lucyFoodProject/insertAdmin.php
```

A successful visit displays `ROOT USER CREATION SUCCESS`.

## SiteGround Setup

The application can be hosted on SiteGround with Apache, PHP, and MySQL. The steps below assume that the SiteGround site has SSH access enabled if Composer will be run on the server.

### 1. Set the PHP version

In the SiteGround Site Tools, select the site's PHP version under **Devs** > **PHP Manager** and use PHP 8.4 or newer. `phppdf/phppdf` and the development dependencies require PHP versions at or above their listed minimums. Ensure the `mysqli` extension and all Composer-required PHP extensions are enabled.

### 2. Upload the application

Upload the repository contents to the SiteGround document root, normally `public_html/`, using Git, SSH/SFTP, or SiteGround's File Manager.

Keep the project in the document root so its PHP entry pages are available directly under the domain. Do not upload only the README or a local database export.

If Composer is available through SSH, install production dependencies from the project directory:

```bash
composer install --no-dev
```

Because Composer dependencies are currently part of the checked-out project as well, you may also upload the existing `vendor/` directory. Do not expose `.git/`, test configuration, or local test credentials as a public document.

### 3. Create the SiteGround database

1. Open **Site Tools** > **Site** > **MySQL**.
2. Create a database for the application.
3. Create a MySQL user.
4. Add the user to the database and grant it the required privileges.
5. Open phpMyAdmin from Site Tools and import [`sql/stlucydb.sql`](sql/stlucydb.sql) into the new database.

### 4. Configure the database connection

Update [`database/dbinfo.php`](database/dbinfo.php) with the SiteGround database host, database name, database user, and database password.

The repository currently includes a local-connection branch and a deployment-specific `SERVER_NAME` branch. The host-name comparison and credentials are installation-specific. Replace or remove the old deployment branch and configure credentials for the current SiteGround environment.

For a secure deployment, avoid storing production database credentials in source-controlled PHP files. Keep them in a private server-side configuration outside the public document root. The current connection code does not read environment variables by default, so environment-based configuration requires updating the connection code to use those values. If existing production credentials are already committed or shared, rotate them before deployment.

The application uses `mysqli` and assumes the database host is reachable from PHP on the SiteGround server.

### 5. Update deployment-specific URLs

Before testing, search the deployed source for old `*.sg-host.com` URLs and replace only the URL settings that apply to the active site. Relevant areas include password-reset links and email scripts. Do not copy old domains or credentials from one deployment into a new one.

For email features, configure the SMTP or application credentials used by the active deployment rather than committing passwords or API keys. Scheduled-email scripts may require a matching cron task in SiteGround.

### 6. Test the deployment

Open the site's domain and verify that:

- The login page loads.
- The database connection succeeds.
- An active account can log in.
- Inventory and food-order pages load.
- PDF, spreadsheet, and email features use valid server-side dependencies and credentials.

The `vmsroot` account must be changed or removed before the site handles real data. You can regenerate it through [`insertAdmin.php`](insertAdmin.php) only when no usable root account exists, then remove or restrict access to that script as appropriate.

## Testing

PHPUnit tests require the local MySQL database and valid database credentials.

```powershell
vendor\bin\phpunit
```

Run the Playwright tests with:

```powershell
npm install
npx playwright install chromium
npm run test:e2e
```

The unauthenticated Playwright tests run without credentials. Authenticated tests require an existing account:

```powershell
$env:PLAYWRIGHT_USERNAME="vmsroot"
$env:PLAYWRIGHT_PASSWORD="vmsroot"
$env:PLAYWRIGHT_BASE_URL="http://localhost/lucyFoodProject/"
npm run test:e2e
```

On PowerShell, remove the temporary environment variables after testing:

```powershell
Remove-Item Env:PLAYWRIGHT_USERNAME
Remove-Item Env:PLAYWRIGHT_PASSWORD
Remove-Item Env:PLAYWRIGHT_BASE_URL
```

## Project Structure

- `database/` - MySQL access functions
- `domain/` - PHP data models
- `include/` - shared input, output, and time helpers
- `email/` - email scripts and PHPMailer
- `sql/` - database export and database documentation
- `tests/` - PHPUnit and Playwright tests
- `css/`, `js/`, `lib/` - frontend assets and libraries
- `images/`, `fonts/` - static application assets

## Database Maintenance

After changing the database schema or seed data, export the database from phpMyAdmin and replace [`sql/stlucydb.sql`](sql/stlucydb.sql). Old database exports are retained in `sql/Old Versions/` for reference and should not be modified as the active schema.

## External Libraries

This list includes libraries used by the current application and libraries retained from previous codebases. Some retained libraries may no longer be reachable from the current website or may only appear in inactive, legacy, or commented-out code.

- jQuery
- Font Awesome
- Tailwind CSS
- Chart.js
- jsPDF and jsPDF AutoTable
- SheetJS (XLSX)
- Bootstrap (retained in the repository; may be unused by the current website)
- PHPMailer
- PhpSpreadsheet
- PhpPdf

The repository also uses PHPUnit and Playwright for development testing; these are test tools rather than website runtime libraries.

## License

This project is licensed under the GNU General Public License v3.0. See [`LICENSE.txt`](LICENSE.txt).
