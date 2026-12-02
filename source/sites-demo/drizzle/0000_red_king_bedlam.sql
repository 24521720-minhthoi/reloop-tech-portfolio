CREATE TABLE `demo_orders` (
	`owner` text NOT NULL,
	`id` text NOT NULL,
	`checkout_key` text NOT NULL,
	`data` text NOT NULL,
	PRIMARY KEY(`owner`, `id`)
);
--> statement-breakpoint
CREATE UNIQUE INDEX `orders_checkout_unique` ON `demo_orders` (`owner`,`checkout_key`);--> statement-breakpoint
CREATE TABLE `demo_products` (
	`id` text PRIMARY KEY NOT NULL,
	`data` text NOT NULL
);
--> statement-breakpoint
CREATE TABLE `demo_records` (
	`owner` text NOT NULL,
	`namespace` text NOT NULL,
	`id` text NOT NULL,
	`data` text NOT NULL,
	`created_at` text NOT NULL,
	PRIMARY KEY(`owner`, `namespace`, `id`)
);
--> statement-breakpoint
CREATE INDEX `records_owner_namespace` ON `demo_records` (`owner`,`namespace`);--> statement-breakpoint
CREATE TABLE `demo_sessions` (
	`token` text PRIMARY KEY NOT NULL,
	`visitor` text NOT NULL,
	`role` text NOT NULL,
	`expires_at` integer NOT NULL
);
--> statement-breakpoint
CREATE TABLE `demo_stock` (
	`owner` text NOT NULL,
	`listing` text NOT NULL,
	`order_id` text NOT NULL,
	`status` text NOT NULL,
	`expires_at` integer NOT NULL,
	PRIMARY KEY(`owner`, `listing`)
);
