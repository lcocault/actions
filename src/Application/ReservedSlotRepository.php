<?php

declare(strict_types=1);

namespace Actions\Application;

/** SQL paramétré des créneaux réservés. */
final class ReservedSlotRepository extends PdoRepository
{
    private const SLOT_COLUMNS = "id, source, external_id, title,"
        . " to_char(starts_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS starts_at,"
        . " to_char(ends_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS ends_at,"
        . ' category,'
        . " to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS created_at,"
        . " to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS updated_at";

    /**
     * @param array{source:string,external_id:string,title:string,starts_at:string,ends_at:string,category:string} $slot
     */
    public function upsert(array $slot): array
    {
        $stmt = $this->run(
            'INSERT INTO reserved_slots (source, external_id, title, starts_at, ends_at, category)'
            . ' VALUES (:source, :external_id, :title, :starts_at, :ends_at, :category)'
            . ' ON CONFLICT (source, external_id) DO UPDATE SET'
            . ' title = EXCLUDED.title, starts_at = EXCLUDED.starts_at, ends_at = EXCLUDED.ends_at,'
            . ' category = EXCLUDED.category, updated_at = now() RETURNING ' . self::SLOT_COLUMNS . ', (xmax = 0) AS was_created',
            $slot,
        );
        $row = $stmt->fetch();
        if ($row === false) {
            throw new \LogicException('Upsert sans ligne résultante.');
        }

        return [
            'slot' => $this->toSlot($row),
            'result' => in_array($row['was_created'], [true, 't', '1', 1], true) ? 'created' : 'updated',
        ];
    }

    /** Sérialise les upserts de réunions avec la planification et le contrôle anti-cycle. */
    public function lockScheduling(): void
    {
        $this->run("SELECT pg_advisory_xact_lock(hashtext('actions.task_dependencies'))");
    }

    /**
     * Point unique pour les conflits de créneaux réservés avec les tâches planifiées.
     *
     * @param array<string,mixed> $slot
     * @return list<array{id:int,title:string,starts_at:string,ends_at:string}>
     */
    public function findScheduledTaskConflicts(array $slot): array
    {
        $rows = $this->run(
            "SELECT id, title, to_char(scheduled_start_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS starts_at,"
            . " to_char(scheduled_end_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS ends_at"
            . " FROM tasks WHERE status = 'scheduled' AND scheduled_start_at < CAST(:ends_at AS timestamptz)"
            . ' AND scheduled_end_at > CAST(:starts_at AS timestamptz) ORDER BY scheduled_start_at, id',
            ['starts_at' => $slot['starts_at'], 'ends_at' => $slot['ends_at']],
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'title' => (string) $r['title'],
            'starts_at' => (string) $r['starts_at'], 'ends_at' => (string) $r['ends_at'],
        ], $rows);
    }

    /** Supprime un créneau par son identité source/identifiant. */
    public function delete(string $source, string $externalId): bool
    {
        return $this->run(
            'DELETE FROM reserved_slots WHERE source = :source AND external_id = :external_id',
            ['source' => $source, 'external_id' => $externalId],
        )->rowCount() > 0;
    }

    /** @return ?array<string,mixed> */
    /**
     * Intervalles semi-ouverts : les bornes qui ne se touchent pas seulement ne sont pas un chevauchement.
     *
     * @param array{starts_at:string,ends_at:string,category:?string} $period
     * @return list<array<string,mixed>>
     */
    public function findOverlapping(array $period): array
    {
        $where = ['starts_at < CAST(:period_end AS timestamptz)', 'ends_at > CAST(:period_start AS timestamptz)'];
        $params = ['period_start' => $period['starts_at'], 'period_end' => $period['ends_at']];
        if ($period['category'] !== null) {
            $where[] = 'category = :category';
            $params['category'] = $period['category'];
        }
        $rows = $this->run(
            'SELECT ' . self::SLOT_COLUMNS
            . ' FROM reserved_slots WHERE ' . implode(' AND ', $where)
            . ' ORDER BY starts_at, id',
            $params,
        )->fetchAll();

        return array_map(fn (array $row): array => $this->toSlot($row), $rows);
    }

    /** @param array<string,mixed> $row
     *  @return array<string,mixed>
     */
    private function toSlot(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'source' => (string) $row['source'],
            'external_id' => (string) $row['external_id'],
            'title' => (string) $row['title'],
            'starts_at' => (string) $row['starts_at'],
            'ends_at' => (string) $row['ends_at'],
            'category' => (string) $row['category'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}
