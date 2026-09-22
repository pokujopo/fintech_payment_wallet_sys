Ndio. **Umefika kwenye sehemu muhimu sana.** Na kuna correction moja tu kwenye picha yako:

> Senior developer haanzi **DB → Models → Auth → Controllers** moja kwa moja.

Baada ya DB/schema na relationships, hatua kubwa inayofuata ni **ku-design behavior/flow ya system kabla ya kuandika controllers.**

Hii ndiyo njia nataka uichukue kama pattern ya systems zako zote.

---

# 1. Scope → System map

Kwanza unapewa scope.

Mfano:

> “Tengeneza wallet system ambayo user anaweza deposit, withdraw na transfer.”

Usikimbilie Laravel.

Unatoa **actors + actions + rules**:

```text
USER
 ├── Register/Login
 ├── Create wallet
 ├── Deposit
 ├── Withdraw
 ├── Transfer
 └── View transactions

ADMIN
 ├── Freeze wallet
 ├── View transactions
 └── Reconcile payments

PAYMENT PROVIDER
 ├── Receive payment request
 ├── Return response
 └── Send webhook
```

Hii ndiyo **system map**.

---

# 2. Kutoka hapo unatengeneza DB schema

Sasa unauliza:

> “Ili hizi actions ziwezekane, ni data gani lazima ihifadhiwe?”

Ndipo tables zinatokea.

Mfano:

```text
users
wallets
transactions
accounts
ledger_entries
payment_attempts
provider_transactions
webhook_events
...
```

Lakini hapa kuna kitu muhimu:

**Table siyo architecture nzima.**

Table inakuambia data ipo wapi.

Haikuambii bado:

> “Deposit ikitokea, system itafanya nini?”

---

# 3. Sasa una-design Relationships

Hapa umeelewa vizuri.

Unaangalia:

```text
User
 └── hasMany Wallets

Wallet
 └── belongsTo User
 └── hasOne Account

Transaction
 └── hasMany LedgerEntries
 └── hasMany PaymentAttempts

PaymentAttempt
 └── belongsTo Transaction

WebhookEvent
 └── belongsTo? / identifies PaymentAttempt
```

Kisha ndio Models:

```php
User
Wallet
Transaction
LedgerEntry
PaymentAttempt
...
```

na relationships.

**Hii sehemu ndiyo umeelewa vizuri.**

---

# 4. Lakini hapa ndipo watu wengi wanakosea

Baada ya Models hawapaswi kusema:

> “Sasa nitengeneze AuthController.”

Wanapaswa kujiuliza:

# **SYSTEM INAFANYA NINI?**

Tunaita hii **business flow / use cases**.

Kwa wallet:

```text
Deposit
Withdraw
Transfer
Refund
Freeze Wallet
...
```

Kila moja unaichora.

### Deposit

```text
User
 ↓
POST /deposit
 ↓
Validate request
 ↓
Create Transaction
 ↓
Create Payment Attempt
 ↓
Send to Provider
 ↓
Provider processes payment
 ↓
Webhook
 ↓
Verify webhook
 ↓
Mark attempt successful
 ↓
Post ledger
 ↓
Increase wallet
 ↓
Transaction completed
```

Sasa unaelewa system.

---

# 5. Hapo ndipo Domain Logic inaandikwa

Sasa unaanza kutengeneza:

```text
WalletService
LedgerService
TransactionService
DepositWallet
WithdrawalWallet
TransferWallet
```

Kwa nini?

Kwa sababu **business rules zisitawanyike kwenye controllers.**

Mfano:

```text
Withdrawal
```

rules zake:

```text
wallet must be active
        ↓
amount must be valid
        ↓
balance must be enough
        ↓
lock wallet
        ↓
create transaction
        ↓
ledger
        ↓
decrease balance
```

Hizi rules hazipaswi kuishi ndani ya:

```text
WithdrawalController
```

Controller inapaswa kusema tu:

```text
"User ametaka withdrawal.
Chukua request hii.
Ipeleke kwenye use case."
```

---

