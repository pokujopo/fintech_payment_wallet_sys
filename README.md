# Wallet & Payment System

## Final Scope & Architecture Specification

**Project:** Wallet & Payment Infrastructure
**Framework:** Laravel 13
**Primary Database:** Relational SQL Database
**Cache / Queue:** Redis
**Payment Provider:** Provider-agnostic architecture, initially AzamPay
**Architecture:** Modular Domain + Service Architecture
**Accounting Model:** Double-Entry Ledger
**API Style:** REST API
**Environment:** Development / Staging / Production

---

# 1. System Purpose

This system is a secure financial infrastructure for managing:

* User wallets
* Wallet balances
* Deposits
* Withdrawals
* Internal transfers
* Payments
* Transaction history
* Fees
* Refunds
* External payment providers
* Payment webhooks
* Financial ledger
* Audit trails
* Reconciliation

The system is designed so that the wallet core does **not depend directly on a specific payment provider**.

The first payment provider will be:

```text
AzamPay
```

Additional providers can later be added without rewriting the wallet core:

```text
ClickPesa
Selcom
M-Pesa
Airtel Money
Other providers
```

---

# 2. Core Architecture Principle

The most important rule in the entire system is:

> Financial balances must never be changed without a corresponding accounting record in the ledger.

The system uses:

```text
Double-Entry Ledger
```

Every completed financial operation must have balanced accounting entries.

Example:

```text
Transfer 20,000 TZS

Wallet A
DEBIT   20,000

Wallet B
CREDIT  20,000
```

Therefore:

```text
TOTAL DEBITS = TOTAL CREDITS
```

This rule must always remain true for posted financial transactions.

---

# 3. Source of Truth

The relational database is the financial source of truth.

The following are NOT financial sources of truth:

```text
Redis
Frontend
Mobile application
Cached API response
wallet balance displayed by UI
Payment provider response
```

The database ledger is the authoritative accounting record.

`wallets.balance` is a cached/current balance used for fast operations and must remain consistent with the ledger.

---

# 4. High-Level System Architecture

```text
                         CLIENTS
                            │
             ┌──────────────┼──────────────┐
             │              │              │
          Web App       Mobile App      Admin
             │              │              │
             └──────────────┼──────────────┘
                            │
                            ▼
                     REST API
                            │
                            ▼
                  Authentication Layer
                            │
                            ▼
                    Wallet Domain
                            │
          ┌─────────────────┼─────────────────┐
          │                 │                 │
       Deposit          Withdrawal         Transfer
          │                 │                 │
          └─────────────────┼─────────────────┘
                            │
                            ▼
                    Transaction Engine
                            │
                            ▼
                      Ledger Engine
                            │
                    ┌───────┴───────┐
                    │               │
                 Wallet          Accounts
                    │
                    ▼
                 Database


External Payment Flow:

Wallet System
      │
      ▼
Payment Gateway Interface
      │
 ┌────┼───────────────┐
 │    │               │
AzamPay ClickPesa   Selcom
 │
 ▼
External Provider
 │
 ▼
Webhook / Callback
 │
 ▼
Payment Verification
 │
 ▼
Transaction Engine
 │
 ▼
Ledger
```

---

# 5. Main System Modules

The system is divided into the following modules.

## 5.1 Authentication & Users

Responsible for:

* User identity
* Authentication
* Roles
* Account status
* Phone/email information
* Access control

Possible roles:

```text
customer
agent
merchant
admin
```

Possible account states:

```text
active
suspended
frozen
```

---

# 6. Wallet Module

Responsible for:

* Creating wallets
* Wallet ownership
* Currency
* Current balance
* Wallet status
* Balance locking
* Balance validation

A user may have one or multiple wallets depending on future requirements.

Example:

```text
User
 ├── TZS Wallet
 └── USD Wallet
```

Wallet balance must use exact decimal/integer money representation.

Floating-point arithmetic must not be used for financial calculations.

---

# 7. Transaction Module

A transaction represents a business-level financial event.

Examples:

```text
deposit
withdrawal
transfer
payment
refund
fee
reversal
```

Each transaction has:

