# UltraShip Mini Payment Ledger and Invoice Service

This repository contains a small web app for invoice payment and ledger tracking.

## Tech stack
- Backend: Laravel 12 with Eloquent ORM and SQLite for local development.
- Frontend: React 19 with Vite, Zustand for state, and Axios for HTTP requests.

## Architecture and business rules

### Ledger model
- Account balances are not stored directly in the `accounts` table.
- The balance is derived from the related ledger postings in `postings`.
- Every posted transaction must balance. The code checks that the sum of posting amounts is zero before it saves the transaction.

### Invoice and payment rules
- The backend computes the invoice outstanding balance from the invoice total and successful payments.
- A payment that is larger than the outstanding balance is rejected.
- Payments are idempotent using a unique `idempotency_key` on each payment record.
- The invoice row is locked while the payment is applied so concurrent requests do not overpay the same invoice.

## API endpoints

The app uses REST endpoints for the main actions.

- `GET /api/accounts` — list ledger accounts.
- `POST /api/accounts` — create a ledger account.
- `GET /api/accounts/{id}` — show account details and balance.
- `GET /api/invoices` — list invoices.
- `POST /api/invoices` — create an invoice or generate a demo invoice.
- `GET /api/invoices/{id}` — get a single invoice with items and payments.
- `POST /api/invoices/{id}/pay` — apply a payment to an invoice.
- `POST /api/payments/{paymentId}/refund` — refund a successful payment.

## Running locally

### Backend setup
From the `backend` folder:

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
```

### Start the backend

```powershell
php artisan serve
```

This will start the API on `http://127.0.0.1:8000`.

### Start the frontend

From the `frontend` folder:

```powershell
npm install
copy .env.example .env
npm run dev
```

Open the Vite URL shown in the terminal, usually `http://localhost:5173`.

## Running tests

From the `backend` folder:

```powershell
php artisan test
```

The backend tests use SQLite in memory and cover the following flows:

- unbalanced transaction rejection
- account balance derivation from postings
- overpayment guard for invoices
- idempotent payment handling
- concurrent payment safety
- refund flow and ledger reversal

## Notes

- The frontend does not call a direct `POST /api/transactions` endpoint. Transaction and posting creation happen through invoice payment and refund actions.
- The UI includes a refund option for successful payments.
- The payment flow relies on the same currency for invoice, account, and postings. This project does not perform currency exchange.
- Authentication is not implemented here so the app focuses on ledger logic and invoice workflow.

## Possible improvements

- Add currency conversion support with exchange rate lookup and separate FX gain/loss postings.
- Add a database trigger or application observer to enforce balanced ledger postings at a lower level.
- Add real-time updates so the interface refreshes automatically when new payments arrive.
