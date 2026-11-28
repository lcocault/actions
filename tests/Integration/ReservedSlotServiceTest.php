<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Application\ReservedSlotNotFound;
use Actions\Bootstrap;

/** Cas d'usage des créneaux réservés contre PostgreSQL réel. */
final class ReservedSlotServiceTest extends DbTestCase
{
    private \Actions\Application\ReservedSlotService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
        $this->service = Bootstrap::reservedSlotService($this->config);
    }

    public function testUpsertUpdatesTheSameRowAndPreservesCreationTimestamp(): void
    {
        $created = $this->service->upsert($this->slot());
        $first = $created['slot'];
        self::assertSame('created', $created['result']);
        self::assertSame([], $created['conflicts']);
        self::assertSame('  Réunion source  ', $first['title']);
        self::assertSame('2026-01-01T10:00:00.000000Z', $first['starts_at']);

        $this->pdo->prepare("UPDATE reserved_slots SET updated_at = '2000-01-01 00:00:00+00' WHERE id = ?")
            ->execute([$first['id']]);
        $updated = $this->service->upsert($this->slot([
            'title' => 'Titre corrigé',
            'starts_at' => '2026-01-01T12:00:00+02:00',
            'ends_at' => '2026-01-01T11:30:00Z',
        ]));
        $second = $updated['slot'];

        self::assertSame('updated', $updated['result']);
        self::assertSame($first['id'], $second['id']);
        self::assertSame($first['created_at'], $second['created_at']);
        self::assertSame('Titre corrigé', $second['title']);
        self::assertSame('2026-01-01T10:00:00.000000Z', $second['starts_at']);
        self::assertGreaterThan('2000-01-01T00:00:00.000000Z', $second['updated_at']);
        self::assertSame(1, (int) $this->pdo->query('SELECT count(*) FROM reserved_slots')->fetchColumn());
    }

    public function testDeleteRequiresAnExistingSlot(): void
    {
        $this->service->upsert($this->slot());
        $this->service->delete('gmail', 'event-1');
        self::assertSame(0, (int) $this->pdo->query('SELECT count(*) FROM reserved_slots')->fetchColumn());

        try {
            $this->service->delete('gmail', 'event-1');
            self::fail('ReservedSlotNotFound attendue.');
        } catch (ReservedSlotNotFound $error) {
            self::assertSame('reserved_slot_not_found', $error->code());
        }
    }

    public function testListIncludesIntervalsOverlappingEitherPeriodBoundaryButNotTouchingOnly(): void
    {
        $window = ['starts_at' => '2026-01-01T10:00:00Z', 'ends_at' => '2026-01-01T11:00:00Z'];
        $this->service->upsert($this->slot([
            'external_id' => 'cross-start',
            'starts_at' => '2026-01-01T09:30:00Z',
            'ends_at' => '2026-01-01T10:30:00Z',
        ]));
        $this->service->upsert($this->slot([
            'external_id' => 'cross-end',
            'starts_at' => '2026-01-01T10:30:00Z',
            'ends_at' => '2026-01-01T11:30:00Z',
        ]));
        $this->service->upsert($this->slot([
            'external_id' => 'contains-window',
            'starts_at' => '2026-01-01T09:00:00Z',
            'ends_at' => '2026-01-01T12:00:00Z',
        ]));
        $this->service->upsert($this->slot([
            'external_id' => 'touches-start',
            'starts_at' => '2026-01-01T09:00:00Z',
            'ends_at' => '2026-01-01T10:00:00Z',
        ]));
        $this->service->upsert($this->slot([
            'external_id' => 'touches-end',
            'starts_at' => '2026-01-01T11:00:00Z',
            'ends_at' => '2026-01-01T12:00:00Z',
        ]));

        self::assertSame(
            ['contains-window', 'cross-start', 'cross-end'],
            array_column($this->service->list($window['starts_at'], $window['ends_at']), 'external_id'),
        );
    }

    public function testListFiltersByCategory(): void
    {
        $this->service->upsert($this->slot());
        $this->service->upsert($this->slot([
            'source' => 'outlook',
            'external_id' => 'work-event',
            'category' => 'Pro',
        ]));

        self::assertSame(['event-1'], array_column(
            $this->service->list('2026-01-01T09:00:00Z', '2026-01-01T12:00:00Z', 'Perso'),
            'external_id',
        ));
        self::assertCount(2, $this->service->list('2026-01-01T09:00:00Z', '2026-01-01T12:00:00Z'));
    }

    public function testInvalidUpsertDoesNotWrite(): void
    {
        try {
            $this->service->upsert($this->slot(['category' => 'Pro']));
            self::fail('InvalidReservedSlot attendue.');
        } catch (\Actions\Application\InvalidReservedSlot $error) {
            self::assertSame('source_category_mismatch', $error->code());
        }
        self::assertSame(0, (int) $this->pdo->query('SELECT count(*) FROM reserved_slots')->fetchColumn());
    }

    /** @param array<string,mixed> $overrides
     *  @return array<string,mixed>
     */
    private function slot(array $overrides = []): array
    {
        return $overrides + [
            'source' => 'gmail',
            'external_id' => 'event-1',
            'title' => '  Réunion source  ',
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ];
    }
}