```text
reference
type
amount
fee
status
source
metadata
timestamps
```

Possible statuses:

```text
pending
processing
completed
failed
cancelled
reversed
```

The exact status flow depends on transaction type.

---

# 8. Ledger Module

The ledger is the accounting core.

Each posted transaction generates ledger entries.

Example:

```text
Transaction:
TXN-001
Amount:
50,000 TZS

Ledger:

Entry 1
Wallet A
DEBIT
50,000

Entry 2
Wallet B
CREDIT
50,000
```

For a transaction involving a fee:

```text
Wallet A
DEBIT     50,000

Wallet B
CREDIT    49,500

Fee Account
CREDIT       500
```

The ledger must always balance.

```text
SUM(DEBITS) = SUM(CREDITS)
```

Ledger entries must be immutable after posting.

Corrections must be made through:

```text
reversal
refund
adjustment
```

and not by silently editing historical ledger records.

---

# 9. Payment Module

The payment module handles external payment providers.

The wallet core must communicate through an abstraction:

```text
PaymentGatewayInterface
```

The wallet system must NOT contain provider-specific API code.

Architecture:

```text
Wallet
   │
   ▼
Payment Service
   │
   ▼
PaymentGatewayInterface
   │
   ├── AzamPayGateway
   ├── ClickPesaGateway
   └── SelcomGateway
```

This makes providers replaceable.

---

# 10. Provider Responsibilities

A payment provider implementation is responsible for:

* Authentication with provider
* Creating collection requests
* Creating payout requests
* Checking transaction status
* Handling provider references
* Parsing provider responses
* Provider-specific error handling
* Provider webhook verification

The provider implementation must NOT directly manipulate wallet balances.

It only reports payment events/results to the payment system.

---

# 11. Deposit Flow

Example:

```text
User
 │
 │ Deposit 100,000
 ▼
POST /wallet/deposit
 │
 ▼
Validate request
 │
 ▼
Check Idempotency-Key
 │
 ▼
Create transaction
 │
 │ status = pending
 ▼
Create payment attempt
 │
 ▼
Payment Gateway
 │
 ▼
AzamPay
 │
 ├── successful
 ├── pending
 └── failed
```

The wallet is credited only after the payment has been sufficiently verified.

Successful flow:

```text
Provider confirmation
        │
        ▼
Verify transaction
        │
        ▼
Database Transaction
        │
        ├── Lock required wallet/account
        ├── Create ledger entries
        ├── Update wallet balance
        └── Mark transaction completed
        │
        ▼
Commit
```

---

# 12. Withdrawal Flow

Example:

```text
User
 │
 │ Withdraw 50,000
 ▼
Validate request
 │
 ▼
Idempotency check
 │
 ▼
Lock wallet
 │
 ▼
Check available balance
 │
 ▼
Create withdrawal transaction
 │
 ▼
Create ledger/reservation according to withdrawal design
 │
 ▼
Payment Gateway
 │
 ▼
External Provider
 │
 ├── success
 ├── pending
 └── failed
```

The exact ledger treatment for pending withdrawals must be implemented so that funds cannot be spent twice.

---

# 13. Internal Transfer Flow

Example:

```text
User A
 │
 │ Transfer 20,000
 ▼
Validate
 │
 ▼
Idempotency
 │
 ▼
Database Transaction
 │
 ├── Lock Wallet A
 ├── Lock Wallet B
 ├── Check balance
 ├── Create transaction
 ├── Debit Wallet A
 ├── Credit Wallet B
 └── Create ledger entries
 │
 ▼
Commit
```

Result:

```text
Wallet A
-20,000

Wallet B
+20,000
```

No external payment provider is required for an internal transfer.

---

# 14. Database Transactions / ACID

All operations that modify financial state must use database transactions.

Example:

```php
DB::transaction(function () {
    // financial operations
});
```

If any critical operation fails:

```text
ROLLBACK
```

Everything inside the transaction is reverted.

This prevents:

```text
Money deducted
but not credited
```

or:

```text
Ledger created
but balance not updated
```

---

# 15. Database Row Locking

Concurrent financial operations must use database row locking where necessary.

Example:

