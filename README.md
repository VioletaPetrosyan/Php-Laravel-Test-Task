# Crypto Balance Module

A user crypto-balance accounting module built on Laravel 12. Allows safe crediting and debiting of funds with risk assessment, blockchain asynchronicity handling, and full operation auditing.

## Architecture

```
app/
├── DTOs/                        # Data Transfer Objects
│   ├── DepositDTO.php
│   ├── WithdrawalDTO.php
│   └── TransactionResultDTO.php
├── Enums/                       # Typed enumerations
│   ├── CryptoCurrency.php       # BTC, ETH, USDT, USDC
│   ├── TransactionType.php      # deposit, withdrawal, payment, fee, refund
│   ├── TransactionStatus.php    # pending, confirming, completed, failed, cancelled
│   └── RiskLevel.php            # low, medium, high, critical
├── Exceptions/
│   └── CryptoBalanceException.php
├── Models/
│   ├── Wallet.php               # Wallet (balance + held_balance)
│   ├── Transaction.php          # Transaction record
│   ├── RiskHold.php             # Risk-based fund hold
│   └── AuditLog.php             # Audit log
├── Services/
│   ├── CryptoBalanceService.php     # Core business logic
│   └── RiskAssessmentService.php    # Risk assessment engine
└── Http/
    ├── Controllers/Api/
    │   ├── WalletController.php
    │   ├── TransactionController.php
    │   └── RiskHoldController.php
    └── Requests/
        ├── DepositRequest.php
        ├── WithdrawalRequest.php
        └── ConfirmDepositRequest.php
```

## Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

## Running Tests

```bash
php artisan test --filter=CryptoBalance
```

## API Endpoints

All endpoints are available under the `/api/v1` prefix.

### Wallets

| Method | URL | Description |
|--------|-----|-------------|
| GET | `/wallets/{userId}/balances` | Get balances for all currencies |
| GET | `/wallets/{userId}/{currency}` | Get balance for a specific currency |

### Transactions

| Method | URL | Description |
|--------|-----|-------------|
| POST | `/transactions/deposit` | Credit funds (deposit) |
| POST | `/transactions/deposit/{id}/confirm` | Confirm deposit (update confirmations) |
| POST | `/transactions/withdraw` | Debit funds (withdrawal) |
| POST | `/transactions/{id}/cancel` | Cancel a transaction |
| GET | `/transactions/{userId}/history` | Get transaction history |

### Risk Management

| Method | URL | Description |
|--------|-----|-------------|
| GET | `/risk-holds` | List active holds |
| POST | `/risk-holds/{id}/release` | Manually release a hold |
| POST | `/risk-holds/release-expired` | Auto-release expired holds |

## Request Examples

### Deposit (Credit)

```bash
curl -X POST http://localhost/api/v1/transactions/deposit \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": 1,
    "currency": "BTC",
    "amount": "0.5",
    "tx_hash": "abc123def456...",
    "from_address": "1A1zP1eP5QGefi2DMPTfTL5SLmv7DivfNa",
    "confirmations": 3
  }'
```

### Withdrawal (Debit)

```bash
curl -X POST http://localhost/api/v1/transactions/withdraw \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": 1,
    "currency": "BTC",
    "amount": "0.1",
    "to_address": "3J98t1WpEZ73CNmQviecrnyiWrnqRhWNLy"
  }'
```

## Balance Model

Each wallet has two balance fields:

- **balance** — total balance (available + held)
- **held_balance** — frozen funds (risk-based holds)
- **available_balance** (computed) = balance - held_balance

Withdrawals are checked against `available_balance`, preventing the spending of held funds.

## Risk System

### Risk Levels

| Level | Required Confirmations | Hold Duration |
|-------|----------------------|---------------|
| Low | 1 | 0 min |
| Medium | 3 | 30 min |
| High | 6 | 2 hours |
| Critical | 12 | 24 hours |

### Assessment Factors

**For deposits:**
- Transaction amount (per-currency thresholds)
- Transaction frequency in the last hour
- Blockchain confirmation count

**For withdrawals:**
- Transaction amount
- Transaction frequency
- Whether the recipient address is new
- Daily withdrawal volume relative to balance

## Security

- **Pessimistic locking** (`lockForUpdate`) — prevents race conditions on concurrent operations
- **Database transactions** — atomicity of all balance changes
- **Duplicate detection** — by tx_hash to prevent double crediting
- **Audit log** — complete log of all operations
- **Decimal arithmetic** (`bcmath`) — precise calculations without floating-point loss
- **Risk holds** — automatic fund freezing on high-risk transactions

## Artisan Command

```bash
# Automatically release expired risk holds (for cron scheduling)
php artisan crypto:release-expired-holds
```

Recommended addition to `routes/console.php`:

```php
Schedule::command('crypto:release-expired-holds')->everyFiveMinutes();
```
