<?php

declare(strict_types=1);

namespace Capibr\Certidao;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;

/**
 * Validates the matrícula of Brazilian civil registry certificates (birth, marriage and
 * death), the nationwide 32-digit number of CNJ Provimento 63/2017, consolidated by
 * Provimento 149/2023.
 *
 * Layout (32 digits): CNS of the registry office (6), acervo (2), RCPN (2), year (4),
 * book type (1), book (5), sheet (3), term (7), D1 (1), D2 (1).
 *
 * Check digits use Mod-11 with a x10 step: each digit is (weighted sum x 10) % 11, where a
 * remainder of 10 gives 1. Not to be confused with the 20-digit judicial process number or
 * the real-estate CNM, which use Mod-97.
 *
 * Use it as an object (`(new Certidao($value))->validate()`, with allow and deny lists)
 * or through the static shortcuts, which mirror the TypeScript helpers:
 *
 * | PHP                           | TypeScript    |
 * | ----------------------------- | ------------- |
 * | `Certidao::validateValue($v)` | `validate(v)` |
 * | `Certidao::isValidValue($v)`  | `isValid(v)`  |
 * | `Certidao::formatValue($v)`   | `format(v)`   |
 * | `Certidao::stripValue($v)`    | `strip(v)`    |
 * | `Certidao::generate()`        | `generate()`  |
 *
 * @api
 */
final class Certidao extends AbstractValidatableDocument
{
    /** Book-type digit (position 15) to certificate kind. */
    private const BOOK_TYPES = [
        '1' => 'birth',      // Livro A
        '2' => 'marriage',   // Livro B
        '3' => 'marriage',   // Livro B-Auxiliar
        '4' => 'death',      // Livro C
        '5' => 'stillbirth', // Livro C-Auxiliar (natimorto)
        '7' => 'other',      // Livro E
    ];

    /** Validates $value and returns the rich result; meta->type holds the certificate kind. */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True when $value is a valid 32-digit matrícula, with or without separators. */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /** The matrícula has no canonical mask: returns the digits only, like stripValue(). */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Removes every character that is not a digit. */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /**
     * Generates a valid 32-digit matrícula: a random registry office code, acervo 01,
     * RCPN 55, a year from 1976 to 2025, one of the known book types, a random book, sheet
     * and term, then both check digits. For fixtures only: it does not point to a real record.
     *
     * @return string A number that always passes {@see validate()}.
     */
    public static function generate(): string
    {
        $bookTypes = array_keys(self::BOOK_TYPES);
        $base = Random::randomDigits(6)
            . '01'
            . '55'
            . Random::randomInt(1976, 2025)
            . $bookTypes[Random::randomInt(0, count($bookTypes) - 1)]
            . Random::randomDigits(5)
            . Random::randomDigits(3)
            . Random::randomDigits(7);
        $d1 = self::checkDigit($base, 31);
        $d2 = self::checkDigit($base . $d1, 32);

        return $base . $d1 . $d2;
    }

    protected function documentName(): string
    {
        return 'certidao';
    }

    protected function doValidate(): ?ReasonCode
    {
        $digits = $this->sanitize($this->raw());

        // A matrícula has exactly 32 digits.
        if (strlen($digits) !== 32) {
            return ReasonCode::WrongLength;
        }

        $d1 = self::checkDigit(substr($digits, 0, 30), 31);
        $d2 = self::checkDigit(substr($digits, 0, 31), 32);

        if ($digits[30] !== (string) $d1 || $digits[31] !== (string) $d2) {
            return ReasonCode::BadCheckDigit;
        }

        return null;
    }

    /** Certificate kind from the book-type digit (position 15); null for an unmapped digit. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(type: self::BOOK_TYPES[$normalized[14]] ?? null);
    }

    /**
     * Mod-11 x10 check digit: weighted sum of $digits with descending weights from
     * $startWeight down to 2, then (sum x 10) % 11; a remainder of 10 gives 1.
     */
    private static function checkDigit(string $digits, int $startWeight): int
    {
        $sum = 0;
        foreach (str_split($digits) as $i => $digit) {
            $sum += intval($digit) * ($startWeight - $i);
        }
        $dv = ($sum * 10) % 11;

        return $dv === 10 ? 1 : $dv;
    }
}