# 6. Baada ya Domain ndipo unaingia Authentication

Hapa ndipo ulikuwa unaenda mapema kidogo.

Auth ni **cross-cutting infrastructure**, sio lazima iwe ndiyo kitu cha kwanza baada ya models.

Unaweza kui-build mapema kwa sababu APIs zinahitaji user, lakini usiache auth ikutawale architecture yote.

Unaweza kuwa na:

```text
Auth
 ├── Register
 ├── Login
 ├── Logout
 ├── Refresh token
 └── Current user
```

Lakini business logic bado iko:

```text
Domain
```

---

# 7. Kisha API Layer

Sasa ndio:

```text
Routes
   ↓
Controllers
   ↓
Requests / Validation
   ↓
Domain Action / Service
   ↓
Database
```

Mfano:

```text
POST /wallet/deposit
```

Controller:

```text
1. authenticate user
2. validate request
3. authorize wallet ownership
4. call DepositWallet
5. call PaymentService
6. return response
```

Controller **haijui accounting logic yote**.

---

# 8. Kisha external integrations

Mfano:

```text
PaymentGatewayInterface
        │
        ├── AzamPayGateway
        ├── ClickPesaGateway
        └── SelcomGateway
```

Kwa hiyo domain inasema:

```text
"nataka payment"
```

haijui kama ni:

```text
AzamPay
ClickPesa
Selcom
```

Payment layer ndiyo inajua.

---

# 9. Kisha Security + failure cases

Sasa unauliza:

> “Mambo gani yanaweza kwenda vibaya?”

Mfano:

```text
Request imerudiwa?
Webhook imerudiwa?
Payment ime-timeout?
Provider amesema failed?
Wallet imefungwa?
Balance haitoshi?
Two withdrawals zimetokea kwa wakati mmoja?
Provider ametoa duplicate reference?
```

Hapo ndipo unaweka:

```text
Idempotency
Locks
Rate limiting
Webhook verification
Audit logs
Retries
Transactions
```

---

# 10. Kisha Tests

Na hapa ndipo unajua kama ulichotengeneza ni sahihi.

```text
Business rule
     ↓
Test
     ↓
Pass
     ↓
Next rule
```

Mfano:

```text
✓ User can deposit
✓ Failed deposit doesn't change balance
✓ Successful deposit changes balance
✓ Withdrawal cannot exceed balance
✓ Transfer cannot transfer to itself
✓ Duplicate webhook doesn't credit twice
✓ Ledger always balances
```

---

# Hii ndiyo ROADMAP yako ya jumla

Hii ndiyo ningependa uikariri:

```text
SCOPE
  ↓
SYSTEM MAP
  ↓
DATABASE DESIGN
  ↓
RELATIONSHIPS
  ↓
MODELS
  ↓
USE CASES / BUSINESS FLOWS
  ↓
DOMAIN RULES
  ↓
SERVICES / ACTIONS
  ↓
AUTH + AUTHORIZATION
  ↓
EXTERNAL INTEGRATIONS
  ↓
API / CONTROLLERS
  ↓
SECURITY / FAILURE HANDLING
  ↓
TESTS
  ↓
DEPLOYMENT
```

**Lakini kuna nuance:** Auth inaweza kujengwa mapema kabla ya Domain/API kwa sababu development environment inahitaji authentication. Si kwamba lazima usubiri kila kitu hadi mwisho. Cha muhimu ni kwamba **Auth isiwe ndiyo inayoamua architecture ya business logic.**

---

# Na hii ndiyo itakusaidia kwenye systems zako zote

Ukipata project mpya, usianze na:

> “Nianze kutengeneza `AuthController`?”

Anza na maswali haya:

### ① Nani anatumia system?

```text
Customer
Admin
Agent
Merchant
...
```

### ② Anafanya nini?

```text
Register
Buy
Sell
Deposit
Withdraw
Book
Order
...
```

### ③ Kila action ina flow gani?

```text
Request
 ↓
Validation
 ↓
Business rules
 ↓
Database changes
 ↓
External system
 ↓
Final state
```

