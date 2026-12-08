# UIC Events & Ticketing — Foundation

This is the first implementation foundation for the UIC event-management platform.

## Stack
- PHP 8.1+
- MySQL 8+ (MariaDB 10.5+ should also work)
- PDO with prepared statements
- Server-side sessions
- Paywave Express integration is planned through server-side PHP only

## Included in this foundation
- Initial MySQL schema
- Environment/configuration template
- PDO database connection
- Basic public events page
- Single-admin login, dashboard and logout
- One-time admin creation script
- Initial event, ticket, order, payment, issued-ticket and gallery schema

## Local setup with XAMPP
1. Copy the `uic` folder into `C:\xampp\htdocs\`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin and create and select a database named `uic_events`.
4. Import `database/uic.sql`.
5. Copy `.env.example` to `.env` and set the database values.
6. Visit `http://localhost/uic/install/create-admin.php` once to create the first administrator.
7. Delete `install/create-admin.php` immediately after the admin account is created.
8. Visit `http://localhost/uic/admin/login.php`.

For an existing installation, import the relevant SQL file from `database/migrations/` to add new feature tables.

## Deploying on Render

This PHP app is configured as a Docker web service. It requires a MySQL-compatible database; Render's managed PostgreSQL is not compatible with this project's MySQL schema and queries.

1. Push this project to a GitHub repository and connect that repository to Render.
2. Create a MySQL 8 database. You can use an external MySQL provider or deploy Render's [MySQL template](https://render.com/docs/deploy-mysql). If you deploy MySQL on Render, keep the database and web service in the same region and use its internal hostname.
3. Create a Blueprint from the repository's `render.yaml`, or create a Docker web service using the included `Dockerfile`. The Blueprint configures a paid Starter service and a persistent disk for uploaded images.
4. Set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` to the MySQL connection details in the Render dashboard. Keep credentials in Render environment variables; never commit `.env`.
5. In the web service's Shell, import the initial schema with `MYSQL_PWD="$DB_PASS" mysql --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" "$DB_NAME" < /var/www/html/database/uic.sql`. For an existing database, import only the required files from `database/migrations/`.
6. Open the deployed site and create the first administrator at `/install/create-admin.php`. Enter the generated `ADMIN_SETUP_TOKEN` from the Render dashboard. The setup page disables itself after the first administrator is created.

The persistent disk is mounted at `assets/uploads`, so event and gallery uploads survive redeploys. Render disks require a paid web service and keep the service to one instance. The deployment uses Render's default web port, `10000`.

Paid checkout currently uses Paywave Express, not Daraja. Add the Paywave credentials as private Render environment variables if paid checkout is needed. The local `.env` file and existing local database are not uploaded automatically.
Files in the local `assets/uploads` folder are excluded from the Docker image; transfer any existing uploads to the Render disk separately.

## Important security notes
- Do not upload `.env` to a public repository or expose it through the web server.
- Do not put Paywave API credentials in JavaScript or HTML.
- Do not issue tickets merely because the browser returns to a success page.
- The payment workflow must verify the transaction server-side using Paywave's transaction-status endpoint and reconcile the amount and order reference before marking an order paid.
- Configure the Paywave webhook URL only after the project has a public HTTPS address.
- The webhook implementation must be completed with provider-supported authenticity verification or a server-side status check before real payments are accepted.

## Current status
Public ticket checkout is available at `checkout.php?event=<event-id>`. Customers can select ticket types, submit their details, pay using an M-Pesa STK Push, and retrieve issued ticket codes from their order page.

The public homepage also includes an account-free community board for encouragement and Bible-verse posts. The daily KJV verse is fetched from Bible API and cached by date; administrators write and schedule the accompanying devotion in Admin → Settings.

Paid checkout requires valid `PAYWAVE_API_KEY` and `PAYWAVE_EMAIL` values in the private `.env` file. Payments are confirmed by a server-side transaction-status request; tickets are not issued based only on the browser redirect or payment prompt.

The project is still a development foundation and needs a production security review and deployment configuration before public launch. Ticket codes are issued after verified payment; a QR scanner and email delivery are not included yet.

## Paywave Express reference
The public Paywave Express documentation currently describes:
- STK Push: `POST https://paywavexpress.co.ke/v1/stkpush`
- Transaction status: `POST https://paywavexpress.co.ke/v1/tstatus`
- Required request fields: `api_key`, `email`, `amount`, `msisdn`, `reference`
- STK Push response includes `transaction_request_id`
- Status response includes `TransactionStatus`, `TransactionAmount`, `TransactionReference`, and `TransactionReceipt`

See https://paywavexpress.co.ke/documentation/