```php
->lockForUpdate()
```

Purpose:

```text
Prevent race conditions
Prevent double spending
Prevent negative balances
Protect concurrent balance updates
```

Example:

```text
Balance = 10,000

Request A → withdraw 8,000
Request B → withdraw 8,000
```

Only one request should be allowed to consume the available balance.

---

# 16. Idempotency

All money-moving API operations must support idempotency.

Example:

```http
Idempotency-Key: unique-request-id
```

If the same request is submitted multiple times:

```text
Request 1 → transaction created
Request 2 → existing transaction returned
Request 3 → existing transaction returned
```

It must NOT create three financial transactions.

---

# 17. Payment Attempts

A business transaction and a provider request are different concepts.

Example:

```text
Transaction
TXN-001
Amount: 100,000
```

Provider attempts:

```text
Attempt #1 → timeout
Attempt #2 → timeout
Attempt #3 → success
```

The system still has:

```text
1 business transaction
3 payment attempts
```

This provides a reliable operational history.

---

# 18. Webhooks

External providers may notify the system through webhooks.

Webhook flow:

```text
Provider
   │
   ▼
Webhook Endpoint
   │
   ▼
Authenticate / Verify Signature
   │
   ▼
Find Provider Transaction
   │
   ▼
Check Idempotency
   │
   ▼
Validate State Transition
   │
   ▼
Transaction Service
   │
   ▼
Ledger
```

Webhook requests must be treated as untrusted input until verified.

The system must not blindly trust:

```text
amount
status
reference
customer
```

coming from an external request.

---

# 19. Redis

Redis is an infrastructure component, not the financial source of truth.

Redis will be used for:

```text
Queue
Cache
Rate limiting
Temporary locks where appropriate
Background jobs
Performance optimization
```

Possible queue jobs:

```text
SendTransactionNotification
ProcessPaymentWebhook
CheckPendingPayment
SendSMS
SendEmail
RefreshCache
ReconciliationJob
```

If Redis becomes unavailable, financial records must remain safe in the SQL database.

---

# 20. Queue Architecture

Long-running or non-critical tasks should not block the main API request.

Example:

```text
Payment Completed
       │
       ├── Financial DB update
       │
       └── Dispatch Jobs
                │
                ├── SMS
                ├── Email
                ├── Notification
                └── Cache refresh
```

Financial state must be committed before non-critical side effects.

---

# 21. Audit Logging

Sensitive operations must be auditable.

Examples:

```text
Login
Wallet freeze
Wallet unfreeze
Manual adjustment
Refund
Reversal
Admin action
Provider configuration change
User status change
```

Audit logs should contain information such as:

```text
actor
action
resource
resource_id
before
after
IP
user_agent
timestamp
```

Audit logs are for investigation and operational accountability.

---

# 22. Reconciliation

The system must provide reconciliation between:

```text
Internal transactions
Ledger
Wallet balances
External provider transactions
Settlement records
```

Example:

```text
Internal:
100,000 SUCCESS

Provider:
100,000 SUCCESS

Ledger:
100,000 CREDIT

Wallet:
+100,000
```

All should agree.

A mismatch must be detectable.

Example:

```text
🚨 RECONCILIATION MISMATCH

Internal transaction = 100,000
Provider transaction = 100,000
Ledger = 100,000
Wallet balance impact = 0
```

Such cases must be investigated rather than silently corrected.

---

# 23. Core Database

The system uses one primary relational database for financial data.

Initial core tables:

```text
users
wallets
transactions
ledger_entries
```

Security/reliability tables:

```text
idempotency_keys
audit_logs
```

Payment infrastructure tables:

```text
payment_attempts
provider_transactions
webhook_events
```

Future operational tables:

```text
settlements
refunds
reconciliation_records
```

The exact implementation may add supporting tables where required.

---

# 24. Database Relationship

High-level relationship:

```text
users
 │
 │ 1:N
 ▼
wallets
 │
 │ 1:N
 ▼
ledger_entries
 │
 │ N:1
 ▼
transactions
```

Payment infrastructure:

```text
transactions
 │
 └── payment_attempts
          │
          ▼
   provider_transactions
```

