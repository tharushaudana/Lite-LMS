-- Zoom classes. Times are unix seconds. Ids of imported classes are kept, so old /class/<id> links keep working.
CREATE TABLE zoom_class (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  title TEXT NOT NULL,
  notes TEXT NOT NULL DEFAULT '',
  meeting_id TEXT NOT NULL,                      -- starts with "P" for a practice meeting that never existed in Zoom
  uuid TEXT NOT NULL DEFAULT '',                 -- latest known run of the meeting
  starts_at INTEGER NOT NULL,
  minutes INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'scheduled' CHECK (status IN ('scheduled','live','ended','cancelled')),
  status_at INTEGER NOT NULL DEFAULT 0,          -- time of the Zoom event that set the status (events can arrive out of order)
  guest_token TEXT UNIQUE,                       -- NULL = guest link off
  announcement_id INTEGER REFERENCES announcements(id) ON DELETE SET NULL,
  report_state INTEGER NOT NULL DEFAULT 0,       -- 0 waiting, 1 loaded, 2 gave up
  report_next INTEGER NOT NULL DEFAULT 0,        -- not before this time
  links_next INTEGER NOT NULL DEFAULT 0,         -- after a failure: next try for the personal links
  links_error TEXT NOT NULL DEFAULT '',
  started_at INTEGER NOT NULL DEFAULT 0,
  ended_at INTEGER NOT NULL DEFAULT 0,
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL
) STRICT;
CREATE INDEX zoom_class_status ON zoom_class(status, starts_at);
CREATE INDEX zoom_class_course ON zoom_class(course_id, starts_at);
CREATE INDEX zoom_class_meeting ON zoom_class(meeting_id);

-- The personal link of one student for one class (a "registrant" in Zoom).
CREATE TABLE zoom_reg (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  class_id INTEGER NOT NULL REFERENCES zoom_class(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  registrant_id TEXT NOT NULL,
  join_url TEXT NOT NULL,
  name TEXT NOT NULL DEFAULT '',                 -- the name Zoom was given
  rev INTEGER NOT NULL DEFAULT 0,                -- goes up when the student is registered again under a new name
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','cancelled')),
  clicks INTEGER NOT NULL DEFAULT 0,
  first_click INTEGER NOT NULL DEFAULT 0,
  last_click INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL,
  UNIQUE (class_id, user_id)
) STRICT;
CREATE INDEX zoom_reg_user ON zoom_reg(user_id);

-- One stay (join to leave) of one person. user_id NULL = host, guest or somebody we cannot match to a student.
CREATE TABLE zoom_session (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  class_id INTEGER NOT NULL REFERENCES zoom_class(id) ON DELETE CASCADE,
  user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
  registrant_id TEXT NOT NULL DEFAULT '',
  participant_id TEXT NOT NULL DEFAULT '',
  name TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  joined_at INTEGER NOT NULL DEFAULT 0,
  left_at INTEGER NOT NULL DEFAULT 0,            -- 0 = still in the class
  source TEXT NOT NULL CHECK (source IN ('webhook','report'))
) STRICT;
CREATE INDEX zoom_session_class ON zoom_session(class_id, source);
CREATE INDEX zoom_session_user ON zoom_session(user_id);

CREATE TABLE zoom_cohost (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  class_id INTEGER NOT NULL REFERENCES zoom_class(id) ON DELETE CASCADE,
  email TEXT NOT NULL,
  name TEXT NOT NULL,
  registrant_id TEXT NOT NULL,
  join_url TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','cancelled')),
  created_at INTEGER NOT NULL,
  UNIQUE (class_id, email)
) STRICT;

CREATE TABLE zoom_guest (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  class_id INTEGER NOT NULL REFERENCES zoom_class(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  email TEXT NOT NULL,
  registrant_id TEXT NOT NULL,
  join_url TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active','cancelled')),
  clicks INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL
) STRICT;
CREATE INDEX zoom_guest_class ON zoom_guest(class_id);

CREATE TABLE zoom_rec (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  class_id INTEGER NOT NULL REFERENCES zoom_class(id) ON DELETE CASCADE,
  uuid TEXT NOT NULL,
  share_url TEXT NOT NULL,
  passcode TEXT NOT NULL DEFAULT '',
  seconds INTEGER NOT NULL DEFAULT 0,
  started_at INTEGER NOT NULL DEFAULT 0,
  size INTEGER NOT NULL DEFAULT 0,
  published_at INTEGER NOT NULL DEFAULT 0,       -- 0 = only organisers see it
  published_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  views INTEGER NOT NULL DEFAULT 0,
  created_at INTEGER NOT NULL,
  updated_at INTEGER NOT NULL,
  UNIQUE (class_id, uuid)
) STRICT;

-- Webhook calls already handled (SHA-256 of the body), kept 7 days.
CREATE TABLE zoom_event (hash TEXT PRIMARY KEY, at INTEGER NOT NULL) STRICT, WITHOUT ROWID;
