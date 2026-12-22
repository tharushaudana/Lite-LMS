-- One row per finished sync.
CREATE TABLE sheets_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  at INTEGER NOT NULL,
  source TEXT NOT NULL DEFAULT 'manual' CHECK (source IN ('manual','nightly','command')),
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  ok INTEGER NOT NULL DEFAULT 1,
  tabs INTEGER NOT NULL DEFAULT 0,
  students INTEGER NOT NULL DEFAULT 0,
  classes INTEGER NOT NULL DEFAULT 0,
  message TEXT NOT NULL DEFAULT '',
  ms INTEGER NOT NULL DEFAULT 0
) STRICT;
CREATE INDEX sheets_log_at ON sheets_log(at);
