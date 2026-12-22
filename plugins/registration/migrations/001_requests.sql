-- One row per request from the public form. No address is stored: the limits use hashed counters.
CREATE TABLE registration_requests (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  phone TEXT NOT NULL,
  courses TEXT NOT NULL DEFAULT '',          -- course ids: "2" or "2,3"
  status TEXT NOT NULL DEFAULT 'new' CHECK (status IN ('new','created','rejected')),
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  lang TEXT NOT NULL DEFAULT '',
  note TEXT NOT NULL DEFAULT '',
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
) STRICT;
-- A number can have only one waiting request.
CREATE UNIQUE INDEX registration_waiting ON registration_requests(phone) WHERE status = 'new';
CREATE INDEX registration_phone ON registration_requests(phone);
CREATE INDEX registration_user ON registration_requests(user_id);
CREATE INDEX registration_status ON registration_requests(status, created_at);