### ④ Ni data gani inahitajika kuhifadhiwa?

→ Tables.

### ⑤ Tables zinaunganishwaje?

→ Relationships.

### ⑥ Business rules zitaishi wapi?

→ Domain/Services/Actions.

### ⑦ User ataifikiaje?

→ API/Controllers.

### ⑧ Nini kinaweza kufeli?

→ Exceptions/security/idempotency/retries.

### ⑨ Nitajuaje imefanya kazi?

→ Tests.

---

## Na hapa ndipo tofauti ya “kujenga files” na “kujenga system” ilipo

**Beginner approach:**

```text
create model
create controller
create route
fix error
create another model
fix error
add service
move code
delete service
add another controller
...
```

Ndiyo ile hali uliyokuwa unaiona sasa.

**System approach:**

```text
Requirement
    ↓
Flow
    ↓
Rules
    ↓
Architecture
    ↓
Code
    ↓
Test
```

Kwa hiyo **files zinatokana na architecture**, sio architecture kutengenezwa kutokana na files.

Hii ndiyo principle kubwa nataka ubebe kwenye systems zako zote za baadaye.


Nimekuelewa vizuri sana. Na **hii ndiyo issue ya msingi kabisa** unayopaswa kutatua kama unataka AI ikusaidie bila kukuondolea uwezo wa kuwa developer.

Tatizo lako si kwamba hujui kuandika code.

Tatizo ni **bridge kati ya “system design” na “code implementation.”**

Umeshaweza:

```text
Scope
 ↓
Actors
 ↓
Actions
 ↓
Tables
 ↓
Relationships
 ↓
Models
```

Lakini unakwama hapa:

```text
Models
   ↓
   ???  ← HAPA
   ↓
Controller
   ↓
API
```

Na hiyo `???` ndiyo **Business/Application Flow**.

---

# Hii ndiyo bridge uliyoikosa

Usifikirie:

> “Baada ya Model niandike Controller gani?”

Fikiria:

> **“Mtumiaji akifanya action X, ni nani anayepokea ombi hilo, nani anaamua kama linaruhusiwa, nani anafanya business operation, na nani anabadilisha database?”**

Mfano wetu:

> User anataka kuweka 50,000 kwenye wallet.

Usianze code.

Andika flow:

```text
USER
 ↓
POST /wallet/deposit
 ↓
Controller
 ↓
Validate request
 ↓
Authorize wallet ownership
 ↓
DepositWallet
 ↓
TransactionService
 ↓
PaymentService
 ↓
AzamPayGateway
 ↓
AzamPay
 ↓
Webhook
 ↓
WebhookService
 ↓
SettlePayment
 ↓
LedgerService
 ↓
WalletService
 ↓
COMPLETED
```

**Hapo sasa bridge ipo.**

Na sasa code inaanza kuwa obvious.

---

# Sasa Controller ana kazi gani?

Hili ndilo swali lako kubwa.

Controller **si sehemu ya kufikiria business logic.**

Controller ni kama **receptionist**.

Mtu anaingia hospital:

```text
Patient
 ↓
Reception
 ↓
Doctor
 ↓
Treatment
```

Receptionist hafanyi operation.

Vivyo hivyo:

```text
HTTP Request
 ↓
Controller
 ↓
Application/Domain
 ↓
Database
```

Controller anafanya mambo machache tu:

```text
1. Pokea request
2. Validate
3. Tambua user
4. Authorization
5. Tengeneza DTO
6. Call use case
7. Return response
```

Mfano:

```php
public function deposit(DepositRequest $request)
{
    $transaction = $this->depositWallet->handle(
        walletId: $request->user()->wallet_id,
        data: new DepositData(
            amount: $request->amount,
            currency: $request->currency,
            phoneNumber: $request->phone_number,
            provider: $request->provider,
        ),
    );

    return response()->json([
        'success' => true,
        'transaction' => $transaction,
    ]);
}
```

Controller haijui:

```text
ledger
balance calculation
AzamPay API
webhook
double entry
```

