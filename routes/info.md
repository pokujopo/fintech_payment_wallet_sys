Ndiyo mzee. Nimeisoma hiyo blueprint, na **direction yake ni sahihi**, lakini kabla hatujaanza kuandika migrations kuna marekebisho muhimu sana. Kwa mfumo wetu wa **Laravel 13 + Wallet + AzamPay sasa, lakini baadaye uweze kubadilisha kwenda ClickPesa/Selcom/M-Pesa/Vodacom n.k.**, sitaki tujenge schema ambayo tutailazimika kuivunja baada ya kuanza transactions.

### Kwanza: sheria kuu ya mfumo wetu

Tuta-design hivi:

```text
                    ┌──────────────────────┐
                    │       USERS          │
                    └──────────┬───────────┘
                               │
                               │ 1:N
                               ▼
                    ┌──────────────────────┐
                    │      WALLETS         │
                    │  cached balance      │
                    └──────────┬───────────┘
                               │
                               │
                               ▼
                    ┌──────────────────────┐
                    │    TRANSACTIONS       │
                    │ business transaction  │
                    └──────────┬───────────┘
                               │
                         1:N   │
                               ▼
                    ┌──────────────────────┐
                    │   LEDGER ENTRIES      │
                    │ debit / credit        │
                    └──────────────────────┘


       EXTERNAL PAYMENT PROVIDERS
       ┌──────────┐ ┌──────────┐ ┌──────────┐
       │ AzamPay  │ │ClickPesa │ │ Selcom   │
       └────┬─────┘ └────┬─────┘ └────┬─────┘
            │            │            │
            └────────────┼────────────┘
                         ▼
                 PAYMENT GATEWAY
                  ABSTRACTION
                         │
                         ▼
                   TRANSACTIONS
```

Lakini **sitaki tuanze na tables nne pekee**.

## 1. `wallets`

Hii ndiyo account ya user inayobeba **cached/current balance**.

Mfano:

```text
User A
Wallet
balance = 100,000 TZS
```

Lakini:

> **`wallets.balance` si historical truth.**

Truth ya accounting iko kwenye ledger.

Kwa hiyo mtu akisema:

> "Kwa nini balance yangu ni 100,000?"

Tunaweza ku-reconstruct kutoka ledger na ku-audit.

---

# 2. `transactions`

Hii ni **business event**.

Mfano user aki-deposit 50,000:

```text
TXN-20260913-ABC123

type       = deposit
amount     = 50,000
fee        = 0
status     = completed
```

Lakini transaction yenyewe **haitoshi kujua accounting imefanyikaje**.

Ndiyo maana tuna:

```text
ledger_entries
```

---

# 3. Double-entry ledger

Hapa ndipo ningebadilisha kidogo blueprint uliyoniletea.

Kwa mfano user ana-deposit TZS 50,000 kutoka mobile money kwenda wallet yake.

Accounting inaweza kuwa:

```text
                    DEBIT              CREDIT

Mobile Money       -50,000
User Wallet                           +50,000
```

Au kwenye internal accounting architecture tunaweza kuwa na **system/settlement accounts** badala ya ku-represent kila external provider kama wallet ya kawaida.

Muhimu zaidi:

```text
TOTAL DEBITS = TOTAL CREDITS
```

**Kila posted transaction lazima ibalance.**

Mfano transfer:

```text
A wallet
DEBIT   20,000

B wallet
CREDIT  20,000
```

Fee:

```text
A wallet
DEBIT   20,000

B wallet
CREDIT  19,500

Fee account
CREDIT     500
```

Hii ndiyo architecture ninayotaka kwa system yetu.

---

# 4. Tatizo moja kwenye blueprint: `wallet_id` pekee

Kwa version yetu ya production, sitaki ledger iwe simplistic sana.

Badala ya kufikiria:

```text
ledger_entries
    wallet_id
    debit/credit
```

tutafikiria:

```text
ledger_entries
    transaction_id
    wallet_id
    direction
    amount
```

na transaction ndiyo inakuwa parent.

Lakini baadaye tunaweza kwenda hatua ya juu zaidi ya accounting kwa kuweka **system accounts**.

Hii itatusaidia sana kwenye:

```text
fees
revenue
settlement
provider clearing
refunds
reversals
chargebacks
```

---

# 5. Na kuna tables muhimu ambazo blueprint imeacha

Kwa fintech yetu mimi ningependekeza **Phase 1 architecture** iwe hivi:

```text
users
   │
   └── wallets
          │
          └── ledger_entries
                 │
                 └── transactions

transactions
   │
   ├── payment_attempts
   │
   ├── provider_transactions
   │
   └── webhook_events

idempotency_keys

audit_logs
```

Hizi ndizo muhimu.

### `idempotency_keys`

Hii ni muhimu sana.

User akibonyeza:

```text
PAY
PAY
PAY
PAY
```

mara nne kwa haraka, hatutaki:

```text
4 transactions
```

Tunataka:

```text
1 transaction
3 requests rejected/returned existing result
```

Kwa hiyo API yetu itatumia:

```http
Idempotency-Key: 9b8f....
```

---

# 6. `payment_attempts`

Usichanganye:

```text
transaction
```

na:

```text
provider request
```

Mfano user ana-deposit 100,000.

Business transaction ni moja:

```text
TXN-001
```

Lakini AzamPay request inaweza:

```text
attempt #1 → timeout
attempt #2 → timeout
attempt #3 → success
```

Hatutaki kutengeneza transactions tatu.

Tunakuwa na:

```text
transactions
    TXN-001
        │
        ├── attempt 1 failed
        ├── attempt 2 timeout
        └── attempt 3 successful
```

Hii ni **very important** kwa payment systems.

---

# 7. Provider abstraction

Hili ndilo jambo ambalo linahusiana moja kwa moja na tulichokuwa tunazungumzia kuhusu **AzamPay + aggregator switching**.

Sitaki business logic yetu iwe hivi:

```php
if ($provider === 'azampay') {
    // AzamPay code
}
```

kila sehemu ya system.

Badala yake:

```text
Wallet
   ↓
Payment Service
   ↓
Payment Gateway Interface
   ↓
AzamPayGateway
```

Baadaye:

```text
PaymentGatewayInterface
       │
       ├── AzamPayGateway
       ├── ClickPesaGateway
       ├── SelcomGateway
       └── OtherGateway
```

Kwa hiyo Wallet system yetu **haijui details za AzamPay**.

Inajua tu:

```php
collect()
disburse()
checkStatus()
refund()
```

Provider ndiye anayejua API yake.

Hii ndiyo itatufanya tuweze kubadilisha provider bila kuvunja wallet core.

---

# 8. Flow ya DEPOSIT

Tutengeneza flow kama hii:

```text
USER
 │
 │ Deposit 50,000
 ▼
POST /wallet/deposits
 │
 ▼
Validate request
 │
 ▼
Idempotency check
 │
 ▼
Create transaction
 │
 │ status = pending
 ▼
Payment Gateway
 │
 ▼
AzamPay
 │
 ├── success
 │
 ├── pending
 │
 └── failed
```

Kama payment imethibitishwa:

```text
transaction
     │
     ▼
DB::transaction()
     │
     ├── lock wallet
     │
     ├── create ledger entries
     │
     ├── update wallet balance
     │
     └── mark transaction completed
```

Kisha:

```text
COMMIT
```

---

# 9. Usifanye hivi

Sitaki code yetu iwe:

```php
$user->wallet->balance += $amount;

$user->wallet->save();
```

halafu tunasema tumemaliza.

Hiyo ni dangerous.

Tunataka:

```text
REQUEST
   ↓
TRANSACTION
   ↓
LEDGER
   ↓
BALANCE CACHE
```

Na balance update iwe ndani ya database transaction pamoja na ledger.

---

# 10. `lockForUpdate()` ni muhimu

Mfano balance:

```text
10,000 TZS
```

requests mbili zinaingia wakati mmoja:

```text
Request A → send 8,000
Request B → send 8,000
```

Bila lock:

```text
A sees 10,000
B sees 10,000

A → 2,000
B → 2,000

❌ user ametuma 16,000
```

Kwa:

```php
Wallet::query()
    ->whereKey($walletId)
    ->lockForUpdate()
    ->firstOrFail();
```