Webhook infrastructure:

```text
webhook_events
      │
      ▼
provider_transactions
      │
      ▼
transactions
```

---

# 25. Core Tables

## users

Stores identity and account information.

Main concepts:

```text
id
name
email
phone_number
role
status
timestamps
```

---

## wallets

Stores user wallet information and cached balance.

Main concepts:

```text
id
user_id
currency
balance
status
timestamps
```

Wallet ownership must be protected by database constraints.

---

## transactions

Stores business-level financial operations.

Main concepts:

```text
id
reference
type
amount
fee
status
currency
metadata
timestamps
```

`reference` must be unique.

---

## ledger_entries

Stores accounting entries.

Main concepts:

```text
id
transaction_id
wallet_id / account reference
direction
amount
currency
timestamps
```

Direction:

```text
debit
credit
```

Ledger entries become historical accounting records and must not be casually modified.

---

## idempotency_keys

Protects money-moving APIs against duplicate requests.

Conceptually:

```text
key
user
endpoint
request_hash
transaction
response
expires_at
timestamps
```

---

## payment_attempts

Tracks individual attempts to communicate with a provider.

Conceptually:

```text
transaction
provider
attempt_number
request_reference
provider_reference
status
request/response metadata
timestamps
```

---

## provider_transactions

Maps internal transactions to external provider transactions.

This allows the system to know:

```text
Our transaction
        ↕
Provider transaction
```

without coupling the wallet core to one provider.

---

## webhook_events

Stores incoming provider webhook events.

Used for:

```text
idempotency
debugging
audit
reprocessing
provider reconciliation
```

---

## audit_logs

Stores security and administrative history.

---

# 26. Folder Structure

The project follows a modular architecture.

```text
app/
│
├── Domain/
│   └── Wallet/
│       ├── Actions/
│       │   ├── DepositWallet.php
│       │   ├── WithdrawWallet.php
│       │   ├── TransferWallet.php
│       │   └── RefundTransaction.php
│       │
│       ├── Contracts/
│       │   └── PaymentGatewayInterface.php
│       │
│       ├── DTOs/
│       │   ├── DepositData.php
│       │   ├── WithdrawalData.php
│       │   └── TransferData.php
│       │
│       ├── Services/
│       │   ├── WalletService.php
│       │   ├── LedgerService.php
│       │   └── TransactionService.php
│       │
│       └── Exceptions/
│
├── Payments/
│   ├── Gateways/
│   │   ├── AzamPayGateway.php
│   │   ├── ClickPesaGateway.php
│   │   └── SelcomGateway.php
│   │
│   └── Services/
│       └── PaymentService.php
│
├── Models/
│   ├── User.php
│   ├── Wallet.php
│   ├── Transaction.php
│   ├── LedgerEntry.php
│   ├── PaymentAttempt.php
│   ├── ProviderTransaction.php
│   ├── WebhookEvent.php
│   ├── IdempotencyKey.php
│   └── AuditLog.php
│
├── Http/
│   ├── Controllers/
│   │   └── Api/
│   │       └── Wallet/
│   │           ├── DepositController.php
│   │           ├── WithdrawalController.php
│   │           ├── TransferController.php
│   │           └── TransactionController.php
│   │
│   └── Requests/
│
└── Jobs/
```

---

# 27. Database Migrations

Migrations will be separated according to dependency order.

Recommended order:

```text
1. users
2. wallets
3. transactions
4. ledger_entries
5. idempotency_keys
6. audit_logs
7. payment_attempts
8. provider_transactions
9. webhook_events
10. settlements
11. refunds
12. reconciliation_records
```

Foreign keys must follow the dependency order.

---

# 28. API Architecture

API routes are versioned.

Example:

```text
/api/v1/
```

Wallet endpoints will follow resource-oriented naming.

Examples:

```text
POST /api/v1/wallet/deposits
POST /api/v1/wallet/withdrawals
POST /api/v1/wallet/transfers
GET  /api/v1/wallet
GET  /api/v1/wallet/transactions
GET  /api/v1/wallet/transactions/{reference}
```

Provider webhook endpoints are separated from normal user APIs.

Example:

