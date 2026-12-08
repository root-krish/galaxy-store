<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
if (!getenv('SG_DB_DSN')) throw new RuntimeException('Use a disposable database imported with bin/migrate.php.');
$s = store();
$customer = $s->authenticate('customer@sportsgalaxy.local', 'Customer@123');
$admin = $s->authenticate('admin@sportsgalaxy.local', 'Admin@123');
if (!$customer || !$admin) throw new RuntimeException('Imported accounts missing');
$before = $s->product(1)['stock'];
$order = $s->createOrder($customer, [1=>1], ['recipient'=>'Test','phone'=>'9876543210','address'=>'Test street','city'=>'Kolkata','postal_code'=>'700001','payment_method'=>'cod']);
if ($s->product(1)['stock'] !== $before - 1) throw new RuntimeException('Inventory did not decrement');
$s->updateOrderStatus($order['id'], 'cancelled', $admin, 'Database regression test');
if ($s->product(1)['stock'] !== $before) throw new RuntimeException('Inventory did not restore');
$s->toggleWishlist($customer, 1);
if (!in_array(1, $s->wishlist($customer['id']), true)) throw new RuntimeException('Wishlist not persisted');
$s->toggleWishlist($customer, 1);
try { $s->createOrder($customer, [1=>99999], ['payment_method'=>'cod']); throw new LogicException('Oversell allowed'); } catch (RuntimeException $e) {}
if ($s->product(1)['stock'] !== $before) throw new RuntimeException('Rollback failed');
$pdo = new PDO(getenv('SG_DB_DSN'), getenv('SG_DB_USER') ?: '', getenv('SG_DB_PASSWORD') ?: '');
if ((int) $pdo->query('SELECT COUNT(*) FROM sg_order_items')->fetchColumn() < 3) throw new RuntimeException('Order lines missing');
$s->manageCatalogItem('product', 1, 'hide', 'MySQL regression test archive', $admin);
$s->manageCatalogItem('product', 1, 'permanent_delete', 'MySQL regression test permanent removal', $admin);
if ($s->product(1) !== null || $s->order(1)['lines'][0]['product_id'] !== null) throw new RuntimeException('Product deletion did not preserve order history');
if ((int) $pdo->query('SELECT COUNT(*) FROM sg_products WHERE id=1')->fetchColumn() !== 0
    || (int) $pdo->query('SELECT COUNT(*) FROM sg_order_items WHERE product_id=1')->fetchColumn() !== 0) {
    throw new RuntimeException('Product or relational order-item references were not deleted');
}
$category = $s->saveCategory(['name' => 'MySQL delete test ' . bin2hex(random_bytes(3)), 'icon' => '⚽', 'color' => 'lime'], $admin);
$product = $s->saveProduct(array_replace($s->product(2), ['id' => 0, 'sku' => 'MYSQL-' . strtoupper(bin2hex(random_bytes(4))), 'name' => 'MySQL delete test gear', 'category_id' => $category['id'], 'stock' => 0]));
$s->manageCatalogItem('product', $product['id'], 'hide', 'MySQL test product hidden', $admin);
$s->manageCatalogItem('product', $product['id'], 'permanent_delete', 'MySQL test product permanently removed', $admin);
$s->manageCatalogItem('category', $category['id'], 'hide', 'MySQL test category hidden', $admin);
$s->manageCatalogItem('category', $category['id'], 'permanent_delete', 'MySQL test category permanently removed', $admin);
if ($s->product($product['id']) !== null || $s->category($category['id']) !== null) throw new RuntimeException('Deleted catalog records were not persisted');
if ((int) $pdo->query("SELECT COUNT(*) FROM sg_catalog_events WHERE JSON_UNQUOTE(JSON_EXTRACT(document, '$.reason')) LIKE 'MySQL test %'")->fetchColumn() < 4) throw new RuntimeException('Catalog action reasons were not persisted');
echo "MySQL import, checkout, stock rollback, cancellation, wishlist, order history, and recoverable catalog deletion passed\n";
