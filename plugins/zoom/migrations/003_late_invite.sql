-- late 1 = put on the list after the class ended: may watch the recording, but was not expected in the class (not absent).
ALTER TABLE zoom_invite ADD COLUMN late INTEGER NOT NULL DEFAULT 0;
