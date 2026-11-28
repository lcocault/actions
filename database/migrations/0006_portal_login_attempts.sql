CREATE TABLE portal_login_attempts (
    client_hash text PRIMARY KEY CHECK (client_hash ~ '^[0-9a-f]{64}$'),
    attempts bigint NOT NULL CHECK (attempts > 0),
    window_started_at timestamptz NOT NULL
);

CREATE INDEX portal_login_attempts_window_started_at_idx
    ON portal_login_attempts (window_started_at);