```text
POST /api/v1/webhooks/azampay
```

---

# 29. Authentication

Authentication is separate from wallet accounting.

Authentication proves:

```text
Who is the user?
```

Authorization determines:

```text
What can the user do?
```

Accounting determines:

```text
What financial operation actually occurred?
```

These concerns must not be mixed together.

---

# 30. Security Rules

The following rules are mandatory.

### Rule 1

Never trust frontend balance.

### Rule 2

Never accept a client-provided transaction status as final.

### Rule 3

Never directly modify wallet balance outside the wallet/ledger service.

### Rule 4

Never delete completed financial transactions.

### Rule 5

Never edit historical ledger entries to hide mistakes.

### Rule 6

Use database transactions for financial state changes.

### Rule 7

Use row locking where concurrent balance access can occur.

### Rule 8

Use idempotency for money-moving operations.

### Rule 9

Verify external provider callbacks.

### Rule 10

Do not store sensitive provider credentials in source code.

### Rule 11

Do not log secrets, API keys, passwords or sensitive payment credentials.

### Rule 12

External providers must never directly update wallet balances.

---

# 31. Money Handling Rules

Financial amounts must never use floating-point arithmetic.

Bad:

```text
float
double
```

Preferred:

```text
DECIMAL
```

or another exact integer-based money representation where appropriate.

Currency must always be explicit.

Example:

```text
100,000 TZS
```

is different from:

```text
100,000 USD
```

Transactions must carry currency context.

---

# 32. Transaction State Principle

A transaction can move through controlled states.

Example:

```text
pending
   │
   ▼
processing
   │
   ├── completed
   │
   └── failed
```

Invalid state transitions must be rejected.

Example:

```text
completed → pending
```

must not happen.

If a completed transaction needs correction:

```text
completed
    │
    ▼
reversal/refund
```

instead of changing history.

---

# 33. Refunds and Reversals

Refunds and reversals are new accounting events.

Example:

Original:

```text
Wallet A
DEBIT 50,000

Wallet B
CREDIT 50,000
```

Reversal:

```text
Wallet A
CREDIT 50,000

Wallet B
DEBIT 50,000
```

The original transaction remains unchanged.

This preserves the audit trail.

---

# 34. Caching Rules

Caching may be used for:

```text
Wallet display
Transaction lists
Configuration
Non-financial data
```

Cached data must never override the database.

Whenever financial state changes:

```text
Database
   ↓
Commit
   ↓
Invalidate/refresh cache
```

---

# 35. Observability

Production system must provide:

```text
Application logs
Transaction logs
Provider logs
Webhook logs
Queue monitoring
Failed job monitoring
Database monitoring
Reconciliation monitoring
```

Every financial transaction should have a traceable reference.

Example:

```text
TXN-20260913-8F72K
```

This reference should be searchable throughout the system.

---

# 36. Error Handling

Errors must be classified.

Examples:

```text
Validation error
Authentication error
Authorization error
Insufficient balance
Duplicate request
Provider error
Timeout
Webhook error
Database error
Internal system error
```

The API must not expose:

```text
SQL errors
stack traces
API credentials
internal secrets
```

in production.

---

# 37. External Provider Failure

If AzamPay is unavailable:

```text
Wallet core
     │
     ▼
Payment Service
     │
     ▼
AzamPay
     │
     X
Provider unavailable
```

The wallet system should record the failed/pending attempt correctly.

It must NOT:

```text
randomly credit wallet
```

because the provider is unavailable.

Pending provider transactions can later be checked or reconciled.

---

# 38. Provider Switching

The architecture is intentionally provider-independent.

Current:

```text
AzamPay
```

Future:

```text
ClickPesa
Selcom
Other Provider
```

Adding a provider should primarily require:

```text
New Gateway implementation
Provider configuration
Provider-specific webhook implementation
Provider-specific tests
```

The following should remain unchanged:

```text
Wallet
Ledger
Transaction Engine
Balance rules
Idempotency
Accounting
```

---

# 39. Testing Strategy

Financial code requires multiple levels of tests.

## Unit Tests

Test:

