<?php

declare(strict_types=1);

namespace Capibr\Certidao;

use Capibr\Core\Contracts\AbstractValidatableDocument;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Contracts\ValidationResult;
use Capibr\Core\Support\Random;

/**
 * Valida a matrícula das certidões do registro civil (nascimento, casamento e óbito),
 * o número nacional de 32 dígitos do Provimento CNJ 63/2017, consolidado pelo
 * Provimento 149/2023.
 *
 * Layout (32 dígitos): CNS do cartório (6), acervo (2), RCPN (2), ano (4), tipo do
 * livro (1), livro (5), folha (3), termo (7), D1 (1), D2 (1).
 *
 * Os dígitos verificadores usam módulo 11 com um passo x10: cada dígito é
 * (soma ponderada x 10) % 11, em que resto 10 dá 1. Não confundir com o número de
 * processo judicial de 20 dígitos nem com o CNM dos imóveis, que usam módulo 97.
 *
 * Use como objeto (`(new Certidao($value))->validate()`, com listas de permissão e de bloqueio)
 * ou pelos atalhos estáticos, que espelham os auxiliares do TypeScript:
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
    /** Dígito do tipo de livro (posição 15) para o tipo de certidão. */
    private const BOOK_TYPES = [
        '1' => 'birth',      // Livro A
        '2' => 'marriage',   // Livro B
        '3' => 'marriage',   // Livro B-Auxiliar
        '4' => 'death',      // Livro C
        '5' => 'stillbirth', // Livro C-Auxiliar (natimorto)
        '7' => 'other',      // Livro E
    ];

    /** Valida $value e devolve o resultado completo; meta->type traz o tipo de certidão. */
    public static function validateValue(string $value): ValidationResult
    {
        return (new self($value))->validate();
    }

    /** True quando $value é uma matrícula válida de 32 dígitos, com ou sem separadores. */
    public static function isValidValue(string $value): bool
    {
        return (new self($value))->isValid();
    }

    /** A matrícula não tem máscara canônica: devolve só os dígitos, como stripValue(). */
    public static function formatValue(string $value): string
    {
        return (new self($value))->format();
    }

    /** Remove todo caractere que não é dígito. */
    public static function stripValue(string $value): string
    {
        return (new self($value))->strip();
    }

    /**
     * Gera uma matrícula válida de 32 dígitos: um código de cartório sorteado, acervo 01,
     * RCPN 55, um ano de 1976 até o ano corrente (pelo relógio, em UTC), um dos tipos de
     * livro conhecidos, livro, folha e termo sorteados e, por fim, os dois dígitos
     * verificadores. Só para dados de teste: não aponta para um registro real.
     *
     * @return string Um número que sempre passa em {@see validate()}.
     */
    public static function generate(): string
    {
        $bookTypes = array_keys(self::BOOK_TYPES);
        $base = Random::randomDigits(6)
            . '01'
            . '55'
            . Random::randomInt(1976, (int) gmdate('Y'))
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

    /** Tipo de certidão pelo dígito do tipo de livro (posição 15); null para um dígito sem tipo. */
    protected function extractMeta(string $normalized): DocumentMeta
    {
        return new DocumentMeta(type: self::BOOK_TYPES[$normalized[14]] ?? null);
    }

    /**
     * Dígito verificador de módulo 11 com passo x10: soma ponderada de $digits com pesos
     * decrescentes de $startWeight até 2, depois (soma x 10) % 11; resto 10 dá 1.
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