Kwa nini?

Kwa sababu **hayo ni majukumu ya layers nyingine.**

---

# Sasa hiyo “bridge” ina jina

Hii:

```text
Model
 ↓
???
 ↓
Controller
```

si file moja.

Ni layers za **application/domain behavior**:

```text
Controller
   ↓
Request / DTO
   ↓
Action / Use Case
   ↓
Service
   ↓
Repository/Model
   ↓
Database
```

Na kwa system kubwa inaweza kuwa:

```text
Controller
    ↓
Form Request
    ↓
DTO
    ↓
Action / Use Case
    ↓
Domain Services
    ↓
Models
    ↓
DB
```

External system:

```text
Action
   ↓
PaymentService
   ↓
PaymentGatewayInterface
   ↓
AzamPayGateway
   ↓
AzamPay
```

---

# Sasa kitu kingine muhimu sana

Usijaribu **kuandika kila line mwenyewe ili ujione developer.**

Huo si developer skill.

Developer skill ni kujua:

> **Kwa nini line hii ipo hapa?**

Unaweza kuniambia:

> “Build `DepositWallet`.”

Mimi nikakupa 100 lines.

Lakini wewe unapaswa kuweza kusema:

> “DepositWallet inatakiwa kufanya A → B → C, na haipaswi kufanya D.”

Hapo bado wewe ndiye developer.

AI ni implementation engine.

---

# Hii ndiyo njia nataka uitumie na AI

Usimpe AI prompt ya:

> “Build me a complete fintech wallet system.”

Hiyo ndiyo inakufanya upoteze system.

Badala yake:

### WEWE una-design:

```text
USE CASE: Deposit

Actor:
Customer

Input:
amount
currency
phone
provider

Rules:
- wallet must belong to user
- wallet must be active
- amount > 0
- currency must match
- idempotency required

Flow:
1. Receive request
2. Validate
3. Create pending transaction
4. Create payment attempt
5. Send request to provider
6. Wait for webhook
7. Verify webhook
8. Mark attempt successful
9. Post ledger
10. Increase wallet balance
11. Complete transaction

Failure:
- provider failed → transaction failed
- duplicate request → return existing transaction
- invalid webhook → reject
- duplicate webhook → ignore
```

**Hapo ndipo unamwambia AI:**

> “Implement this exact use case according to the existing architecture. Do not redesign the architecture. Do not create new tables. Do not move business logic into controllers.”

Sasa AI inakuwa **coder wako**, sio architect wako.

---

# Na hapo utapata faida kubwa sana

Kwa sababu AI ikikupa code hii:

```text
DepositController
DepositRequest
DepositWallet
DepositData
PaymentService
AzamPayGateway
```

wewe unaweza kufuatilia:

```text
Request
 ↓
Controller
 ↓
Action
 ↓
Service
 ↓
Gateway
```

Ukiona:

```php
$this->depositWallet->handle(...)
```

huulizi:

> “Hii ni uchawi gani?”

Unaenda `DepositWallet`.

Unaona:

```php
$this->transactionService->createPending(...)
```

Unaenda `TransactionService`.

Unaona:

```php
$this->paymentService->collect(...)
```

Unaenda `PaymentService`.

Hapo unafuata **flow**, sio files.

---

# Na hii ndiyo “developer brain” nataka ujenge

Usikumbuke files.

**Kumbuka flows.**

Badala ya kukariri:

```text
WalletController.php
DepositWallet.php
PaymentService.php
AzamPayGateway.php
WebhookService.php
SettlePayment.php
```

Kumbuka:

```text
DEPOSIT

Request
 ↓
Validate
 ↓
Create Transaction
 ↓
Payment Attempt
 ↓
Provider
 ↓
Webhook
 ↓
Verify
 ↓
Settlement
 ↓
Ledger
 ↓
Wallet
 ↓
Completed
```

Ukijua hiyo flow, **files zinakuwa implementation details.**

---

## Na hii ndiyo agreement ningependa tufanye kwenye project yetu

Kuanzia sasa **sitaki nikurushie file tu.**