database inafanya requests zisigongane.

Result:

```text
A → succeeds
B → sees 2,000
B → rejected
```

---

# 11. Redis isiwe source of truth

Hii pia nataka tuwe makini.

Redis tutaitumia kwa:

```text
queues
caching
rate limiting
locks where appropriate
temporary states
notifications
```

Lakini:

```text
❌ Redis balance
❌ Redis ledger
❌ Redis as financial source of truth
```

Financial truth:

```text
DATABASE
```

Redis ikifa, system yetu inapaswa kuendelea kujua pesa zote kutoka database.

---

# 12. Architecture ya folder nitakayopendekeza

Kwa Laravel 13 yetu:

```text
app/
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
│           ├── InsufficientBalance.php
│           ├── DuplicateTransaction.php
│           └── InvalidTransaction.php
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
│   ├── Wallet.php
│   ├── Transaction.php
│   ├── LedgerEntry.php
│   ├── PaymentAttempt.php
│   ├── ProviderTransaction.php
│   ├── WebhookEvent.php
│   └── IdempotencyKey.php
│
└── Http/
    └── Controllers/
        └── Api/
            └── Wallet/
                ├── DepositController.php
                ├── WithdrawalController.php
                ├── TransferController.php
                └── TransactionController.php
```

Hatutaki kuanza kutengeneza folder zote leo. Tutajenga **kwa stages**.

---

# 13. Database yetu ya mwanzo

Ningependekeza tusianze na migrations zote kwa pamoja.

### Stage 1 — Core accounting

```text
users
wallets
transactions
ledger_entries
```

### Stage 2 — Security/reliability

```text
idempotency_keys
audit_logs
```

### Stage 3 — External payments

```text
payment_attempts
provider_transactions
webhook_events
```

### Stage 4 — Operational system

```text
settlements
refunds
reconciliation
```

Hii ndiyo njia nzuri zaidi.

---

# 14. Na muhimu zaidi: balance reconciliation

Tutakuwa na uwezo wa ku-run check kama:

```text
wallet.balance
       VS
SUM(ledger credits)
-
SUM(ledger debits)
```

Mfano:

```text
Wallet balance = 250,000

Ledger:
credits = 500,000
debits  = 250,000

calculated = 250,000

STATUS = OK
```

Lakini ikitokea:

```text
wallet.balance = 250,000
ledger calculated = 230,000
```

tunapata:

```text
🚨 ACCOUNTING MISMATCH
```

Hii ni muhimu sana kwa fintech.

---

# 15. Kwa hiyo usianze kuandika migrations bado

**Order ambayo ningetumia kwenye project yetu ni:**

```text
STEP 1
Architecture
       ↓
STEP 2
Database schema
       ↓
STEP 3
Migrations
       ↓
STEP 4
Models + relationships
       ↓
STEP 5
Ledger engine
       ↓
STEP 6
Wallet service
       ↓
STEP 7
Idempotency + locking
       ↓
STEP 8
Payment gateway abstraction
       ↓
STEP 9
AzamPay implementation
       ↓
STEP 10
Webhooks
       ↓
STEP 11
Queues / Redis / Horizon
       ↓
STEP 12
Reconciliation + audit
       ↓
STEP 13
API
```

**Na mimi ningependekeza tusichanganye Wallet na AzamPay mapema.** Kwanza tujenge **financial core yenyewe** inayoweza ku-credit/debit wallet kwa usalama. Baada ya hapo ndiyo tuiunganishe na AzamPay.

Hivyo tukifanya mistake kwenye AzamPay, **haitaharibu accounting architecture yetu**.

### Hatua yetu inayofuata

Tuanze na **Stage 1: Database Design halisi ya Laravel 13** — nitakupa migration ya kila table (`wallets`, `transactions`, `ledger_entries`) ikiwa na:

* indexes sahihi
* foreign keys
* unique constraints
* decimal/money handling
* transaction statuses
* debit/credit
* UUID/reference strategy
* timestamps
* soft-delete pale inapofaa
* na relationships za Models.

**Hapo ndipo tutakapoweka msingi wa wallet yetu kabla ya kuandika hata endpoint moja.**
