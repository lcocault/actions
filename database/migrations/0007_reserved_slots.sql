CREATE TABLE reserved_slots (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    source text NOT NULL,
    external_id text NOT NULL,
    title text NOT NULL,
    starts_at timestamptz NOT NULL,
    ends_at timestamptz NOT NULL,
    category text NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT reserved_slots_source_valid CHECK (source IN ('gmail', 'outlook')),
    CONSTRAINT reserved_slots_identity_valid CHECK (external_id ~ '[^[:space:]]' AND char_length(external_id) <= 512),
    CONSTRAINT reserved_slots_title_valid CHECK (title ~ '[^[:space:]]' AND char_length(title) <= 255),
    CONSTRAINT reserved_slots_period_valid CHECK (ends_at > starts_at),
    CONSTRAINT reserved_slots_category_matches_source CHECK (
        (source = 'gmail' AND category = 'Perso')
        OR (source = 'outlook' AND category = 'Pro')
    ),
    CONSTRAINT reserved_slots_source_external_id_key UNIQUE (source, external_id)
);

CREATE INDEX reserved_slots_category_period_idx
    ON reserved_slots (category, starts_at, ends_at);

CREATE INDEX reserved_slots_period_idx
    ON reserved_slots (starts_at, ends_at);