```text
Ledger calculations
Fee calculations
Balance validation
Transaction state transitions
Provider adapters
```

## Feature Tests

Test:

```text
Deposit
Withdrawal
Transfer
Refund
Webhook
Idempotency
Authentication
Authorization
```

## Concurrency Tests

Test:

```text
Concurrent withdrawals
Concurrent transfers
Duplicate requests
Repeated webhooks
```

## Integration Tests

Test:

```text
Wallet ↔ Payment Service
Payment Service ↔ Provider
Webhook ↔ Transaction Engine
```

---

# 40. Deployment Architecture

Production architecture:

```text
                    Internet
                       │
                       ▼
                     Nginx
                       │
                       ▼
                  Laravel API
                       │
          ┌────────────┼────────────┐
          │            │            │
          ▼            ▼            ▼
       Database      Redis       Queue Worker
                                    │
                                    ▼
                                  Jobs
                                    │
                                    ▼
                              Payment Provider
```

The exact infrastructure can evolve without changing the accounting model.

---

# 41. Environment Separation

The system must support:

```text
local
testing
staging
production
```

Secrets must be environment-specific.

Never commit production credentials into Git.

---

# 42. Configuration

Provider credentials must be stored through environment/configuration mechanisms.

Example concept:

```text
AZAMPAY_CLIENT_ID
AZAMPAY_CLIENT_SECRET
AZAMPAY_API_KEY
AZAMPAY_BASE_URL
```

Exact variables depend on the provider's official API requirements.

---

# 43. Maintenance Rules

When maintaining the system:

1. Read this README first.
2. Identify the affected domain.
3. Do not bypass the transaction engine.
4. Do not directly update wallet balances.
5. Do not modify ledger history.
6. Check idempotency implications.
7. Check concurrency implications.
8. Check webhook behavior.
9. Check provider behavior.
10. Add tests before changing financial logic.
11. Run reconciliation after significant accounting changes.

---

# 44. Golden Rule for Developers

A developer must never write:

```php
$wallet->balance += $amount;
$wallet->save();
```

as a standalone financial operation.

Instead:

```text
API
 ↓
Action
 ↓
Transaction Service
 ↓
Ledger Service
 ↓
Database Transaction
 ↓
Balance Update
```

The financial engine owns money movement.

Controllers do not.

---

# 45. What the Frontend Is Allowed to Do

Frontend can:

```text
Display balance
Request deposit
Request withdrawal
Request transfer
Display transaction history
Display transaction status
```

Frontend cannot decide:

```text
Final balance
Transaction success
Payment confirmation
Fee amount unless server-calculated
Ledger result
User authorization
```

The backend is authoritative.

---

# 46. Financial Flow Summary

## Deposit

```text
User
 ↓
API
 ↓
Idempotency
 ↓
Transaction
 ↓
Payment Provider
 ↓
Provider Verification
 ↓
Ledger
 ↓
Wallet Balance
 ↓
Completed
```

## Withdrawal

```text
User
 ↓
API
 ↓
Idempotency
 ↓
Wallet Lock
 ↓
Balance Validation
 ↓
Transaction
 ↓
Payment Provider
 ↓
Provider Confirmation
 ↓
Ledger / Finalization
 ↓
Completed
```

## Internal Transfer

```text
User A
 ↓
API
 ↓
Idempotency
 ↓
Lock Wallet A + Wallet B
 ↓
Balance Validation
 ↓
Transaction
 ↓
Debit A
 ↓
Credit B
 ↓
Ledger
 ↓
Commit
```

---

# 47. Complete System Flow

```text
                    ┌──────────────┐
                    │    CLIENT    │
                    └──────┬───────┘
                           │
                           ▼
                    ┌──────────────┐
                    │   API v1     │
                    └──────┬───────┘
                           │
                           ▼
                    ┌──────────────┐
                    │ Auth / ACL   │
                    └──────┬───────┘
                           │
                           ▼
                    ┌──────────────┐
                    │ Idempotency  │
                    └──────┬───────┘
                           │
                           ▼
                    ┌──────────────┐
                    │ Wallet       │
                    │ Domain       │
                    └──────┬───────┘
                           │
                           ▼
                    ┌──────────────┐
                    │ Transaction  │
                    │ Engine       │
                    └──────┬───────┘
                           │
                     ┌─────┴─────┐
                     │           │
                     ▼           ▼
                  Ledger      Payment
                     │         Service
                     │           │
                     │           ▼
                     │      Gateway Interface
                     │           │
                     │     ┌─────┼──────┐
                     │     ▼     ▼      ▼
                     │   Azam  Click   Selcom
                     │
                     ▼
                  Database
                     │
                     ▼
                 Reconciliation
```

