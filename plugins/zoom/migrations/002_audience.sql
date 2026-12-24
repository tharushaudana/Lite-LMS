-- Classes for some students only. audience '' = every student of the course; else a key such as "payments:12" of the plugin that keeps the list.
ALTER TABLE zoom_class ADD COLUMN audience TEXT NOT NULL DEFAULT '';
ALTER TABLE zoom_class ADD COLUMN audience_label TEXT NOT NULL DEFAULT '';
-- Who is on the list. Kept after the class, so attendance knows who was invited.
CREATE TABLE zoom_invite (
  class_id INTEGER NOT NULL REFERENCES zoom_class(id) ON DELETE CASCADE,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  PRIMARY KEY (class_id, user_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX zoom_invite_user ON zoom_invite(user_id);
