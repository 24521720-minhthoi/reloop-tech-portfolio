export const schema = [
  "CREATE TABLE IF NOT EXISTS demo_products (id TEXT PRIMARY KEY, data TEXT NOT NULL)",
  "CREATE TABLE IF NOT EXISTS demo_records (owner TEXT NOT NULL, namespace TEXT NOT NULL, id TEXT NOT NULL, data TEXT NOT NULL, created_at TEXT NOT NULL, PRIMARY KEY(owner,namespace,id))",
  "CREATE INDEX IF NOT EXISTS records_owner_namespace ON demo_records(owner,namespace)",
  "CREATE TABLE IF NOT EXISTS demo_sessions (token TEXT PRIMARY KEY, visitor TEXT NOT NULL, role TEXT NOT NULL, expires_at BIGINT NOT NULL)",
  "CREATE INDEX IF NOT EXISTS sessions_expiry ON demo_sessions(expires_at)",
  "CREATE TABLE IF NOT EXISTS demo_orders (owner TEXT NOT NULL, id TEXT NOT NULL, checkout_key TEXT NOT NULL, data TEXT NOT NULL, PRIMARY KEY(owner,id))",
  "CREATE UNIQUE INDEX IF NOT EXISTS orders_checkout_unique ON demo_orders(owner,checkout_key)",
  "CREATE TABLE IF NOT EXISTS demo_stock (owner TEXT NOT NULL, listing TEXT NOT NULL, order_id TEXT NOT NULL, status TEXT NOT NULL, expires_at BIGINT NOT NULL, PRIMARY KEY(owner,listing))",
  "CREATE TABLE IF NOT EXISTS demo_limits (owner TEXT NOT NULL, bucket TEXT NOT NULL, window_id BIGINT NOT NULL, amount INTEGER NOT NULL, PRIMARY KEY(owner,bucket,window_id))"
];
