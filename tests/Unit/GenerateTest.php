<?php

declare(strict_types=1);

use Capibr\Certidao\Certidao;
use Capibr\Core\Support\Random;

/**
 * Faz Random::randomInt() devolver $numbers em ordem e depois voltar a random_int().
 * Devolve um contador de quantos números foram sorteados.
 *
 * @param list<int> $numbers
 * @return ArrayObject<int, int>
 */
function certidaoDraws(array $numbers): ArrayObject
{
    $calls = new ArrayObject([0]);
    Random::useSource(function (int $min, int $max) use ($numbers, $calls): int {
        $i = $calls[0];
        $calls[0] = $i + 1;

        return $numbers[$i] ?? random_int($min, $max);
    });

    return $calls;
}

/** @return list<int> */
function certidaoDigits(string $digits): array
{
    return array_map('intval', str_split($digits));
}

afterEach(function () {
    Random::useSource(null);
});

describe('Certidao::generate()', function () {
    it('generates valid matrículas (500 samples)', function () {
        for ($i = 0; $i < 500; $i++) {
            expect(Certidao::isValidValue(Certidao::generate()))->toBeTrue();
        }
    });

    it('uses acervo 01, RCPN 55, a year from 1976 to the current one and a known book type', function () {
        $current = (int) gmdate('Y');
        for ($i = 0; $i < 200; $i++) {
            $value = Certidao::generate();
            expect($value)->toMatch('/^\d{6}0155\d{4}[123457]\d{17}$/');
            $year = (int) substr($value, 10, 4);
            expect($year)->toBeGreaterThanOrEqual(1976)
                ->and($year)->toBeLessThanOrEqual($current)
                ->and(Certidao::validateValue($value)->meta?->type)->not->toBeNull();
        }
    });

    it('builds the matrícula from the random draws, in layout order', function () {
        $calls = certidaoDraws([
            ...certidaoDigits('123456'), // cartório
            2001,                        // ano
            3,                           // tipo de livro '4' (óbito)
            ...certidaoDigits('98765'),  // livro
            ...certidaoDigits('432'),    // folha
            ...certidaoDigits('1098765'), // termo
        ]);
        $value = Certidao::generate();
        expect($value)->toBe(certidaoWithCheckDigits('123456015520014987654321098765'))
            ->and(Certidao::validateValue($value)->meta?->type)->toBe('death')
            ->and($calls[0])->toBe(23);
    });

    it('draws the year from 1976 to the current UTC year and the book type from the six known ones', function () {
        $ranges = [];
        Random::useSource(function (int $min, int $max) use (&$ranges): int {
            $ranges[] = [$min, $max];

            return $min;
        });
        expect(Certidao::generate())->toStartWith('000000015519761');
        $current = (int) gmdate('Y');
        expect($ranges[6])->toBe([1976, $current])
            ->and($ranges[7])->toBe([0, 5]);

        Random::useSource(fn (int $min, int $max): int => $max);
        $last = Certidao::generate();
        expect($last)->toStartWith('9999990155' . $current . '7')
            ->and(Certidao::validateValue($last)->meta?->type)->toBe('other');
    });

    it('draws every book type', function () {
        $seen = [];
        for ($i = 0; $i < 300; $i++) {
            $seen[Certidao::generate()[14]] = true;
        }
        $keys = array_map('strval', array_keys($seen));
        sort($keys);
        expect($keys)->toBe(['1', '2', '3', '4', '5', '7']);
    });
});
