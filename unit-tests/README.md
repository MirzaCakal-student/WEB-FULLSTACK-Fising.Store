# Unit tests: Fishing Store backend

PHPUnit unit tests for the business logic of the PHP backend (`BACKEND/rest/SERVICES`).
The tests live in this separate folder, so the deployed backend and its `vendor/` folder are not changed.

## What is tested

| Test class | Code under test | Tests | Technique |
|---|---|---|---|
| `ValidationHelperTest` | `ValidationHelper` (email, username, password, price, stock, phone, product name, required field, address, ZIP, sanitizers) | 46 | equivalence partitioning + boundary values, data providers |
| `CartItemServiceTest` | `CartItemService::add_to_cart` | 7 | DAO mocks (no database) |
| `OrderServiceTest` | `OrderService::create_order_from_cart`, `get_order_by_id` | 5 | DAO mocks |
| `AuthServiceTest` | `AuthService::login`, `register` | 7 | DAO mock, JWT decoded and checked |

**No database is used.** Each service is created without its constructor (which would open a MySQL connection),
and its DAO objects are replaced by PHPUnit mocks (see `tests/bootstrap.php`).

### Known defects (group `known-defect`)
Five extra tests describe the **expected** behaviour where the code is wrong today. They are excluded from the
normal run so the suite stays green, and they fail on purpose when run with `composer test:defects`:

| Test | What happens today |
|---|---|
| `CartItemServiceTest::testQuantityAboveStockIsRejected` | `add_to_cart` ignores `stock_quantity`: 5 pieces can be added when only 2 are in stock |
| `OrderServiceTest::testOrderTotalIncludesShippingShownAtCheckout` | checkout shows subtotal + 5.00 EUR shipping, but the saved `total_amount` has no shipping (26.00 instead of 31.00) |
| `AuthServiceTest::testClientCannotRegisterItselfAsAdmin` | a `"role": "admin"` field in the register request is saved as is |
| `AuthServiceTest::testJwtSecretIsAtLeast256Bits` | the HS256 secret is 30 bytes; RFC 7518 requires at least 32 |
| `ValidationHelperTest::testUsernameWithLocalLetterIsAccepted` | `Kovač` is rejected because only `a-z`/`A-Z` are allowed |

## Requirements
- PHP 8.2+ (tested with PHP 8.4.28, Windows, non-thread-safe build)
- Composer 2
- For coverage only: Xdebug 3 (`xdebug.mode=coverage`) or PCOV

## How to run

```bash
cd unit-tests
composer install
composer test            # 65 tests, all must pass
composer test:defects    # 5 known-defect tests, expected to FAIL
composer coverage        # text summary + HTML report in unit-tests/coverage/index.html
```

## Results (09.12.2026)
- `composer test`: **OK (65 tests, 100 assertions)**, see `evidence/run-unit.txt`
- `composer test:defects`: 5 of 5 fail as expected, see `evidence/run-known-defects.txt`
- `composer coverage` (Xdebug 3.5.3), see `evidence/coverage.txt`:

| Class | Lines | Methods |
|---|---|---|
| ValidationHelper | 98.67 % (74/75) | 11/12 |
| AuthService | 91.49 % (43/47) | 1/3 |
| OrderService | 69.70 % (23/33) | 2/6 |
| CartItemService | 64.00 % (16/25) | 1/7 |
| **Total** | **86.67 % (156/180)** | 15/28 |

The methods that are not covered are the constructors (they open the database connection) and the simple
pass-through CRUD methods (`get_all`, `update`, `delete`), which contain no logic of their own.

## Note on firebase/php-jwt
The tests use `firebase/php-jwt` 6.11, the version the backend declares in `BACKEND/composer.json`.
Composer blocks 6.x because of advisory PKSA-y2cr-5h3j-g3ys (weak HMAC keys are accepted), so this
test project ignores that advisory in `composer.json`. With php-jwt 7 the login code throws
`Provided key is too short`, which is the same problem as the known defect `testJwtSecretIsAtLeast256Bits`.
