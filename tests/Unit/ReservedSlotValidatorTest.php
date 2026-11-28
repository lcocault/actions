<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Application\InvalidReservedSlot;
use Actions\Application\ReservedSlotValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReservedSlotValidatorTest extends TestCase
{
    private ReservedSlotValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new ReservedSlotValidator();
    }

    public function testValidInputPreservesTitleAndNormalizesInstantsToUtc(): void
    {
        $input = [
            'source' => 'gmail',
            'external_id' => 'evt-1',
            'title' => '  Réunion originale  ',
            'starts_at' => '2026-11-28T15:00:00+02:00',
            'ends_at' => '2026-11-28T14:30:00Z',
            'category' => 'Perso',
        ];

        self::assertSame([
            'source' => 'gmail',
            'external_id' => 'evt-1',
            'title' => '  Réunion originale  ',
            'starts_at' => '2026-11-28T13:00:00.000000Z',
            'ends_at' => '2026-11-28T14:30:00.000000Z',
            'category' => 'Perso',
        ], $this->validator->validateUpsert($input));
    }

    public function testLengthsAreBoundedByUnicodeCharacters(): void
    {
        $input = [
            'source' => 'outlook',
            'external_id' => str_repeat('é', 512),
            'title' => str_repeat('é', 255),
            'starts_at' => '2026-01-01T00:00:00Z',
            'ends_at' => '2026-01-01T00:00:01Z',
            'category' => 'Pro',
        ];

        self::assertSame(512, mb_strlen($this->validator->validateUpsert($input)['external_id']));
        $input['external_id'] .= 'é';
        self::assertInvalid('external_id_too_long', fn () => $this->validator->validateUpsert($input));
        $input['external_id'] = 'id';
        $input['title'] .= 'é';
        self::assertInvalid('title_too_long', fn () => $this->validator->validateUpsert($input));
    }

    /** @return array<string,array{array<string,mixed>,string}> */
    public static function invalidSlots(): array
    {
        $valid = [
            'source' => 'gmail',
            'external_id' => 'id',
            'title' => 'Réunion',
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ];

        return [
            'source invalide' => [['source' => 'other'] + $valid, 'source_invalid'],
            'titre blanc' => [['title' => "\u{00A0}"] + $valid, 'title_blank'],
            'id externe blanc' => [['external_id' => '  '] + $valid, 'external_id_invalid'],
            'catégorie invalide' => [['category' => 'Autre'] + $valid, 'category_invalid'],
            'source catégorie incohérente' => [['category' => 'Pro'] + $valid, 'source_category_mismatch'],
            'fin égale au début' => [['ends_at' => '2026-01-01T10:00:00Z'] + $valid, 'period_invalid'],
            'fin avant début' => [['ends_at' => '2026-01-01T09:00:00Z'] + $valid, 'period_invalid'],
            'fuseau absent' => [['starts_at' => '2026-01-01T10:00:00'] + $valid, 'datetime_invalid'],
            'date impossible' => [['starts_at' => '2026-02-30T10:00:00Z'] + $valid, 'datetime_invalid'],
        ];
    }

    #[DataProvider('invalidSlots')]
    public function testInvalidSlotsAreRejected(array $overrides, string $code): void
    {
        $valid = [
            'source' => 'gmail',
            'external_id' => 'id',
            'title' => 'Réunion',
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ];

        self::assertInvalid($code, fn () => $this->validator->validateUpsert($overrides + $valid));
    }

    public function testPeriodRequiresIncreasingInstantsAndValidOptionalCategory(): void
    {
        self::assertSame('Perso', $this->validator->validatePeriod(
            '2026-01-01T10:00:00+01:00',
            '2026-01-01T11:00:00+01:00',
            'Perso',
        )['category']);
        self::assertInvalid('period_invalid', fn () => $this->validator->validatePeriod(
            '2026-01-01T10:00:00Z',
            '2026-01-01T10:00:00Z',
            null,
        ));
        self::assertInvalid('category_invalid', fn () => $this->validator->validatePeriod(
            '2026-01-01T10:00:00Z',
            '2026-01-01T11:00:00Z',
            'pro',
        ));
    }

    private static function assertInvalid(string $code, callable $call): void
    {
        try {
            $call();
        } catch (InvalidReservedSlot $error) {
            self::assertSame($code, $error->code());

            return;
        }
        self::fail("InvalidReservedSlot ($code) attendue.");
    }
}
