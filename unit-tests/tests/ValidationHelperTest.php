<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ValidationHelper (pure static functions, no database).
 * Test values come from equivalence partitioning and boundary value analysis
 * on the limits written in the code (min lengths, price range, digit count).
 */
final class ValidationHelperTest extends TestCase
{
    // ---------- email ----------

    public function testValidEmailIsTrimmedAndLowercased(): void
    {
        $this->assertSame('ana@example.com', ValidationHelper::validateEmail('  Ana@Example.COM '));
    }

    public static function invalidEmails(): array
    {
        return [
            'empty string'   => ['', 'Email is required.'],
            'missing @'      => ['ana.example.com', 'Invalid email format.'],
            'missing domain' => ['ana@', 'Invalid email format.'],
        ];
    }

    #[DataProvider('invalidEmails')]
    public function testInvalidEmailIsRejected(string $email, string $message): void
    {
        $this->expectExceptionMessage($message);
        ValidationHelper::validateEmail($email);
    }

    // ---------- username (min 3, letters and spaces only) ----------

    public static function validUsernames(): array
    {
        return [
            'exactly 3 letters (lower boundary)' => ['Ana', 'Ana'],
            'two words with a space'             => ['John Doe', 'John Doe'],
            'HTML tags are stripped'             => ['<b>Mirza</b>', 'Mirza'],
        ];
    }

    #[DataProvider('validUsernames')]
    public function testValidUsernameIsAccepted(string $input, string $expected): void
    {
        $this->assertSame($expected, ValidationHelper::validateUsername($input));
    }

    public static function invalidUsernames(): array
    {
        return [
            'empty'                         => ['', 'Username is required.'],
            '2 letters (just below minimum)' => ['Al', 'Username must be at least 3 characters.'],
            'contains a digit'               => ['john1', 'Username should contain only letters and spaces.'],
            'contains an underscore'         => ['john_doe', 'Username should contain only letters and spaces.'],
        ];
    }

    #[DataProvider('invalidUsernames')]
    public function testInvalidUsernameIsRejected(string $input, string $message): void
    {
        $this->expectExceptionMessage($message);
        ValidationHelper::validateUsername($input);
    }

    #[Group('known-defect')]
    public function testUsernameWithLocalLetterIsAccepted(): void
    {
        // Real Bosnian surname. The regex allows only a-z/A-Z, so it is rejected.
        $this->assertSame('Kovač', ValidationHelper::validateUsername('Kovač'));
    }

    // ---------- password (min 6, upper + lower + digit) ----------

    public function testPasswordWithSixCharactersAndAllClassesIsAccepted(): void
    {
        $this->assertSame('Abcde1', ValidationHelper::validatePassword('Abcde1'));
    }

