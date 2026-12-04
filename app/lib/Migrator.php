<?php
declare(strict_types=1);

/**
 * Automatic database updates for existing installations.
 *
 * Fresh installs get the latest schema from install/schema.sql (which seeds schema_version = LATEST).
 * Older installs are brought up to date on the first request after uploading new code. Every step is
 * idempotent (it checks before it alters), runs under a database lock, and is recorded in the audit trail.
 */
final class Migrator
{
    public const LATEST = 3;

    public static function run(): void
    {
        try {
            if ((int) Settings::get('schema_version', '1') >= self::LATEST) {
                return;
            }
            if ((int) DB::val("SELECT GET_LOCK('cl_migrate', 30)") !== 1) {
                return;
            }
            try {
                $current = (int) DB::val("SELECT svalue FROM settings WHERE skey = 'schema_version'") ?: 1;
                for ($v = $current + 1; $v <= self::LATEST; $v++) {
                    self::{'v' . $v}();
                    Settings::set('schema_version', (string) $v);
                    Audit::log('database_updated', 'system', null, ['schema_version' => $v - 1], ['schema_version' => $v], ['system', null, 'System']);
                }
            } finally {
                DB::val("SELECT RELEASE_LOCK('cl_migrate')");
            }
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') { // tables not created yet (fresh install in progress)
                error_log('Migrator: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            error_log('Migrator: ' . $e->getMessage());
        }
    }

    /** v2: Acquired Asset Sale mode — sale methods, payment terms, reservation fee, offer decisions. */
    private static function v2(): void
    {
        self::addColumn('properties', 'sale_method', "ENUM('sealed','negotiated','fcfs') NOT NULL DEFAULT 'sealed' AFTER `terms_version`");
        self::addColumn('properties', 'payment_terms', "VARCHAR(60) NOT NULL DEFAULT 'cash' AFTER `sale_method`");
        self::addColumn('properties', 'min_down_pct', 'DECIMAL(5,2) NULL AFTER `payment_terms`');
        self::addColumn('properties', 'max_installment_months', 'INT UNSIGNED NULL AFTER `min_down_pct`');
        self::addColumn('properties', 'reservation_fee', 'DECIMAL(15,2) NULL AFTER `max_installment_months`');
        self::addColumn('properties', 'reservation_days', 'INT UNSIGNED NOT NULL DEFAULT 7 AFTER `reservation_fee`');
        self::addColumn('properties', 'reserved_user_id', 'INT UNSIGNED NULL AFTER `reservation_days`');
        self::addColumn('properties', 'reserved_bid_id', 'BIGINT UNSIGNED NULL AFTER `reserved_user_id`');
        self::addColumn('properties', 'reserved_at', 'DATETIME NULL AFTER `reserved_bid_id`');
        self::addColumn('bids', 'payment_term', "ENUM('cash','installment','bank') NULL AFTER `amount`");
        self::addColumn('bids', 'down_payment_pct', 'DECIMAL(5,2) NULL AFTER `payment_term`');
        self::addColumn('bids', 'installment_months', 'INT UNSIGNED NULL AFTER `down_payment_pct`');
        DB::pdo()->exec(self::OFFER_DECISIONS_SQL);
    }

    /** v3: Cityland Pasong Tamo contact details (replaces only values that are still the old defaults). */
    private static function v3(): void
    {
        $replace = [
            'company_name' => [['Cityland'], 'Cityland Pasong Tamo, Inc.'],
            'contact_address' => [['Cityland Pasong Tamo Tower, Estacion St., Makati City, 1230 Metro Manila', ''], 'Penthouse, CPT Condominium Bldg., 6264 Calle Estacion, Pio Del Pilar, Makati City, Philippines'],
            'contact_phone' => [['(02) 8843 2704', ''], '(02) 8843-2704'],
            'dpo_phone' => [['(02) 8843 2704', ''], '(02) 8843-2704'],
            'contact_email' => [['bidding@example.com', ''], 'info@cpti6264.com.ph'],
            'dpo_email' => [['dpo@example.com', ''], 'info@cpti6264.com.ph'],
        ];
        foreach ($replace as $key => [$old, $new]) {
            $cur = DB::val('SELECT svalue FROM settings WHERE skey = ?', [$key]);
            if ($cur === null || in_array((string) $cur, $old, true)) {
                Settings::set($key, $new);
            }
        }
        foreach (['contact_lobby_phone' => '(02) 8888-6412', 'contact_website' => 'www.cpti6264.com.ph'] as $key => $val) {
            DB::run('INSERT IGNORE INTO settings (skey, svalue, updated_at) VALUES (?, ?, ?)', [$key, $val, now()]);
        }
    }

    public const OFFER_DECISIONS_SQL = "CREATE TABLE IF NOT EXISTS offer_decisions (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id    INT UNSIGNED NOT NULL,
  bid_id         BIGINT UNSIGNED NOT NULL,
  user_id        INT UNSIGNED NOT NULL,
  decision       ENUM('rejected','countered') NOT NULL,
  counter_amount DECIMAL(15,2) NULL,
  remarks        VARCHAR(1000) NULL,
  decided_by     INT UNSIGNED NOT NULL,
  decided_at     DATETIME NOT NULL,
  KEY idx_od_bid (bid_id),
  KEY idx_od_prop (property_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    private static function addColumn(string $table, string $column, string $definition): void
    {
        $exists = DB::val('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
        if (!$exists) {
            DB::pdo()->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
        }
    }
}