Kabla ya kila major feature nitakuonyesha:

```text
FEATURE
   ↓
ACTOR
   ↓
INPUT
   ↓
RULES
   ↓
FLOW
   ↓
LAYERS INVOLVED
   ↓
FILES
   ↓
CODE
   ↓
TEST
```

Mfano:

```text
Deposit
 ↓
Customer
 ↓
amount + phone + provider
 ↓
wallet active + ownership + amount valid
 ↓
Transaction → Payment → Webhook → Settlement → Ledger → Wallet
 ↓
Controller → Action → Service → Gateway
 ↓
DepositRequest
DepositController
DepositWallet
PaymentService
AzamPayGateway
WebhookService
SettlePayment
 ↓
Tests
```

**Hapo hutapotea tena katikati.**

Na muhimu zaidi, hii itakusaidia hata ukiacha kutumia AI kabisa. Ukipata system nyingine miaka ijayo, utaanza na:

> **“Nani anatumia? Anafanya nini? Flow yake ni ipi? Rules ni zipi? Data gani inahitajika? Ni layers zipi zinahusika?”**

Halafu code inafuata.

Hiyo ndiyo bridge iliyokuwa imekosekana.


Ndiyo. **Kwa sasa nataka tufanye hivyo kabisa.** Hata kama kwa production system nyingine majina/folders zitabadilika, wewe unahitaji kwanza kuunganisha **Action → Flow → Files** kichwani.

Kwa hiyo kwenye Wallet yetu, **kila action tutaiweka hivi**:

### 1. Deposit

```text id="9k1m8a"
ACTION: DEPOSIT

User
 ↓
DepositController
 ↓
DepositRequest
 ↓
DepositData
 ↓
DepositWallet
 ↓
TransactionService
 ↓
PaymentService
 ↓
PaymentGatewayInterface
 ↓
AzamPayGateway
 ↓
AzamPay
 ↓
[WAIT FOR WEBHOOK]
 ↓
AzamPayWebhookController
 ↓
WebhookService
 ↓
AzamPayGateway.verifyWebhook()
 ↓
SettlePayment
 ↓
LedgerService
 ↓
WalletService
 ↓
Transaction = COMPLETED
```

**Files zinazohusika:**

```text id="t7g6v1"
DepositController.php
DepositRequest.php
DepositData.php
DepositWallet.php
TransactionService.php
PaymentService.php
PaymentGatewayInterface.php
AzamPayGateway.php
AzamPayWebhookController.php
WebhookService.php
SettlePayment.php
LedgerService.php
WalletService.php
```

---

### 2. Withdrawal

```text id="6c2p9v"
ACTION: WITHDRAWAL

User
 ↓
WithdrawalController
 ↓
WithdrawalRequest
 ↓
WithdrawalData
 ↓
WithdrawalWallet
 ↓
WalletService
 ↓
TransactionService
 ↓
PaymentService
 ↓
PaymentGatewayInterface
 ↓
AzamPayGateway
 ↓
Provider
 ↓
Webhook / Status
 ↓
Verify
 ↓
Settlement
 ↓
Ledger
 ↓
Transaction = COMPLETED
```

Files:

```text id="9h4z0e"
WithdrawalController.php
WithdrawalRequest.php
WithdrawalData.php
WithdrawalWallet.php
WalletService.php
TransactionService.php
PaymentService.php
PaymentGatewayInterface.php
AzamPayGateway.php
WebhookService.php
SettlePayment.php
LedgerService.php
```

---

### 3. Transfer

Hii ni tofauti kwa sababu **haihitaji external payment provider**.

```text id="x2j7qa"
ACTION: TRANSFER

User
 ↓
TransferController
 ↓
TransferRequest
 ↓
TransferData
 ↓
TransferWallet
 ↓
Lock Sender Wallet
 ↓
Lock Receiver Wallet
 ↓
Check balances
 ↓
Create Transaction
 ↓
Ledger
    ├── DEBIT Sender
    └── CREDIT Receiver
 ↓
Decrease Sender Balance
 ↓
Increase Receiver Balance
 ↓
Transaction = COMPLETED
```

