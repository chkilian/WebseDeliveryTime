<?php declare(strict_types=1);

namespace Webse\DeliveryTime\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Urlaub (je Verkaufskanal, Texte je Sprache), Transportzeit je Land und Versandart, eigene Feiertage.
 * Keine Kunden- oder Bestelldaten.
 */
class Migration1797552000CreateDeliveryTimeTables extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797552000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `webse_delivery_vacation` (
                `id` BINARY(16) NOT NULL,
                `sales_channel_id` BINARY(16) NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `date_from` DATE NOT NULL,
                `date_to` DATE NOT NULL,
                `last_shipping_date` DATE NULL,
                `notice_from` DATE NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.webse_delivery_vacation.dates` (`date_from`, `date_to`),
                CONSTRAINT `fk.webse_delivery_vacation.sales_channel_id` FOREIGN KEY (`sales_channel_id`)
                    REFERENCES `sales_channel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');

        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `webse_delivery_vacation_translation` (
                `webse_delivery_vacation_id` BINARY(16) NOT NULL,
                `language_id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NULL,
                `notice_text` LONGTEXT NULL,
                `product_note` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`webse_delivery_vacation_id`, `language_id`),
                CONSTRAINT `fk.webse_delivery_vacation_translation.vacation_id` FOREIGN KEY (`webse_delivery_vacation_id`)
                    REFERENCES `webse_delivery_vacation` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.webse_delivery_vacation_translation.language_id` FOREIGN KEY (`language_id`)
                    REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');

        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `webse_delivery_transit` (
                `id` BINARY(16) NOT NULL,
                `country_id` BINARY(16) NOT NULL,
                `shipping_method_id` BINARY(16) NULL,
                `min_days` INT NOT NULL DEFAULT 1,
                `max_days` INT NOT NULL DEFAULT 2,
                `saturday_delivery` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.webse_delivery_transit.country` (`country_id`, `shipping_method_id`),
                CONSTRAINT `fk.webse_delivery_transit.country_id` FOREIGN KEY (`country_id`)
                    REFERENCES `country` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.webse_delivery_transit.shipping_method_id` FOREIGN KEY (`shipping_method_id`)
                    REFERENCES `shipping_method` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');

        $connection->executeStatement('
            CREATE TABLE IF NOT EXISTS `webse_delivery_holiday` (
                `id` BINARY(16) NOT NULL,
                `country_id` BINARY(16) NOT NULL,
                `country_state_id` BINARY(16) NULL,
                `date` DATE NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `recurring` TINYINT(1) NOT NULL DEFAULT 0,
                `excluded` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.webse_delivery_holiday.date` (`date`),
                CONSTRAINT `fk.webse_delivery_holiday.country_id` FOREIGN KEY (`country_id`)
                    REFERENCES `country` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.webse_delivery_holiday.country_state_id` FOREIGN KEY (`country_state_id`)
                    REFERENCES `country_state` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    }
}
