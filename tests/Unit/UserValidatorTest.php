<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the user rules. No database is needed: the validator is pure.
 */
final class UserValidatorTest extends TestCase
{
    public static function validNames(): array
    {
        return [
            'shortest allowed (2)'  => ['Al'],
            'longest allowed (100)' => [str_repeat('a', 100)],
            'Bangla name'           => ['সাদিয়া রহমান'],
            'spaces are collapsed'  => ['  Borsha    Sarkar  '],
        ];
    }

    #[DataProvider('validNames')]
    public function testAcceptsValidNames(string $name): void
    {
        $this->assertSame([], UserValidator::name($name));
    }

    public static function invalidNames(): array
    {
        return [
            'empty'             => [''],
            'only spaces'       => ['     '],
            'one character'     => ['A'],
            'too long (101)'    => [str_repeat('a', 101)],
        ];
    }

    #[DataProvider('invalidNames')]
    public function testRejectsInvalidNames(string $name): void
    {
        $this->assertArrayHasKey('name', UserValidator::name($name));
    }

    public function testNameLengthCountsCharactersNotBytes(): void
    {
        // 100 Bangla characters are 300 bytes; the rule is about characters.
        $this->assertSame([], UserValidator::name(str_repeat('অ', 100)));
    }

    public function testEmailIsTrimmedAndLowerCased(): void
    {
        $this->assertSame('student@uni.edu', UserValidator::normaliseEmail('  Student@UNI.edu '));
    }

    public static function emails(): array
    {
        return [
            'normal'           => ['student@uni.edu', true],
            'upper case'       => ['STUDENT@UNI.EDU', true],
            'missing @'        => ['student.uni.edu', false],
            'missing domain'   => ['student@', false],
            'spaces inside'    => ['stu dent@uni.edu', false],
            'empty'            => ['', false],
            'too long (151)'   => [str_repeat('a', 141) . '@uni.edu.b', false],
        ];
    }

    #[DataProvider('emails')]
    public function testValidatesEmails(string $email, bool $valid): void
    {
        $errors = UserValidator::email($email);
        $valid ? $this->assertSame([], $errors) : $this->assertArrayHasKey('email', $errors);
    }

    public static function passwords(): array
    {
        return [
            '7 characters (too short)' => [str_repeat('x', 7), false],
            '8 characters (minimum)'   => [str_repeat('x', 8), true],
            '72 characters (maximum)'  => [str_repeat('x', 72), true],
            '73 characters (too long)' => [str_repeat('x', 73), false],
            'empty'                    => ['', false],
        ];
    }

    #[DataProvider('passwords')]
    public function testPasswordLengthBoundaries(string $password, bool $valid): void
    {
        $errors = UserValidator::password($password);
        $valid ? $this->assertSame([], $errors) : $this->assertArrayHasKey('password', $errors);
    }

    public function testPasswordErrorUsesTheGivenFieldName(): void
    {
        $this->assertArrayHasKey('new_password', UserValidator::password('short', 'new_password'));
    }

    public function testRegistrationReportsEveryInvalidFieldAtOnce(): void
    {
        $errors = UserValidator::registration('A', 'not-an-email', 'short');
        $this->assertSame(['name', 'email', 'password'], array_keys($errors));
    }

    public function testRegistrationWithValidDataHasNoErrors(): void
    {
        $this->assertSame([], UserValidator::registration('Borsha', 'borsha@uni.edu', 'a-good-password'));
    }
}
