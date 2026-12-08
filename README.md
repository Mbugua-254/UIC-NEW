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
3. Open phpMyAdmin and create a database named `uic_events`.
4. Import `database/uic.sql`.
5. Copy `.env.example` to `.env` and set the database values.
6. Visit `http://localhost/uic/install/create-admin.php` once to create the first administrator.
7. Delete `install/create-admin.php` immediately after the admin account is created.
8. Visit `http://localhost/uic/admin/login.php`.

For an existing installation, import the relevant SQL file from `database/migrations/` to add new feature tables.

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
