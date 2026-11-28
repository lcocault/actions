<?php

declare(strict_types=1);

namespace Actions\Application;

/** Lecture consolidée dans un unique instantané PostgreSQL. */
final class AgendaRepository extends PdoRepository
{
    /** @param array{starts_at:string,ends_at:string,category:?string} $period
     *  @return list<array<string,mixed>>
     */
    public function findOverlapping(array $period): array
    {
        $categoryTask = $period['category'] === null ? '' : ' AND p.category = :task_category';
        $categorySlot = $period['category'] === null ? '' : ' AND s.category = :slot_category';
        $params = [
            'task_start' => $period['starts_at'], 'task_end' => $period['ends_at'],
            'slot_start' => $period['starts_at'], 'slot_end' => $period['ends_at'],
        ];
        if ($period['category'] !== null) {
            $params['task_category'] = $period['category'];
            $params['slot_category'] = $period['category'];
        }
        $rows = $this->run(
            "SELECT events.type, events.id, events.title, events.category,"
            . " to_char(events.starts_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS starts_at,"
            . " to_char(events.ends_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"') AS ends_at,"
            . ' events.schedule_overdue, events.conflict FROM ('
            . "SELECT 'task' AS type, t.id, t.title, p.category, t.scheduled_start_at AS starts_at,"
            . " t.scheduled_end_at AS ends_at, (t.scheduled_end_at <= now()) AS schedule_overdue, false AS conflict"
            . " FROM tasks t JOIN projects p ON p.id = t.project_id WHERE t.status = 'scheduled'"
            . ' AND t.scheduled_start_at < CAST(:task_end AS timestamptz) AND t.scheduled_end_at > CAST(:task_start AS timestamptz)'
            . $categoryTask
            . " UNION ALL SELECT 'reserved_slot' AS type, s.id, s.title, s.category, s.starts_at, s.ends_at, false,"
            . " EXISTS (SELECT 1 FROM tasks t WHERE t.status = 'scheduled'"
            . ' AND t.scheduled_start_at < s.ends_at AND t.scheduled_end_at > s.starts_at)'
            . ' FROM reserved_slots s WHERE s.starts_at < CAST(:slot_end AS timestamptz)'
            . ' AND s.ends_at > CAST(:slot_start AS timestamptz)' . $categorySlot
            . ') AS events ORDER BY events.starts_at, events.type, events.id',
            $params,
        )->fetchAll();

        return array_map(static function (array $row): array {
            $item = [
                'type' => (string) $row['type'], 'id' => (int) $row['id'], 'title' => (string) $row['title'],
                'category' => (string) $row['category'],
                'starts_at' => (string) $row['starts_at'],
                'ends_at' => (string) $row['ends_at'],
            ];
            $field = $item['type'] === 'task' ? 'schedule_overdue' : 'conflict';
            $item[$field] = in_array($row[$field], [true, 't', '1', 1], true);
            return $item;
        }, $rows);
    }
}