    public static function weakPasswords(): array
    {
        return [
            'empty'                 => ['', 'Password is required.'],
            '5 characters'          => ['Abcd1', 'Password must be at least 6 characters.'],
            'no uppercase letter'   => ['abcdef1', 'Password must contain at least one uppercase letter.'],
            'no lowercase letter'   => ['ABCDEF1', 'Password must contain at least one lowercase letter.'],
            'no digit'              => ['Abcdefg', 'Password must contain at least one number.'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function testWeakPasswordIsRejected(string $password, string $message): void
    {
        $this->expectExceptionMessage($message);
        ValidationHelper::validatePassword($password);
    }

    // ---------- price (0 .. 999999) ----------

    public static function validPrices(): array
    {
        return [
            'zero (lower boundary)'    => [0, 0.0],
            'upper boundary 999999'    => [999999, 999999.0],
            'numeric string'           => ['12.50', 12.5],
        ];
    }

    #[DataProvider('validPrices')]
    public function testValidPriceIsReturnedAsFloat(mixed $input, float $expected): void
    {
        $this->assertSame($expected, ValidationHelper::validatePrice($input));
    }

    public static function invalidPrices(): array
    {
        return [
            'null'                   => [null, 'Price is required.'],
            'just below zero'        => [-0.01, 'Price cannot be negative.'],
            'just above upper limit' => [999999.01, 'Price is too high.'],
        ];
    }

    #[DataProvider('invalidPrices')]
    public function testInvalidPriceIsRejected(mixed $input, string $message): void
    {
        $this->expectExceptionMessage($message);
        ValidationHelper::validatePrice($input);
    }

    // ---------- stock (>= 0, missing means 0) ----------

    public static function validStock(): array
    {
        return [
            'missing value defaults to 0' => [null, 0],
            'zero (boundary)'             => [0, 0],
            'numeric string'              => ['5', 5],
        ];
    }

    #[DataProvider('validStock')]
    public function testValidStockIsReturnedAsInt(mixed $input, int $expected): void
    {
        $this->assertSame($expected, ValidationHelper::validateStock($input));
    }

    public function testNegativeStockIsRejected(): void
    {
        $this->expectExceptionMessage('Stock quantity cannot be negative.');
        ValidationHelper::validateStock(-1);
    }

    // ---------- phone (allowed characters, at least 8 digits) ----------

    public static function validPhones(): array
    {
        return [
            'exactly 8 digits (boundary)'      => ['12345678'],
            'international format with signs'  => ['+387 (61) 123-456'],
        ];
    }

    #[DataProvider('validPhones')]
    public function testValidPhoneIsAccepted(string $phone): void
    {
        $this->assertSame($phone, ValidationHelper::validatePhone($phone));
    }

    public static function invalidPhones(): array
    {
        return [
            'empty'            => ['', 'Phone number is required.'],
            '7 digits'         => ['1234567', 'Phone number must have at least 8 digits.'],
            'contains letters' => ['061abc123', 'Invalid phone number format.'],
        ];
    }

    #[DataProvider('invalidPhones')]
    public function testInvalidPhoneIsRejected(string $phone, string $message): void
    {
        $this->expectExceptionMessage($message);
        ValidationHelper::validatePhone($phone);
    }

    // ---------- product name (min 3 after sanitizing) ----------

    public function testProductNameWithThreeCharactersIsAccepted(): void
    {
        $this->assertSame('Rod', ValidationHelper::validateProductName('Rod'));
    }

    public function testProductNameShorterThanThreeAfterStrippingTagsIsRejected(): void
    {
        $this->expectExceptionMessage('Product name must be at least 3 characters.');
        ValidationHelper::validateProductName('<i>Ro</i>');
    }

    // ---------- required field ----------

    public function testRequiredFieldAcceptsZeroAndTrimsText(): void
    {
        $this->assertSame('0', ValidationHelper::validateRequired('0', 'Quantity'));
        $this->assertSame('Sarajevo', ValidationHelper::validateRequired('  Sarajevo ', 'City'));
    }

    public function testRequiredFieldRejectsEmptyStringWithFieldName(): void
    {
        $this->expectExceptionMessage('City is required.');
        ValidationHelper::validateRequired('', 'City');
    }

    // ---------- address (optional, but min 5 if given) ----------

    public function testAddressBoundaries(): void
    {
        $this->assertSame('', ValidationHelper::sanitizeAddress(''));
        $this->assertSame('Ul. 1', ValidationHelper::sanitizeAddress('Ul. 1'));
    }

    public function testAddressWithFourCharactersIsRejected(): void
    {
        $this->expectExceptionMessage('Address must be at least 5 characters.');
        ValidationHelper::sanitizeAddress('Ul 1');
    }

    // ---------- ZIP code ----------

    public static function validZips(): array
    {
        return [
            'Bosnian 5-digit ZIP'            => ['71000', '71000'],
            'lowercase is converted (3 chars)' => ['ab1', 'AB1'],
            'UK style with space'            => ['sw1a 1aa', 'SW1A 1AA'],
        ];
    }

    #[DataProvider('validZips')]
    public function testValidZipIsUppercased(string $input, string $expected): void
    {
        $this->assertSame($expected, ValidationHelper::validateZipCode($input));
    }

    public static function invalidZips(): array
    {
        return [
            'empty'               => ['', 'ZIP/Postal code is required.'],
            '2 characters'        => ['12', 'Invalid ZIP/Postal code format.'],
            'forbidden character' => ['71#00', 'Invalid ZIP/Postal code format.'],
        ];
    }

    #[DataProvider('invalidZips')]
    public function testInvalidZipIsRejected(string $input, string $message): void
    {
        $this->expectExceptionMessage($message);
        ValidationHelper::validateZipCode($input);
    }

    // ---------- sanitizers ----------

    public function testSanitizeStringRemovesTagsAndEncodesQuotes(): void
    {
        $this->assertSame('alert(1)', ValidationHelper::sanitizeString('<script>alert(1)</script>'));
        $this->assertSame('O&#039;Neil &amp; &quot;Son&quot;', ValidationHelper::sanitizeString('O\'Neil & "Son"'));
    }

    public function testSanitizeEmailTrimsAndLowercases(): void
    {
        $this->assertSame('a@b.com', ValidationHelper::sanitizeEmail(' A@B.COM '));
        $this->assertSame('', ValidationHelper::sanitizeEmail(''));
    }
}
