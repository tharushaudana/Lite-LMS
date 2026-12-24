-- One class day of a course that students pay for. "day" is only a name for people: nothing happens on that day.
CREATE TABLE pay_date (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  day TEXT NOT NULL,                             -- YYYY-MM-DD
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at INTEGER NOT NULL,
  UNIQUE (course_id, day)
) STRICT;

-- No row = not paid. paid 0 with a row = the tick was taken away again (the slip stays).
CREATE TABLE pay_mark (
  date_id INTEGER NOT NULL REFERENCES pay_date(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  paid INTEGER NOT NULL DEFAULT 0,
  slip TEXT NOT NULL DEFAULT '',                 -- file name in <data>/slips
  marked_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  marked_at INTEGER NOT NULL,
  PRIMARY KEY (date_id, user_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX pay_mark_user ON pay_mark(user_id);
