// Intentionally empty by default.
// Add Drizzle tables here when the site actually needs a database.
// See examples/d1/db/schema.ts for an opt-in example.
import { index, integer, primaryKey, sqliteTable, text, uniqueIndex } from "drizzle-orm/sqlite-core";
export const products = sqliteTable("demo_products", { id: text("id").primaryKey(), data: text("data").notNull() });
export const records = sqliteTable("demo_records", { owner: text("owner").notNull(), namespace: text("namespace").notNull(), id: text("id").notNull(), data: text("data").notNull(), createdAt: text("created_at").notNull() }, t => [primaryKey({ columns: [t.owner, t.namespace, t.id] }), index("records_owner_namespace").on(t.owner, t.namespace)]);
export const sessions = sqliteTable("demo_sessions", { token: text("token").primaryKey(), visitor: text("visitor").notNull(), role: text("role").notNull(), expiresAt: integer("expires_at").notNull() });
export const orders = sqliteTable("demo_orders", { owner: text("owner").notNull(), id: text("id").notNull(), checkoutKey: text("checkout_key").notNull(), data: text("data").notNull() }, t => [primaryKey({ columns: [t.owner, t.id] }), uniqueIndex("orders_checkout_unique").on(t.owner, t.checkoutKey)]);
export const stock = sqliteTable("demo_stock", { owner: text("owner").notNull(), listing: text("listing").notNull(), orderId: text("order_id").notNull(), status: text("status").notNull(), expiresAt: integer("expires_at").notNull() }, t => [primaryKey({ columns: [t.owner, t.listing] })]);
