CREATE TABLE demo_workspaces (id TEXT PRIMARY KEY NOT NULL, state TEXT NOT NULL CHECK(json_valid(state)), version INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, expires_at TEXT NOT NULL);
--> statement-breakpoint
CREATE INDEX demo_workspaces_expiry ON demo_workspaces(expires_at);
