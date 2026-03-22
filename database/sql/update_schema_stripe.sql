ALTER TABLE usuarios ADD COLUMN stripe_customer_id VARCHAR(255) NULL AFTER email;
ALTER TABLE suscripciones ADD COLUMN stripe_subscription_id VARCHAR(255) NULL AFTER id_plan;
ALTER TABLE planes ADD COLUMN stripe_price_id VARCHAR(255) NULL AFTER precio;