---

# 48. Project Development Phases

The project will be developed in controlled phases.

## Phase 1 — Foundation

```text
Database schema
Migrations
Models
Relationships
Enums
```

## Phase 2 — Financial Core

```text
Ledger Engine
Transaction Engine
Wallet Service
Balance management
Locking
```

## Phase 3 — Security

```text
Idempotency
Authorization
Audit logs
Rate limiting
Security validation
```

## Phase 4 — Payment Infrastructure

```text
Gateway Interface
Payment Service
Payment Attempts
Provider Transactions
Webhooks
```

## Phase 5 — AzamPay

```text
AzamPay Gateway
Collection
Payout
Status checking
Webhooks
Error handling
```

## Phase 6 — Async Infrastructure

```text
Redis
Queues
Workers
Notifications
Retry mechanisms
```

## Phase 7 — Reliability

```text
Reconciliation
Refunds
Reversals
Settlement
Monitoring
```

## Phase 8 — Production

```text
Security audit
Load testing
Concurrency testing
Integration testing
Deployment
Monitoring
Backup
Recovery testing
```

---

# 49. Definition of Done

The wallet system is not considered production-ready merely because:

```text
Deposit works
Withdrawal works
Transfer works
```

It must also satisfy:

```text
✓ Double-entry accounting
✓ Idempotency
✓ Row locking
✓ ACID transactions
✓ Immutable ledger
✓ Provider abstraction
✓ Webhook verification
✓ Audit logging
✓ Reconciliation
✓ Error handling
✓ Retry strategy
✓ Concurrency tests
✓ Security tests
✓ Production logging
✓ Backup strategy
✓ Recovery strategy
```

---

# 50. Non-Negotiable Architecture Rules

These rules must not be broken without updating this architecture document.

```text
1. Database is the financial source of truth.

2. Every completed financial operation must be represented
   in the ledger.

3. Debits must equal credits.

4. Wallet balance must never be changed directly by controllers.

5. Financial state changes must use database transactions.

6. Concurrent balance operations must use appropriate locking.

7. Money-moving APIs must support idempotency.

8. Completed financial records must not be deleted.

9. Historical ledger entries must not be edited to hide corrections.

10. Corrections use refunds, reversals or adjustments.

11. External providers cannot directly modify wallet balances.

12. Provider-specific code stays inside provider adapters.

13. Redis is not a financial source of truth.

14. Frontend is never authoritative for financial state.

15. Provider webhooks must be verified.

16. Provider failure must never cause an unverified wallet credit.

17. Financial amounts must use exact money representation.

18. Every financial transaction must have a unique reference.

19. Production secrets must never be committed to source control.

20. Any change to the financial engine requires tests.
```

---

# 51. Final Architecture

The final system is therefore:

```text
                    WALLET SYSTEM
                         │
          ┌──────────────┼──────────────┐
          │              │              │
        Users          Wallets       Transactions
          │              │              │
          │              │              ▼
          │              │           Ledger
          │              │              │
          └──────────────┴──────────────┘
                         │
                         ▼
                    SQL DATABASE
                         │
              ┌──────────┴──────────┐
              │                     │
           Redis                 Payments
              │                     │
           Queues              Gateway Layer
              │                     │
              │          ┌──────────┼──────────┐
              │          │          │          │
              │        AzamPay    ClickPesa  Selcom
              │
              ▼
          Background Jobs
```

The system is designed around four major principles:

```text
SECURITY
    +
ACCOUNTING
    +
RELIABILITY
    +
PROVIDER INDEPENDENCE
```

These principles take priority over convenience or short-term implementation speed.
