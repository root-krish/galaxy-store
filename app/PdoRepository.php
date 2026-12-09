<?php
declare(strict_types=1);

/** Transactional entity repository. Immutable snapshots and extension fields remain JSON. */
final class PdoRepository
{
    private const TABLES = ['users', 'categories', 'products', 'orders', 'expenses', 'incomes', 'inventory_movements', 'notifications', 'user_account_events', 'serviceable_pincodes', 'catalog_events'];
    private PDO $db;
    public function __construct()
    {
        $this->db = new PDO(getenv('SG_DB_DSN'), getenv('SG_DB_USER') ?: '', getenv('SG_DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    }
    public function migrate(): void
    {
        $this->db->exec(file_get_contents(__DIR__ . '/../database/runtime.sql'));
        $relation = $this->db->query("SELECT c.IS_NULLABLE, k.CONSTRAINT_NAME, r.DELETE_RULE
            FROM INFORMATION_SCHEMA.COLUMNS c
            LEFT JOIN INFORMATION_SCHEMA.KEY_COLUMN_USAGE k
                ON k.TABLE_SCHEMA = c.TABLE_SCHEMA AND k.TABLE_NAME = c.TABLE_NAME
                AND k.COLUMN_NAME = c.COLUMN_NAME AND k.REFERENCED_TABLE_NAME = 'sg_products'
            LEFT JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS r
                ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                AND r.TABLE_NAME = k.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'sg_order_items' AND c.COLUMN_NAME = 'product_id'")->fetch(PDO::FETCH_ASSOC);
        if ($relation && $relation['IS_NULLABLE'] === 'YES' && $relation['DELETE_RULE'] === 'SET NULL') return;
        if (!empty($relation['CONSTRAINT_NAME'])) {
            $constraint = str_replace('`', '``', $relation['CONSTRAINT_NAME']);
            $this->db->exec("ALTER TABLE sg_order_items DROP FOREIGN KEY `$constraint`");
        }
        $this->db->exec('ALTER TABLE sg_order_items MODIFY product_id BIGINT UNSIGNED NULL');
        $this->db->exec('ALTER TABLE sg_order_items ADD CONSTRAINT fk_sg_order_items_product FOREIGN KEY (product_id) REFERENCES sg_products(id) ON DELETE SET NULL');
    }
    public function access(bool $write, callable $callback): mixed
    {
        $this->db->beginTransaction();
        try {
            // Serialize state-changing business operations, including inventory and ID allocation.
            if ($write) $this->db->query('SELECT id FROM sg_lock WHERE id = 1 FOR UPDATE')->fetch();
            $settings = $this->db->query('SELECT name, value FROM sg_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!$settings) throw new RuntimeException('Database is empty. Run bin/migrate.php first.');
            $data = ['settings' => array_map(static fn($v) => json_decode($v, true, 512, JSON_THROW_ON_ERROR), $settings)];
            foreach (self::TABLES as $table) {
                $data[$table] = array_map(static fn($v) => json_decode($v, true, 512, JSON_THROW_ON_ERROR), $this->db->query("SELECT document FROM sg_$table ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
            }
            $before = $data;
            $result = $callback($data);
            if ($write) $this->persist($data, $before);
            $this->db->commit(); return $result;
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    public function import(array $data): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->query('SELECT id FROM sg_lock WHERE id = 1 FOR UPDATE')->fetch();
            if ($this->db->query('SELECT COUNT(*) FROM sg_users')->fetchColumn() || $this->db->query('SELECT COUNT(*) FROM sg_settings')->fetchColumn()) throw new RuntimeException('Import requires an empty database; existing records were preserved.');
            $this->persist($data, []); $this->db->commit();
        } catch (Throwable $e) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $e; }
    }
    private function persist(array $data, array $before): void
    {
        $setting = $this->db->prepare('INSERT INTO sg_settings (name,value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)');
        foreach ($data['settings'] as $key => $value) if (!isset($before['settings'][$key]) || $before['settings'][$key] !== $value) $setting->execute([$key, json_encode($value, JSON_THROW_ON_ERROR)]);
        foreach (self::TABLES as $table) {
            $old = array_column($before[$table] ?? [], null, 'id');
            $statement = $this->db->prepare("INSERT INTO sg_$table (id,document) VALUES (?,?) ON DUPLICATE KEY UPDATE document=VALUES(document)");
            foreach ($data[$table] ?? [] as $row) {
                if (($old[$row['id']] ?? null) === $row) continue;
                $statement->execute([$row['id'], json_encode($row, JSON_THROW_ON_ERROR)]);
                if ($table === 'orders') {
                    $this->db->prepare('DELETE FROM sg_order_items WHERE order_id=?')->execute([$row['id']]);
                    $item = $this->db->prepare('INSERT INTO sg_order_items (order_id,position,product_id,quantity,unit_price,document) VALUES (?,?,?,?,?,?)');
                    foreach ($row['lines'] as $index => $line) $item->execute([$row['id'], $index, $line['product_id'], $line['quantity'], $line['unit_price'], json_encode($line, JSON_THROW_ON_ERROR)]);
                }
            }
        }
        $currentOrderIds = array_column($data['orders'] ?? [], 'id');
        $removeOrderItems = $this->db->prepare('DELETE FROM sg_order_items WHERE order_id=?');
        foreach ($before['orders'] ?? [] as $order) {
            if (!in_array($order['id'], $currentOrderIds, true)) $removeOrderItems->execute([$order['id']]);
        }
        $removeEntity = [];
        foreach (array_reverse(self::TABLES) as $table) {
            $currentIds = array_column($data[$table] ?? [], 'id');
            $removeEntity[$table] ??= $this->db->prepare("DELETE FROM sg_$table WHERE id=?");
            foreach ($before[$table] ?? [] as $row) {
                if (!in_array($row['id'], $currentIds, true)) $removeEntity[$table]->execute([$row['id']]);
            }
        }
    }
}