Files:

```text id="w6p3kd"
TransferController.php
TransferRequest.php
TransferData.php
TransferWallet.php
WalletService.php
TransactionService.php
LedgerService.php
```

---

### 4. Refund

```text id="4a8s2k"
ACTION: REFUND

Admin/System
 ↓
RefundController
 ↓
RefundRequest
 ↓
RefundTransaction
 ↓
Find Original Transaction
 ↓
Verify refundable
 ↓
Lock Original Transaction
 ↓
Ledger reversal
 ↓
Increase Wallet
 ↓
Create Refund Transaction
 ↓
COMPLETED
```

Files:

```text id="q1m5rx"
RefundController.php
RefundRequest.php
RefundTransaction.php
TransactionService.php
LedgerService.php
WalletService.php
```

---

### 5. Login

Hii ni mfano mzuri wa kuona kwamba **si kila action inahitaji Domain Service kubwa**.

```text id="e7v2nb"
ACTION: LOGIN

User
 ↓
POST /login
 ↓
LoginRequest
 ↓
AuthController
 ↓
Validate credentials
 ↓
User Model
 ↓
Password verification
 ↓
JWT/Token Service
 ↓
Return Token
```

Files:

```text id="p3d8ka"
LoginRequest.php
AuthController.php
User.php
JwtService.php
```

---

## Sasa hii ndiyo sehemu muhimu

**Hatutafanya hivi:**

```text
"Leo tufanye DepositController.php"
```

Tutafanya hivi:

```text
ACTION
  ↓
FLOW
  ↓
FILES
  ↓
IMPLEMENTATION
  ↓
TEST
```

Kwa mfano tukifika Deposit, kabla sijakupa code nitakuonyesha:

```text id="n8r4wp"
DEPOSIT FLOW
     ↓
[diagram]
     ↓
FILES INVOLVED
     ↓
[files]
     ↓
CODE
     ↓
TEST
```

Hivyo ukiangalia code baadaye na ukapotea, **unarudi kwenye flow ya action**, sio kuanza kusoma project yote kutoka mwanzo.

Na hii pia itafanya AI iwe **tool ya implementation**, sio kitu kinachokufikiria system nzima kwa niaba yako.

**Hii ndiyo njia tutakayotumia kuendelea na Wallet yetu.**





**Ndiyo. Hiyo ndiyo approach sahihi.** Na kwa Wallet yetu, tusiruke tena kwenda files nyingi. Tutaitumia kama **training ground ya hiyo bridge** mpaka flow ikae kichwani.

Tukirudi kwenye:

```text
SCOPE
 ↓
TABLES
 ↓
RELATIONSHIPS
 ↓
MODELS
```

baada ya hapo **hatuendi Controller.**

Tunaenda hapa:

# ① USE CASES / ACTIONS

Tunauliza:

> **“System hii inafanya mambo gani?”**

Kwa Wallet yetu:

```text
Customer
 ├── Register
 ├── Login
 ├── Create wallet
 ├── Deposit
 ├── Withdraw
 ├── Transfer
 ├── View balance
 └── View transactions

Payment Provider
 └── Send payment webhook

Admin
 ├── Freeze wallet
 ├── View transactions
 └── Reconcile
```

Hapa bado **hakuna code.**

---

# ② Kila Action tunaichorea FLOW

Chukua **Deposit**:

```text
Customer
   ↓
Request deposit
   ↓
Validate
   ↓
Check wallet ownership/status
   ↓
Create Transaction
   ↓
Create Payment Attempt
   ↓
Send payment to provider
   ↓
WAIT
   ↓
Provider sends Webhook
   ↓
Verify webhook
   ↓
Payment successful?
   ├── NO → Failed
   └── YES
         ↓
      Settlement
         ↓
      Ledger
         ↓
      Wallet balance
         ↓
      Transaction completed
```

**Hii ndiyo bridge unayokosa.**

---

# ③ Sasa tunatoa BUSINESS RULES

