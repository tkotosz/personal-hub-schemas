-- The schema registry: every check, and the versions of each API the checks published.

-- Schemas (API schemas and subgraph schemas) by the SHA-256 of their text: each kept once, however
-- many versions name it.
CREATE TABLE documents (
    hash text PRIMARY KEY,
    text text NOT NULL
);

-- A candidate checked against the live APIs, and what was decided.
CREATE TABLE checks (
    id uuid PRIMARY KEY,
    kind text NOT NULL,                  -- compose, deploy
    service text,                        -- the service a deploy check was for
    checked_at timestamptz NOT NULL,
    outcome text NOT NULL,               -- passed, refused, accepted
    changed_services jsonb NOT NULL,     -- ["media", …]
    changes jsonb NOT NULL,              -- [{variant, level, kind, message}, …]
    broken_operations jsonb NOT NULL     -- [{variant, source, name, message}, …]
);

CREATE INDEX checks_newest_first ON checks (checked_at DESC, id DESC);

-- A published version of one API; the live one is the variant's highest number.
CREATE TABLE versions (
    id uuid PRIMARY KEY,
    variant text NOT NULL,               -- admin, public
    number integer NOT NULL,
    published_at timestamptz NOT NULL,
    api_schema text REFERENCES documents (hash),   -- null: no service offered this API
    subgraphs jsonb NOT NULL,            -- {"<service>": "<document hash>", …}
    changed_services jsonb NOT NULL,
    changes jsonb NOT NULL,
    accepted_breaking boolean NOT NULL,
    check_id uuid NOT NULL REFERENCES checks (id),
    UNIQUE (variant, number)
);

CREATE INDEX versions_of_a_check ON versions (check_id);
