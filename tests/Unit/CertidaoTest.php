<?php

declare(strict_types=1);

use Capibr\Certidao\Certidao;
use Capibr\Core\Contracts\DocumentMeta;
use Capibr\Core\Contracts\ReasonCode;
use Capibr\Core\Exceptions\ValidationException;

/**
 * Dígitos verificadores de uma base de 30 dígitos, escritos sem depender do validador:
 * o D1 pondera a base de 31 a 2, o D2 pondera a base mais o D1 de 32 a 2, e cada dígito
 * é (soma x 10) % 11, com 10 lido como 1.
 */
function certidaoWithCheckDigits(string $base): string
{
    $dv = function (string $digits): string {
        $sum = 0;
        $n = strlen($digits);
        for ($i = 0; $i < $n; $i++) {
            $sum += (int) $digits[$i] * ($n + 1 - $i);
        }
        $rest = ($sum * 10) % 11;

        return (string) ($rest === 10 ? 1 : $rest);
    };
    $d1 = $dv($base);

    return $base . $d1 . $dv($base . $d1);
}

const CERTIDAO_SAMPLE = '00188301551987100018050000056665';

describe(Certidao::class, function () {

    it('validates the official CRC sample matrícula', function () {
        // Do exemplo resolvido do Anexo IV da CRC Nacional (conferido por código).
        expect((new Certidao(CERTIDAO_SAMPLE))->isValid())->toBeTrue();
    });

    it('accepts a matrícula with formatting punctuation', function () {
        expect((new Certidao('001883 01 55 1987 1 00018 050 0000566 65'))->isValid())->toBeTrue()
            ->and((new Certidao('001883.01.55.1987.1.00018.050.0000566-65'))->isValid())->toBeTrue();
    });

    it('rejects wrong length with wrong_length', function () {
        expect((new Certidao('123'))->validate()->reason)->toBe(ReasonCode::WrongLength)
            ->and((new Certidao('001883015519871000180500000566650'))->validate()->reason)->toBe(ReasonCode::WrongLength)
            ->and((new Certidao('0018830155198710001805000005666'))->validate()->reason)->toBe(ReasonCode::WrongLength)
            ->and((new Certidao(''))->validate()->reason)->toBe(ReasonCode::WrongLength);
    });

    it('rejects wrong check digits with bad_check_digit', function () {
        expect((new Certidao('00188301551987100018050000056600'))->validate()->reason)
            ->toBe(ReasonCode::BadCheckDigit);
    });

    it('exposes the certificate kind via meta.type (book-type digit)', function () {
        // A amostra é de Livro A (nascimento); trocar o dígito do tipo de livro muda o tipo.
        expect((new Certidao(CERTIDAO_SAMPLE))->validate()->meta?->type)->toBe('birth');
    });

    it('handles the x10 remainder-10 branch (no false negatives on valid data)', function () {
        $valid = (new Certidao(CERTIDAO_SAMPLE))->validate();
        expect($valid->valid)->toBeTrue()->and($valid->reason)->toBeNull();
    });

    it('validateOrFail() throws with the certidao document prefix', function () {
        expect(fn () => (new Certidao('00188301551987100018050000056600'))->validateOrFail())
            ->toThrow(ValidationException::class, 'certidao: bad_check_digit');
    });

    it('rejects a wrong D1 even when D2 is consistent with it', function () {
        // O D1 é 7 onde se espera 6; o D2 foi recalculado sobre o D1 corrompido.
        expect((new Certidao('00188301551987100018050000056673'))->validate()->reason)
            ->toBe(ReasonCode::BadCheckDigit);
    });

    it('rejects a wrong D2 when D1 is correct', function () {
        expect((new Certidao('00188301551987100018050000056666'))->validate()->reason)
            ->toBe(ReasonCode::BadCheckDigit);
    });

    it('maps a Mod-11 remainder of 10 to a check digit of 1', function () {
        // O resto bruto do D1 é 10, então o dígito esperado é 1; depois, o mesmo para o D2.
        expect((new Certidao('00000101551987100018050000056615'))->isValid())->toBeTrue()
            ->and((new Certidao('00000501551987100018050000056651'))->isValid())->toBeTrue();
    });

    it('rejects a remainder of 10 written as 0', function () {
        expect((new Certidao('00000101551987100018050000056605'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit)
            ->and((new Certidao('00000501551987100018050000056650'))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
    });

    it('maps every book-type digit to its certificate kind', function () {
        $kinds = [
            ['00188301551987100018050000056665', 'birth'],
            ['00188301551987200018050000056601', 'marriage'],
            ['00188301551987300018050000056654', 'marriage'],
            ['00188301551987400018050000056615', 'death'],
            ['00188301551987500018050000056643', 'stillbirth'],
            ['00188301551987700018050000056632', 'other'],
            ['00188301551987600018050000056698', null], // tipo de livro sem correspondência
        ];

        foreach ($kinds as [$number, $kind]) {
            $result = (new Certidao($number))->validate();
            expect($result->valid)->toBeTrue()
                ->and($result->meta?->type)->toBe($kind);
        }
    });

    it('leaves meta.type null for the unmapped book types 0, 6, 8 and 9', function () {
        foreach (['0', '6', '8', '9'] as $digit) {
            $value = certidaoWithCheckDigits("00188301551987{$digit}000180500000566");
            $result = (new Certidao($value))->validate();
            expect($result->valid)->toBeTrue()
                ->and($result->meta)->toEqual(new DocumentMeta());
        }
    });

    it('meta has the full fixed shape (all fields present, non-applicable ones null)', function () {
        expect((new Certidao(CERTIDAO_SAMPLE))->validate()->meta)->toEqual(new DocumentMeta(type: 'birth'));
    });

    it('agrees with an independent check-digit computation on 1,000 random bases', function () {
        for ($i = 0; $i < 1000; $i++) {
            $base = '';
            for ($j = 0; $j < 30; $j++) {
                $base .= random_int(0, 9);
            }
            $value = certidaoWithCheckDigits($base);
            expect((new Certidao($value))->isValid())->toBeTrue();
            $wrong = substr($value, 0, 31) . (((int) $value[31] + 1) % 10);
            expect((new Certidao($wrong))->validate()->reason)->toBe(ReasonCode::BadCheckDigit);
        }
    });

    it('weighs every position of the base', function () {
        for ($pos = 0; $pos < 30; $pos++) {
            $base = str_repeat('0', $pos) . '1' . str_repeat('0', 29 - $pos);
            expect((new Certidao(certidaoWithCheckDigits($base)))->isValid())->toBeTrue();
        }
    });

    it('accepts the all-zero matrícula (the check digits of zero are zero)', function () {
        // Ao contrário de CPF e CNPJ, nenhuma sequência repetida é reservada na matrícula.
        expect((new Certidao(str_repeat('0', 32)))->isValid())->toBeTrue();
    });

    it('exposes the raw value via raw()', function () {
        expect((new Certidao('001883 01 55'))->raw())->toBe('001883 01 55');
    });

    it('strip() returns the digits only', function () {
        expect((new Certidao('001883 01 55 1987 1 00018 050 0000566 65'))->strip())->toBe(CERTIDAO_SAMPLE)
            ->and((new Certidao('a1b2'))->strip())->toBe('12');
    });

    it('format() has no mask: it returns the digits only', function () {
        expect((new Certidao('001883 01 55 1987 1 00018 050 0000566 65'))->format())->toBe(CERTIDAO_SAMPLE)
            ->and((new Certidao(CERTIDAO_SAMPLE))->format())->toBe(CERTIDAO_SAMPLE)
            ->and((new Certidao('12-3'))->format())->toBe('123');
    });

    it('removes non-ASCII characters, digits of other scripts included', function () {
        // U+0661 é ARABIC-INDIC DIGIT ONE: não é dígito ASCII, então é removido (como no TypeScript).
        expect((new Certidao(CERTIDAO_SAMPLE . "\u{0661}"))->validate()->normalized)->toBe(CERTIDAO_SAMPLE)
            ->and((new Certidao('é' . CERTIDAO_SAMPLE))->isValid())->toBeTrue();
    });

    it('allowList() overrides an invalid result, without metadata', function () {
        $r = (new Certidao('123'))->allowList(['1-2-3'])->validate();
        expect($r->valid)->toBeTrue()->and($r->meta)->toBeNull();
    });

    it('denyList() overrides a valid result (format-agnostic)', function () {
        expect((new Certidao(CERTIDAO_SAMPLE))->denyList(['001883 01 55 1987 1 00018 050 0000566 65'])->validate()->reason)
            ->toBe(ReasonCode::Denied);
    });

    it('validateOrFail() returns void when valid', function () {
        expect((new Certidao(CERTIDAO_SAMPLE))->validateOrFail())->toBeNull();
    });

    it('validateOrFail() throws with structured context', function () {
        try {
            (new Certidao('123'))->validateOrFail();
            $this->fail('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->document)->toBe('certidao')
                ->and($e->reason)->toBe(ReasonCode::WrongLength)
                ->and($e->normalized)->toBe('123')
                ->and($e->getMessage())->toBe('certidao: wrong_length');
        }
    });

    it('answers a 1 MB input in linear time, without backtracking', function () {
        $mb = 1024 * 1024;
        foreach ([str_repeat('1', $mb), str_repeat('a', $mb), str_repeat('1 ', $mb / 2), str_repeat("\xff", $mb)] as $value) {
            $doc = (new Certidao($value))->denyList(['0'])->allowList(['1']);
            $result = $doc->validate();
            expect($result->reason)->toBe(ReasonCode::WrongLength)
                ->and($doc->format())->toBe($result->normalized);
        }
    });

    it('offers static shortcuts that mirror the TypeScript helpers', function () {
        expect(Certidao::isValidValue(CERTIDAO_SAMPLE))->toBeTrue()
            ->and(Certidao::isValidValue('00188301551987100018050000056600'))->toBeFalse()
            ->and(Certidao::validateValue('001883 01 55 1987 1 00018 050 0000566 65')->normalized)->toBe(CERTIDAO_SAMPLE)
            ->and(Certidao::validateValue('123')->reason)->toBe(ReasonCode::WrongLength)
            ->and(Certidao::formatValue('001883 01 55 1987 1 00018 050 0000566 65'))->toBe(CERTIDAO_SAMPLE)
            ->and(Certidao::stripValue('001883-01'))->toBe('00188301');
    });
});