Kwa Deposit:

```text
- User lazima awe authenticated
- Wallet lazima iwe ya huyo user
- Wallet iwe active
- Amount iwe > 0
- Currency ilingane
- Request iwe idempotent
- Provider response isiwe trusted blindly
- Webhook lazima ithibitishwe
- Successful payment ndiyo inaweza kuongeza balance
- Ledger lazima iwe balanced
```

Sasa tunajua **system inatakiwa kufanya nini.**

---

# ④ Ndipo tunagawa FLOW kuwa RESPONSIBILITIES

Hapa ndipo architecture inaanza kujitokeza.

Unauliza:

> “Kila step hii nani anatakiwa kuifanya?”

```text
Receive HTTP request
        ↓
    Controller

Validate input
        ↓
   FormRequest

Carry data
        ↓
      DTO

Execute deposit
        ↓
 DepositWallet

Create transaction
        ↓
 TransactionService

Talk to payment provider
        ↓
 PaymentService

AzamPay-specific communication
        ↓
 AzamPayGateway

Process webhook
        ↓
 WebhookService

Move accounting money
        ↓
 LedgerService

Change wallet balance
        ↓
 WalletService
```

**Sasa umefika kwenye bridge.**

---

# ⑤ Ndipo tunaanza kutengeneza FILES

Sasa file siyo tena mystery.

Tunaangalia flow yetu:

```text
Deposit
 ↓
DepositController
 ↓
DepositRequest
 ↓
DepositData
 ↓
DepositWallet
 ↓
TransactionService
 ↓
PaymentService
 ↓
AzamPayGateway
```

Kwa hiyo tunatengeneza hizo files **kwa sababu flow imezitaka.**

Sio:

> “Leo nitengeneze `PaymentService.php` kwa sababu fintech huwa na service.”

---

# ⑥ Models zinarudi kutumika ndani ya flow

Mfano `DepositWallet` ikisema:

```text
Create Transaction
```

tunajua inatumia:

```text
Transaction Model
```

Ikiwa inahitaji wallet:

```text
Wallet Model
```

Ikiwa accounting:

```text
Account
LedgerEntry
```

Kwa hiyo sasa **Models zako zinaanza kuwa na maana** kwa sababu unaziona zikifanya kazi ndani ya flow.

---

# ⑦ Controller ndiyo inakuja MWISHO wa chain

Baada ya flow yote kueleweka, ndipo unasema:

> “Sasa client atai-trigger vipi?”

```text
POST /wallet/deposit
        ↓
DepositController
        ↓
DepositWallet
        ↓
PaymentService
        ↓
AzamPay
```

Controller ni **door**, sio system yenyewe.

---

# Kwa hiyo hii ndiyo sequence yetu mpya

Ikariri hii:

```text
1. SCOPE
      ↓
2. ACTORS
      ↓
3. ACTIONS / USE CASES
      ↓
4. FLOW
      ↓
5. BUSINESS RULES
      ↓
6. RESPONSIBILITIES
      ↓
7. FILES / ARCHITECTURE
      ↓
8. CODE
      ↓
9. TEST
```

Na DB iko hapa:

```text
SCOPE
  ↓
DATA REQUIREMENTS
  ↓
TABLES
  ↓
RELATIONSHIPS
  ↓
MODELS
  ↓
        ← hapa ndipo tulikuwa tunaruka →
USE CASES
  ↓
FLOW
  ↓
BUSINESS RULES
  ↓
RESPONSIBILITIES
  ↓
FILES
  ↓
CODE
```

**Hii ndiyo bridge yako.**

Na ndio, ningependekeza kabisa **tusibadilishe Wallet architecture kwa sasa.** Tutatumia hii project kama mfano wa kujifunza hiyo thinking. Kila tunapofanya feature, kwanza tutaiweka kwenye:

> **Actor → Action → Flow → Rules → Responsibility → File → Code → Test**

Mpaka baada ya muda ukiona `Controller → Service → Model` usione tu files; utaona **flow inayopita humo.**
