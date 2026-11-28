ALTER TABLE tasks
    ADD COLUMN scheduled_start_at timestamptz,
    ADD COLUMN scheduled_end_at timestamptz,
    DROP CONSTRAINT tasks_status_valid,
    ADD CONSTRAINT tasks_status_valid CHECK (status IN ('todo', 'scheduled', 'in_progress', 'done')),
    ADD CONSTRAINT tasks_schedule_consistent CHECK (
        (status = 'scheduled' AND scheduled_start_at IS NOT NULL AND scheduled_end_at IS NOT NULL
            AND scheduled_end_at > scheduled_start_at)
        OR (status <> 'scheduled' AND scheduled_start_at IS NULL AND scheduled_end_at IS NULL)
    );

CREATE INDEX tasks_scheduled_period_idx ON tasks (scheduled_start_at, scheduled_end_at)
    WHERE status = 'scheduled';
