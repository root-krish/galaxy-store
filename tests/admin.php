<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$path = sys_get_temp_dir() . '/galaxy-admin-' . bin2hex(random_bytes(8)) . '.json';
$rateLimitPath = $path . '-rate-limit.json';
$repository = new Store($path);
$checks = 0;
function verify(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function denied(callable $callback, string $message): void {
    try { $callback(); } catch (RuntimeException) { verify(true, $message); return; }
    throw new RuntimeException($message);
}
try {
    verify(time_of_day_greeting(0) === 'Keep going' && time_of_day_greeting(1) === 'Keep going'
        && time_of_day_greeting(4) === 'Keep going' && time_of_day_greeting(5) === 'Good morning'
        && time_of_day_greeting(11) === 'Good morning' && time_of_day_greeting(12) === 'Good afternoon'
        && time_of_day_greeting(16) === 'Good afternoon' && time_of_day_greeting(17) === 'Good evening'
        && time_of_day_greeting(23) === 'Good evening',
        'Admin greeting follows local time, including overnight hours');
    $admin = $repository->user(1); $customer = $repository->user(2); $courier = $repository->user(3);
    $account = ['name' => 'Second Admin', 'email' => 'SECOND@example.com', 'phone' => '9876543210', 'password' => 'Second@123', 'role' => 'customer'];
    foreach ([$customer, $courier, ['id' => 999, 'role' => 'admin'], array_replace($customer, ['role' => 'admin'])] as $actor) denied(fn() => $repository->createAdministrator($account, $actor), 'Only persisted active admins may create administrators');
    $second = $repository->createAdministrator($account, $admin);
    verify($second['role'] === 'admin' && $second['email'] === 'second@example.com' && $second['created_by'] === 1, 'Admin creates another admin with normalized details');
    verify(count($repository->administrators()) === 2 && $repository->authenticate('second@example.com', 'Second@123')['id'] === $second['id'], 'New admin can sign in and is listed');
    denied(fn() => $repository->createAdministrator($account, $admin), 'Duplicate admin email rejected');
    $profile = ['name' => 'Admin Updated', 'email' => 'updated.admin@example.com', 'phone' => '9876543210', 'id' => $second['id'], 'role' => 'delivery'];
    denied(fn() => $repository->updateAdminProfile($profile, $customer), 'Customers cannot update an admin profile');
    denied(fn() => $repository->updateAdminProfile($profile, $courier), 'Couriers cannot update an admin profile');
    $updated = $repository->updateAdminProfile($profile, $admin);
    verify($updated['id'] === 1 && $updated['role'] === 'admin' && $repository->user($second['id'])['name'] === 'Second Admin', 'Admin profile targets own account and preserves roles');
    verify($repository->authenticate('updated.admin@example.com', 'Admin@123')['id'] === 1, 'Admin email change updates sign in');
    denied(fn() => $repository->updateAdminProfile(array_replace($profile, ['email' => $second['email']]), $admin), 'Admin email must be unique');
    denied(fn() => $repository->updateAdminProfile($profile + ['password' => 'Changed@123', 'current_password' => 'wrong'], $admin), 'Current password is required to change admin password');
    verify($repository->authenticate('updated.admin@example.com', 'Admin@123') !== null, 'Rejected password change preserves current password');
    $updated = $repository->updateAdminProfile($profile + ['password' => 'Changed@123', 'current_password' => 'Admin@123'], $admin);
    verify($repository->authenticate('updated.admin@example.com', 'Changed@123') !== null && $updated['auth_version'] === 1, 'Admin can change own password and revoke other sessions');

    $customerRecord = $repository->customerDirectoryRecord(2);
    verify($customerRecord['id'] === 2 && $customerRecord['email'] === $customer['email']
        && count($customerRecord['addresses']) === 1 && $customerRecord['addresses'][0]['order_count'] === 2
        && $customerRecord['total_orders'] === 2,
        'Customer directory includes profile details, total orders, and deduplicated order addresses');
    verify(count($repository->customerDirectory($customer['email'])) === 1
        && count($repository->customerDirectory($customerRecord['addresses'][0]['order_number'])) === 1
        && $repository->customerDirectory('no matching customer') === [],
        'Customer directory search matches profile and order details');
    verify($repository->customerDirectoryRecord(1) === null, 'Customer export lookup excludes administrator accounts');
    denied(fn() => $repository->manageCustomerAccess(2, 'deactivate', 'Access review needed', $customer), 'Customer access management is admin only');
    denied(fn() => $repository->manageCustomerAccess(2, 'deactivate', '', $second), 'Customer deactivation requires a reason');
    denied(fn() => $repository->manageCustomerAccess(2, 'deactivate', 'bad', $second), 'Customer deactivation reason must meet its minimum length');
    $customerReason = 'Account details require verification';
    $deactivatedCustomer = $repository->manageCustomerAccess(2, 'deactivate', $customerReason, $second);
    $deactivationNotice = $repository->authenticateWithNotice($customer['email'], 'Customer@123')['notice'];
    $wrongPasswordNotice = $repository->authenticateWithNotice($customer['email'], 'wrong-password')['notice'];
    verify(!$deactivatedCustomer['is_active'] && $deactivatedCustomer['account_reason'] === $customerReason
        && end($deactivatedCustomer['account_events'])['reason'] === $customerReason
        && $repository->authenticate($customer['email'], 'Customer@123') === null
        && $deactivationNotice !== null && str_contains($deactivationNotice, $customerReason)
        && $wrongPasswordNotice === null,
        'Deactivation blocks sign-in and reveals the saved reason only after password verification');
    $reactivatedCustomer = $repository->manageCustomerAccess(2, 'activate', '', $second);
    verify($reactivatedCustomer['is_active'] && $reactivatedCustomer['auth_version'] === $deactivatedCustomer['auth_version'] + 1
        && $reactivatedCustomer['account_reason'] === '' && $repository->authenticate($customer['email'], 'Customer@123') !== null, 'Reactivating a customer restores sign-in and invalidates prior sessions');

    $attributes = ['name' => 'Swimming', 'icon' => '🏊', 'color' => 'blue'];
    foreach ([$customer, $courier] as $actor) denied(fn() => $repository->saveCategory($attributes, $actor), 'Category management is admin only');
    $category = $repository->saveCategory($attributes, $second);
    verify(count($repository->categories()) === 6 && $category['icon'] === '🏊', 'New category and icon persist');
    denied(fn() => $repository->saveCategory(array_replace($attributes, ['name' => 'swimming']), $admin), 'Category names are unique without case sensitivity');
    foreach ([['name' => ''], ['icon' => '<script>'], ['color' => 'red;evil'], ['image_path' => '../secret.php'], ['id' => 999]] as $invalid) denied(fn() => $repository->saveCategory(array_replace($attributes, $invalid), $admin), 'Invalid category input rejected atomically');
    $image = str_repeat('b', 32) . '.png';
    $repository->saveCategory($category + ['unused' => true], $admin);
    $repository->saveCategory(array_replace($category, ['image_path' => $image, 'name' => 'Water Sports']), $admin);
    $repository->saveCategory(array_replace($attributes, ['id' => $category['id'], 'name' => 'Water Sports']), $admin);
    verify($repository->category($category['id'])['image_path'] === $image, 'Editing a category without a photo preserves the photo');
    $repository->saveCategory(array_replace($category, ['image_path' => null]), $admin);
    verify($repository->category($category['id'])['image_path'] === null, 'Category photo can be reset to its icon');
    $gear = array_replace($repository->product(1), ['id' => 0, 'sku' => 'SWIM-001', 'name' => 'Swimming goggles', 'category_id' => $category['id'], 'visual' => '🏊', 'image_path' => $image, 'stock' => 10]);
    $product = $repository->saveProduct($gear);
    verify($repository->products(null, $category['id'])[0]['id'] === $product['id'] && $product['visual'] === '🏊', 'New gear uses newly created category and custom icon');
    denied(fn() => $repository->manageCatalogItem('product', $product['id'], 'hide', 'No permission here', $customer), 'Only admins can hide catalog items');
    denied(fn() => $repository->manageCatalogItem('product', $product['id'], 'hide', '', $admin), 'Catalog changes require a reason');
    denied(fn() => $repository->manageCatalogItem('product', $product['id'], 'unknown', 'Invalid operation', $admin), 'Catalog actions are explicitly allow-listed');
    denied(fn() => $repository->manageCatalogItem('product', $product['id'], 'permanent_delete', 'Skip the archive', $admin), 'Permanent deletion requires the item to be hidden first');
    $hiddenCategory = $repository->manageCatalogItem('category', $category['id'], 'hide', 'Seasonal range paused', $admin);
    verify(!$hiddenCategory['is_active'] && !in_array($category['id'], array_column($repository->categories(), 'id'), true)
        && $repository->products(null, $category['id']) === [], 'Hiding a category removes its products from the storefront');
    verify($repository->publicProduct($product['id']) === null, 'Products assigned to a hidden category cannot be opened directly');
    denied(fn() => $repository->toggleWishlist($customer, $product['id']), 'Products in hidden categories cannot be added to a wishlist');
    denied(fn() => $repository->createOrder($customer, [$product['id'] => 1], ['recipient' => 'Ananya Roy', 'phone' => '9876543210', 'address' => '18 Lake View Road', 'city' => 'Kolkata', 'postal_code' => '700029', 'payment_method' => 'cod']), 'Products in hidden categories cannot be checked out');
    denied(fn() => $repository->manageCatalogItem('category', $category['id'], 'permanent_delete', 'Remove category', $admin), 'Category deletion is blocked while products reference it');
    $hiddenCategory = $repository->saveCategory(array_replace($hiddenCategory, ['name' => 'Water Sports Archive']), $admin);
    verify(!$hiddenCategory['is_active'], 'Editing a hidden category preserves its hidden state');
    $repository->manageCatalogItem('category', $category['id'], 'unhide', 'Seasonal range restored', $admin);
    $hiddenProduct = $repository->manageCatalogItem('product', $product['id'], 'hide', 'Discontinued colorway', $admin);
    verify(!$hiddenProduct['is_active'] && $repository->publicProduct($product['id']) === null
        && count(array_filter($repository->catalogProducts(true), static fn(array $item): bool => (int) $item['id'] === (int) $product['id'])) === 1,
        'Hidden products disappear from public lookup but remain in the admin archive');
    $repository->saveProduct(array_replace($hiddenProduct, ['name' => 'Swimming goggles updated']));
    verify(!$repository->product($product['id'])['is_active'], 'Editing a hidden product preserves its archive state');
    denied(fn() => $repository->manageCatalogItem('product', 5, 'hide', 'Hide active item', $customer), 'Non-admins cannot hide products');
    $repository->manageCatalogItem('product', 5, 'hide', 'Temporarily unavailable', $admin);
    denied(fn() => $repository->manageCatalogItem('product', 5, 'permanent_delete', 'Remove from catalog', $admin), 'Products in active orders cannot be permanently deleted');
    $repository->manageCatalogItem('product', 5, 'unhide', 'Product restored', $admin);
    $deletedProduct = $repository->manageCatalogItem('product', $product['id'], 'permanent_delete', 'Product discontinued permanently', $admin);
    verify($deletedProduct['name'] === 'Swimming goggles updated' && $repository->product($product['id']) === null,
        'Hidden products can be permanently deleted with a reason');
    $repository->manageCatalogItem('category', $category['id'], 'hide', 'Collection retired', $admin);
    $repository->manageCatalogItem('category', $category['id'], 'permanent_delete', 'Collection removed permanently', $admin);
    verify($repository->category($category['id']) === null, 'An empty hidden category can be permanently deleted');
    $repository->manageCatalogItem('product', 6, 'hide', 'Old product retired', $admin);
    $repository->manageCatalogItem('product', 6, 'permanent_delete', 'Old product removed permanently', $admin);
    verify($repository->product(6) === null && $repository->order(1)['lines'][1]['product_id'] === null
        && $repository->order(1)['lines'][1]['name'] === 'Pulse Flex Yoga Mat', 'Permanent product deletion preserves order snapshots and releases product references');
    verify(count(array_filter($repository->catalogEvents(), static fn(array $event): bool => $event['item_type'] === 'product' && $event['item_id'] === 6 && $event['action'] === 'permanent_delete' && $event['reason'] === 'Old product removed permanently')) === 1,
        'Catalog deletion reasons remain in the permanent audit history');
    $emptyCategory = $repository->saveCategory(['name' => 'Archive', 'icon' => '⚽', 'color' => 'lime'], $admin);
    $repository->manageCatalogItem('category', $emptyCategory['id'], 'hide', 'Empty category retired', $admin);
    $repository->manageCatalogItem('category', $emptyCategory['id'], 'unhide', 'Category required again', $admin);
    verify($repository->category($emptyCategory['id'])['is_active'], 'Hidden categories can be restored');

    foreach ([$customer, $courier] as $actor) denied(fn() => $repository->manageDeliveryPartner(3, 'block', 'Missed deliveries', $actor), 'Partner access controls are admin only');
    foreach (['', '  ', 'bad', str_repeat('a', 501)] as $reason) denied(fn() => $repository->manageDeliveryPartner(3, 'block', $reason, $admin), 'Account changes require a proper reason');
    foreach ([1, 2, 999] as $id) denied(fn() => $repository->manageDeliveryPartner($id, 'delete', 'Invalid target', $admin), 'Partner account controls cannot target other roles or unknown accounts');
    $repository->updateOrderStatus(2, 'out_for_delivery', $courier);
    $stock = $repository->product(1)['stock']; $payment = $repository->order(2)['payment_status'];
    $blocked = $repository->manageDeliveryPartner(3, 'block', '  Missed delivery commitments  ', $admin);
    verify(!$blocked['is_active'] && $blocked['account_reason'] === 'Missed delivery commitments', 'Blocking stores a trimmed reason and disables access');
    verify($repository->authenticate($courier['email'], 'Delivery@123') === null && count($repository->deliveryPartners()) === 0, 'Blocked partner cannot sign in or receive assignments');
    verify($repository->order(2)['status'] === 'packed' && $repository->order(2)['delivery_partner_id'] === null, 'In-progress deliveries return to packed for reassignment');
    verify($repository->order(1)['status'] === 'delivered' && $repository->order(1)['delivery_partner_id'] === 3, 'Completed delivery history remains attached to partner');
    verify($repository->product(1)['stock'] === $stock && $repository->order(2)['payment_status'] === $payment, 'Account blocking does not cancel orders, restore stock, or refund');
    denied(fn() => $repository->assignDelivery(2, 3, $admin), 'Blocked partner cannot be assigned');
    denied(fn() => $repository->updateOrderStatus(2, 'delivered', $courier, '', $repository->order(2)['delivery_code']), 'Stale blocked actor cannot update orders');
    denied(fn() => $repository->createOrder($courier, [1 => 1], []), 'Stale blocked actor cannot purchase');
    $restored = $repository->manageDeliveryPartner(3, 'restore', 'Account review completed', $second);
    verify($restored['is_active'] && $restored['auth_version'] > $blocked['auth_version'] && count($restored['account_events']) === 2, 'Restoring access increments session version and retains audit history');
    verify($repository->authenticate($courier['email'], 'Delivery@123') !== null, 'Restored partner can sign in again');
    $repository->assignDelivery(2, 3, $second);
    $deleted = $repository->manageDeliveryPartner(3, 'delete', 'Partner left the delivery team', $second);
    verify(!empty($deleted['deleted_at']) && !$deleted['is_active'] && count($deleted['account_events']) === 3, 'Deleting removes access permanently with reason and audit history');
    verify(count($repository->deliveryPartners()) === 0 && count($repository->deliveryPartners(true)) === 1, 'Deleted partner remains available only in administrative account history');
    verify($repository->order(2)['status'] === 'packed' && $repository->order(1)['delivery_partner_id'] === 3, 'Deleting releases active jobs and retains completed history');
    denied(fn() => $repository->manageDeliveryPartner(3, 'restore', 'Attempt restore deleted', $admin), 'Deleted accounts cannot be restored');
    denied(fn() => $repository->updateDeliveryPartner(3, $profile, $admin), 'Deleted accounts cannot be edited');
    verify($repository->authenticate($courier['email'], 'Delivery@123') === null, 'Deleted partner cannot sign in');

    $custom = ['hero_title' => 'Your next match starts here', 'announcement_text' => '', 'heading_font' => 'modern', 'card_style' => 'square', 'catalogue_columns' => '3', 'show_story' => '0', 'support_email' => 'help@example.com', 'support_phone' => '+91 98765 43210', 'pickup_map_url' => 'https://maps.app.goo.gl/example', 'secondary_color' => '#123abc'];
    $repository->saveBranding($custom, $second);
    verify($repository->settings()['hero_title'] === $custom['hero_title'] && $repository->settings()['show_story'] === '0'
        && $repository->settings()['pickup_map_url'] === $custom['pickup_map_url'], 'Extended website and pickup location settings persist');
    verify(Branding::googleMapsUrl('https://www.google.com/maps/place/Sports+Galaxy') !== null
        && Branding::googleMapsUrl('https://example.com/maps') === null, 'Only HTTPS Google Maps links are accepted');
    verify(str_contains(Branding::cssVariables($repository->settings())['--display'], 'Arial') && Branding::cssVariables($repository->settings())['--violet'] === '#123abc', 'Font and secondary colour generate safe CSS');
    foreach ([['heading_font' => 'url(evil)'], ['card_style' => 'evil'], ['catalogue_columns' => '12'], ['show_story' => 'yes'], ['support_email' => 'bad'], ['support_phone' => 'bad'], ['hero_title' => str_repeat('a', 121)], ['pickup_map_url' => 'javascript:alert(1)'], ['pickup_map_url' => 'https://example.com/maps'], ['secondary_color' => 'red;evil']] as $invalid) denied(fn() => $repository->saveBranding($invalid, $second), 'Invalid customization rejected atomically');
    $repository->resetBranding($second);
    verify($repository->settings()['hero_title'] === Branding::DEFAULTS['hero_title'] && $repository->settings()['show_story'] === '1', 'Reset restores all website options');
    $rateLimitRepository = new Store($rateLimitPath);
    $rateLimitAdmin = $rateLimitRepository->user(1);
    $rateLimitCustomer = $rateLimitRepository->user(2);
    $rateLimitRepository->manageCustomerAccess(2, 'deactivate', 'Account review pending', $rateLimitAdmin);
    $rateLimitRepository->authenticateWithNotice($rateLimitCustomer['email'], 'Customer@123');
    for ($attempt = 0; $attempt < 19; $attempt++) $rateLimitRepository->authenticateWithNotice($rateLimitCustomer['email'], 'wrong-password');
    $rateLimitedAttempt = $rateLimitRepository->authenticateWithNotice($rateLimitCustomer['email'], 'Customer@123');
    verify($rateLimitedAttempt['user'] === null && $rateLimitedAttempt['notice'] === null,
        'Deactivation notices remain protected by the login rate limit');
    echo "Passed $checks administrator checks.\n";
} finally {
    @unlink($path); @unlink($path . '.lock'); @unlink($rateLimitPath); @unlink($rateLimitPath . '.lock');
}
