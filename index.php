<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/views.php';
require_once __DIR__ . '/app/features.php';
require_once __DIR__ . '/app/admin.php';
require_once __DIR__ . '/app/routes.php';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['page'] ?? '') === 'search') {
    $q = mb_substr((string) ($_GET['q'] ?? ''), 0, 100);
    json_response(['items' => array_map(static fn(array $p): array => ['name' => $p['name'], 'price' => money($p['price']), 'url' => url('product', ['id' => $p['id']])], array_slice(store()->products($q), 0, 8))]);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['page'] ?? '') === 'cart-data') json_response(cart_response());

if (($_GET['page'] ?? '') === 'media' && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    image_uploads()->serve(is_string($_GET['image'] ?? null) ? $_GET['image'] : '');
}

function post_return_page(string $fallback = 'home'): never
{
    $allowed = ['home', 'shop', 'cart', 'checkout', 'account', 'admin', 'delivery', 'login', 'register', 'profile', 'product'];
    $page = (string) ($_POST['return_page'] ?? $fallback);
    $page = in_array($page, $allowed, true) ? $page : $fallback;
    $parameters = [];
    if ($page === 'product') $parameters['id'] = (int) ($_POST['product_id'] ?? 0);
    if ($page === 'admin' && !empty($_POST['return_tab'])) {
        $parameters['tab'] = preg_replace('/[^a-z]/', '', (string) $_POST['return_tab']);
        if ($parameters['tab'] === 'finance') {
            foreach (['finance_period', 'finance_date'] as $key) if (is_string($_POST[$key] ?? null)) $parameters[$key] = mb_substr($_POST[$key], 0, 10);
        }
    }
    redirect($page, $parameters);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $uploadedImage = null;
    $heroOrbitUploads = [];

    try {
        switch ($action) {
            case 'pay_order':
                $link = store()->paymentLink((int) ($_POST['order_id'] ?? 0), require_login());
                header('Location: ' . $link, true, 303); exit;
            case 'verify_payment':
                store()->verifyPayment((int) ($_POST['order_id'] ?? 0), require_login());
                flash('success', 'Payment confirmed by Razorpay.');
                redirect('invoice', ['id' => (int) $_POST['order_id']]);
            case 'export_orders':
                require_role('admin');
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="orders.csv"');
                $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Order', 'Customer', 'Email', 'Status', 'Payment', 'Total INR', 'Created', 'Recipient', 'Phone', 'Address', 'City', 'PIN', 'Items'], ',', '"', '');
                foreach (store()->allOrders() as $order) {
                    $row = [$order['number'], $order['customer_name'], $order['customer_email'], $order['status'], $order['payment_status'], $order['grand_total'], $order['created_at'], $order['address']['recipient'] ?? '', $order['address']['phone'] ?? '', $order['address']['line1'] ?? '', $order['address']['city'] ?? '', $order['address']['postal_code'] ?? '', implode('; ', array_map(static fn(array $line): string => $line['sku'] . ' x ' . $line['quantity'], $order['lines']))];
                    $row = array_map(static fn($v) => preg_match('/^[\s]*[=+@-]/u', (string) $v) ? "'" . $v : $v, $row);
                    fputcsv($out, $row, ',', '"', '');
                }
                fclose($out); exit;
            case 'export_customer':
                require_role('admin');
                $customer = store()->customerDirectoryRecord((int) ($_POST['customer_id'] ?? 0));
                if (!$customer) throw new RuntimeException('Customer account not found.');
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="customer-' . $customer['id'] . '.csv"');
                $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['User ID', 'Name', 'Email', 'Phone', 'Account status', 'Total orders', 'Address recipient', 'Address phone', 'Street', 'City', 'Postal code', 'Last order', 'Last order number'], ',', '"', '');
                $addresses = $customer['addresses'] ?: [[
                    'recipient' => '', 'phone' => '', 'street' => '', 'city' => '', 'postal_code' => '',
                    'last_order_at' => '', 'order_number' => '',
                ]];
                foreach ($addresses as $address) {
                    $row = [$customer['id'], $customer['name'], $customer['email'], $customer['phone'], $customer['is_active'] ? 'Active' : 'Deactivated', $customer['total_orders'],
                        $address['recipient'], $address['phone'], $address['street'], $address['city'], $address['postal_code'], $address['last_order_at'], $address['order_number']];
                    $row = array_map(static fn($value) => preg_match('/^[\s]*[=+@-]/u', (string) $value) ? "'" . $value : $value, $row);
                    fputcsv($out, $row, ',', '"', '');
                }
                fclose($out); exit;
            case 'export_customers':
                require_role('admin');
                $customers = store()->customerDirectory();
                if (($_POST['export_all'] ?? '') !== '1') {
                    $rawIds = $_POST['customer_ids'] ?? [];
                    if (!is_array($rawIds) || $rawIds === []) throw new RuntimeException('Select at least one customer to export.');
                    $customerIds = [];
                    foreach ($rawIds as $rawId) {
                        $customerId = filter_var($rawId, FILTER_VALIDATE_INT);
                        if ($customerId === false || $customerId < 1 || in_array($customerId, $customerIds, true)) {
                            throw new RuntimeException('Choose valid customer accounts to export.');
                        }
                        $customerIds[] = $customerId;
                    }
                    $customers = array_values(array_filter($customers, static fn(array $customer): bool => in_array($customer['id'], $customerIds, true)));
                    if (count($customers) !== count($customerIds)) throw new RuntimeException('One or more selected customer accounts were not found.');
                }
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . (($_POST['export_all'] ?? '') === '1' ? 'customers.csv' : 'selected-customers.csv') . '"');
                $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['User ID', 'Name', 'Email', 'Phone', 'Account status', 'Total orders', 'Address recipient', 'Address phone', 'Street', 'City', 'Postal code', 'Last order', 'Last order number'], ',', '"', '');
                foreach ($customers as $customer) {
                    $addresses = $customer['addresses'] ?: [[
                        'recipient' => '', 'phone' => '', 'street' => '', 'city' => '', 'postal_code' => '',
                        'last_order_at' => '', 'order_number' => '',
                    ]];
                    foreach ($addresses as $address) {
                        $row = [$customer['id'], $customer['name'], $customer['email'], $customer['phone'], $customer['is_active'] ? 'Active' : 'Deactivated',
                            $customer['total_orders'], $address['recipient'], $address['phone'], $address['street'], $address['city'], $address['postal_code'], $address['last_order_at'], $address['order_number']];
                        $row = array_map(static fn($value) => preg_match('/^[\s]*[=+@-]/u', (string) $value) ? "'" . $value : $value, $row);
                        fputcsv($out, $row, ',', '"', '');
                    }
                }
                fclose($out); exit;
            case 'manage_customer_access':
                $actor = require_role('admin');
                $customer = store()->manageCustomerAccess((int) ($_POST['customer_id'] ?? 0), (string) ($_POST['operation'] ?? ''), (string) ($_POST['reason'] ?? ''), $actor);
                flash('success', $customer['name'] . '’s account is now ' . ($customer['is_active'] ? 'active.' : 'deactivated.'));
                redirect('admin', ['tab' => 'customers']);
            case 'wishlist':
                $saved = store()->toggleWishlist(require_login(), (int) ($_POST['product_id'] ?? 0));
                if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') json_response(['saved' => $saved]);
                redirect('wishlist');
            case 'add_to_cart':
                $product = store()->product((int) ($_POST['product_id'] ?? 0));
                $quantity = max(1, (int) ($_POST['quantity'] ?? 1));
                if (!$product || !$product['is_active']) {
                    throw new RuntimeException('That product is no longer available.');
                }
                if ($product['stock'] <= 0) {
                    throw new RuntimeException($product['name'] . ' is currently out of stock.');
                }
                $cart = cart();
                $currentQuantity = (int) ($cart[$product['id']] ?? 0);
                $cart[$product['id']] = min((int) $product['stock'], $currentQuantity + $quantity);
                set_cart($cart);
                if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') json_response(cart_response());
                flash('success', $product['name'] . ' was added to your cart.');
                post_return_page('shop');

            case 'update_cart':
                $cart = cart();
                if (!empty($_POST['remove_id'])) {
                    unset($cart[(int) $_POST['remove_id']]);
                    flash('success', 'Item removed from your cart.');
                } else {
                    foreach ((array) ($_POST['quantity'] ?? []) as $productId => $quantity) {
                        $product = store()->product((int) $productId);
                        if (!$product) {
                            unset($cart[(int) $productId]);
                            continue;
                        }
                        $cart[(int) $productId] = min(max(0, (int) $quantity), (int) $product['stock']);
                    }
                    flash('success', 'Your cart quantities are up to date.');
                }
                set_cart($cart);
                post_return_page('cart');

            case 'login':
                $email = (string) ($_POST['email'] ?? '');
                $password = (string) ($_POST['password'] ?? '');
                $authentication = store()->authenticateWithNotice($email, $password);
                $user = $authentication['user'];
                if (!$user) {
                    $deactivatedNotice = $authentication['notice'];
                    if ($deactivatedNotice !== null) throw new RuntimeException($deactivatedNotice);
                    throw new RuntimeException('We could not match that email and password.');
                }
                login_user($user);
                flash('success', 'Welcome back, ' . explode(' ', $user['name'])[0] . '.');
                $next = (string) ($_POST['next'] ?? '');
                $allowedNext = ['home', 'shop', 'cart', 'checkout', 'account', 'admin', 'delivery'];
                if ($user['role'] === 'admin') {
                    redirect('admin');
                }
                if ($user['role'] === 'delivery') {
                    redirect(in_array($next, ['home', 'shop', 'cart', 'checkout', 'account', 'profile'], true) ? $next : 'delivery');
                }
                redirect(in_array($next, $allowedNext, true) ? $next : 'account');

            case 'register':
                $name = trim((string) ($_POST['name'] ?? ''));
                $email = trim((string) ($_POST['email'] ?? ''));
                $phone = trim((string) ($_POST['phone'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                if (preg_match('/^[a-zA-Z\s]{3,50}$/D', $name) !== 1
                    || !filter_var($email, FILTER_VALIDATE_EMAIL)
                    || preg_match('/^[6-9][0-9]{9}$/D', $phone) !== 1
                    || mb_strlen($password) < 8) {
                    throw new RuntimeException('Use an alphabetic name, a valid 10-digit Indian mobile number, and an 8-character password.');
                }
                $user = store()->register(compact('name', 'email', 'phone', 'password'));
                login_user($user);
                flash('success', 'Your player profile is ready. Welcome to ' . shop_name() . '!');
                redirect('account');

            case 'logout':
                logout_user();
                flash('success', 'You have been signed out safely.');
                redirect('home');

            case 'checkout':
                $user = require_shopper();
                $fulfillmentType = ($_POST['fulfillment_type'] ?? 'delivery') === 'store_pickup' ? 'store_pickup' : 'delivery';
                $requiredFields = $fulfillmentType === 'store_pickup' ? ['recipient', 'phone'] : ['recipient', 'phone', 'address', 'city', 'postal_code'];
                foreach ($requiredFields as $field) {
                    if (trim((string) ($_POST[$field] ?? '')) === '') {
                        throw new RuntimeException('Please complete the delivery details before placing your order.');
                    }
                }
                if ($fulfillmentType === 'delivery' && !preg_match('/^[1-9][0-9]{5}$/', (string) $_POST['postal_code'])) {
                    throw new RuntimeException('Please enter a valid 6-digit PIN code.');
                }
                $order = store()->createOrder($user, cart(), array_replace($_POST, ['fulfillment_type' => $fulfillmentType]));
                set_cart([]);
                $_SESSION['last_order_id'] = $order['id'];
                flash('success', 'Order ' . $order['number'] . ' is confirmed. Your receipt is ready.');
                redirect('invoice', ['id' => $order['id']]);

            case 'assign_delivery':
                $actor = require_role('admin');
                $partnerId = (int) ($_POST['delivery_partner_id'] ?? 0);
                if (!$partnerId) {
                    throw new RuntimeException('Choose a delivery partner before assigning the order.');
                }
                $order = store()->assignDelivery((int) ($_POST['order_id'] ?? 0), $partnerId, $actor);
                flash('success', $order['number'] . ' was assigned for delivery.');
                post_return_page('admin');

            case 'update_order_status':
                $actor = require_login();
                if (!in_array($actor['role'], ['admin', 'delivery'], true)) {
                    throw new RuntimeException('Only the store team can update delivery statuses.');
                }
                $order = store()->updateOrderStatus(
                    (int) ($_POST['order_id'] ?? 0),
                    (string) ($_POST['status'] ?? ''),
                    $actor,
                    trim((string) ($_POST['note'] ?? '')),
                    trim((string) ($_POST['verification_code'] ?? ''))
                );
                flash('success', $order['number'] . ' is now ' . status_label($order['status']) . '.');
                post_return_page($actor['role'] === 'delivery' ? 'delivery' : 'admin');

            case 'save_product':
                require_role('admin');
                foreach (['name', 'sku', 'brand', 'description'] as $field) {
                    if (trim((string) ($_POST[$field] ?? '')) === '') {
                        throw new RuntimeException('Complete every product field before saving.');
                    }
                }
                if ((float) ($_POST['price'] ?? -1) < 0 || (float) ($_POST['cost'] ?? -1) < 0) {
                    throw new RuntimeException('Prices and costs cannot be negative.');
                }
                $attributes = $_POST;
                unset($attributes['image_path']);
                $uploadedImage = image_uploads()->receive('product_photo');
                if ($uploadedImage !== null) {
                    $attributes['image_path'] = $uploadedImage;
                } elseif (isset($_POST['default_photo'])) {
                    $attributes['image_path'] = null;
                }
                $product = store()->saveProduct($attributes);
                flash('success', $product['name'] . ' has been saved to the catalog.');
                post_return_page('admin');

            case 'manage_catalog_item':
                $actor = require_role('admin');
                $type = (string) ($_POST['item_type'] ?? '');
                $operation = (string) ($_POST['operation'] ?? '');
                $item = store()->manageCatalogItem($type, (int) ($_POST['item_id'] ?? 0), $operation, (string) ($_POST['reason'] ?? ''), $actor);
                $message = match ($operation) {
                    'hide' => $item['name'] . ' is now hidden from the storefront.',
                    'unhide' => $item['name'] . ' is visible in the storefront again.',
                    'permanent_delete' => $item['name'] . ' was permanently deleted.',
                };
                flash('success', $message);
                redirect('admin', ['tab' => $type === 'category' ? 'categories' : 'products']);

            case 'adjust_stock':
                $actor = require_role('admin');
                $delta = (int) ($_POST['delta'] ?? 0);
                if ($delta === 0) {
                    throw new RuntimeException('Enter a non-zero stock adjustment.');
                }
                $product = store()->adjustStock((int) ($_POST['product_id'] ?? 0), $delta, (string) ($_POST['note'] ?? ''), $actor);
                flash('success', $product['name'] . ' now has ' . $product['stock'] . ' unit(s) in stock.');
                post_return_page('admin');

            case 'save_category':
                $actor = require_role('admin');
                $attributes = $_POST;
                unset($attributes['image_path']);
                $uploadedImage = image_uploads()->receive('category_photo');
                if ($uploadedImage !== null) $attributes['image_path'] = $uploadedImage;
                elseif (isset($_POST['default_photo'])) $attributes['image_path'] = null;
                store()->saveCategory($attributes, $actor);
                flash('success', 'Category saved. You can now add gear to this category.');
                redirect('admin', ['tab' => 'categories']);

            case 'save_serviceable_pincode':
                $actor = require_role('admin');
                store()->saveServiceablePincode($_POST, $actor);
                flash('success', 'Delivery PIN code saved.');
                redirect('admin', ['tab' => 'settings']);

            case 'toggle_serviceable_pincode':
                $actor = require_role('admin');
                store()->togglePincode((string) ($_POST['pincode'] ?? ''), $actor);
                flash('success', 'Delivery PIN code status updated.');
                redirect('admin', ['tab' => 'settings']);

            case 'remove_serviceable_pincode':
                $actor = require_role('admin');
                store()->removePincode((string) ($_POST['pincode'] ?? ''), $actor);
                flash('success', 'Delivery PIN code removed.');
                redirect('admin', ['tab' => 'settings']);

            case 'request_return':
                $actor = require_role('customer');
                store()->requestReturn((int) ($_POST['order_id'] ?? 0), $actor);
                flash('success', 'Your return request has been submitted.');
                redirect('account');

            case 'update_return_status':
                $actor = require_role('admin');
                store()->updateReturnStatus((int) ($_POST['order_id'] ?? 0), (string) ($_POST['return_status'] ?? ''), $actor);
                flash('success', 'Return status updated.');
                redirect('admin', ['tab' => 'orders']);

            case 'mark_pickup_collected':
                $actor = require_role('admin');
                store()->markPickupCollected((int) ($_POST['order_id'] ?? 0), $actor);
                flash('success', 'Order marked as collected from the store.');
                redirect('admin', ['tab' => 'orders']);

            case 'update_admin_profile':
                $actor = require_role('admin');
                $updated = store()->updateAdminProfile($_POST, $actor);
                $_SESSION['auth_version'] = (int) ($updated['auth_version'] ?? 0);
                flash('success', 'Your administrator profile has been updated.');
                redirect('profile');

            case 'create_admin':
                $actor = require_role('admin');
                store()->createAdministrator($_POST, $actor);
                flash('success', 'New administrator account created.');
                redirect('admin', ['tab' => 'admins']);

            case 'manage_delivery_partner':
                $actor = require_role('admin');
                store()->manageDeliveryPartner((int) ($_POST['partner_id'] ?? 0), (string) ($_POST['operation'] ?? ''), (string) ($_POST['reason'] ?? ''), $actor);
                flash('success', 'Partner account updated. Any active deliveries are ready for reassignment.');
                redirect('admin', ['tab' => 'partners']);

            case 'update_customer_profile':
                $actor = require_role('customer');
                store()->updateCustomerProfile($_POST, $actor);
                flash('success', 'Your contact details have been updated.');
                redirect('profile');

            case 'change_customer_password':
                $actor = require_role('customer');
                $updated = store()->changeCustomerPassword($_POST, $actor);
                $_SESSION['auth_version'] = (int) ($updated['auth_version'] ?? 0);
                flash('success', 'Your password has been changed.');
                redirect('profile');

            case 'update_delivery_partner':
                $actor = require_role('admin');
                $partner = store()->updateDeliveryPartner((int) ($_POST['partner_id'] ?? 0), $_POST, $actor);
                flash('success', 'Contact details updated for ' . $partner['name'] . '.');
                redirect('admin', ['tab' => 'partners']);

            case 'set_demo_access':
                $actor = require_role('admin');
                store()->saveBranding(['demo_access' => (string) ($_POST['demo_access'] ?? '')], $actor);
                flash('success', 'Demo access updated.');
                redirect('admin', ['tab' => 'settings']);

            case 'save_branding':
                $actor = require_role('admin');
                $attributes = $_POST;
                unset($attributes['shop_logo']);
                $uploadedImage = image_uploads()->receive('shop_logo_file');
                if ($uploadedImage !== null) {
                    $attributes['shop_logo'] = $uploadedImage;
                } elseif (isset($_POST['default_photo'])) {
                    $attributes['shop_logo'] = null;
                }
                foreach (Branding::HERO_IMAGES as $image) {
                    if (isset($_POST[$image['reset']])) {
                        $attributes[$image['setting']] = null;
                        continue;
                    }
                    $heroImage = image_uploads()->receive($image['upload']);
                    if ($heroImage !== null) {
                        $attributes[$image['setting']] = $heroImage;
                        $heroOrbitUploads[] = $heroImage;
                    }
                }
                store()->saveBranding($attributes, $actor);
                flash('success', 'Shop and homepage settings saved.');
                redirect('admin', ['tab' => 'settings']);

            case 'reset_branding':
                $actor = require_role('admin');
                store()->resetBranding($actor);
                flash('success', 'Default store and homepage settings restored.');
                redirect('admin', ['tab' => 'settings']);

            case 'create_delivery_partner':
                $actor = require_role('admin');
                $partner = store()->createDeliveryPartner($_POST, $actor);
                flash('success', 'Delivery partner account created for ' . $partner['name'] . '.');
                redirect('admin', ['tab' => 'partners']);

            case 'add_income':
                $actor = require_role('admin');
                store()->addIncome($_POST, $actor);
                flash('success', 'External income recorded. Profit has been recalculated.');
                post_return_page('admin');

            case 'update_profile_photo':
                $actor = require_login();
                $uploadedImage = image_uploads()->receive('profile_photo');
                $image = $uploadedImage ?? (isset($_POST['default_photo']) ? null : ($actor['profile_image'] ?? null));
                store()->updateProfileImage($actor, $image);
                flash('success', 'Your profile photo has been saved.');
                redirect('profile');

            case 'add_expense':
                $actor = require_role('admin');
                if ((float) ($_POST['amount'] ?? 0) <= 0) {
                    throw new RuntimeException('Enter an expense amount greater than zero.');
                }
                store()->addExpense($_POST, $actor);
                flash('success', 'Operating expense recorded. Monthly profit has been recalculated.');
                post_return_page('admin');

            default:
                throw new RuntimeException('That action is not available.');
        }
    } catch (Throwable $exception) {
        image_uploads()->discard($uploadedImage);
        foreach ($heroOrbitUploads as $heroOrbitUpload) image_uploads()->discard($heroOrbitUpload);
        if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') json_response(['error' => 'Unable to complete this action. Refresh and try again.'], 400);
        if (!$exception instanceof RuntimeException || $exception instanceof JsonException || $exception instanceof PDOException) {
            error_log((string) $exception);
            flash('error', 'We could not save your changes. Please try again.');
        } else {
            flash('error', $exception->getMessage());
        }
        post_return_page(match ($action) { 'login' => 'login', 'register' => 'register', 'checkout' => 'checkout', 'update_customer_profile' => 'profile', 'change_customer_password' => 'profile', 'update_delivery_partner' => 'admin', 'set_demo_access' => 'admin', 'save_branding' => 'admin', 'reset_branding' => 'admin', 'create_delivery_partner' => 'admin', 'add_income' => 'admin', 'update_profile_photo' => 'profile', 'request_return' => 'account', 'save_serviceable_pincode' => 'admin', 'toggle_serviceable_pincode' => 'admin', 'remove_serviceable_pincode' => 'admin', 'update_return_status' => 'admin', 'mark_pickup_collected' => 'admin', 'manage_customer_access' => 'admin', 'manage_catalog_item' => 'admin', 'export_customer' => 'admin', 'export_customers' => 'admin', default => 'home' });
    }
}

$page = (string) ($_GET['page'] ?? 'home');
$allowedPages = ['product', 'wishlist', 'home', 'shop', 'cart', 'checkout', 'login', 'register', 'account', 'invoice', 'admin', 'delivery', 'profile'];
if (!in_array($page, $allowedPages, true)) {
    $page = 'home';
}

switch ($page) {
    case 'product':
        $product = store()->publicProduct((int) ($_GET['id'] ?? 0));
        if (!$product) { http_response_code(404); exit('Product not found'); }
        $GLOBALS['og_image'] = !empty($product['image_path']) ? url('media', ['image' => $product['image_path']]) : (equipment_asset($product['visual']) ?? '/assets/images/gear.svg');
        render_header($product['name'], 'product');
        echo '<section class="content-section"><div class="product-grid">'; render_product_card($product); echo '</div></section>'; break;
    case 'wishlist':
        $user = require_login(); render_header('Your wishlist', 'wishlist');
        echo '<section class="content-section"><h1>Your wishlist</h1><div class="product-grid">';
        $saved = store()->wishlist($user['id']);
        foreach (store()->products() as $product) if (in_array((int) $product['id'], $saved, true)) render_product_card($product);
        if (!$saved) echo '<p>Save your favourite gear from the shop.</p>';
        echo '</div></section>'; break;
    case 'home':
        render_header('Sport equipment for every orbit', 'home');
        render_home();
        break;
    case 'shop':
        render_header('Shop equipment', 'shop');
        render_shop();
        break;
    case 'cart':
        render_header('Your cart', 'cart');
        render_cart_page();
        break;
    case 'checkout':
        $user = require_shopper();
        if (store()->cartDetails(cart())['items'] === []) {
            flash('warning', 'Add something to your cart before checking out.');
            redirect('cart');
        }
        render_header('Checkout', 'checkout');
        render_checkout_page($user);
        break;
    case 'login':
        if (current_user()) {
            redirect(current_user()['role'] === 'admin' ? 'admin' : (current_user()['role'] === 'delivery' ? 'delivery' : 'account'));
        }
        render_header('Sign in', 'login');
        render_login_page();
        break;
    case 'register':
        if (current_user()) {
            redirect('account');
        }
        render_header('Create your account', 'register');
        render_register_page();
        break;
    case 'account':
        $user = require_shopper();
        render_header('My player profile', 'account');
        render_account_page($user);
        break;
    case 'profile':
        $user = require_login();
        render_header('Your profile', 'profile');
        render_profile_page($user);
        break;
    case 'invoice':
        $user = require_login();
        $order = store()->order((int) ($_GET['id'] ?? ($_SESSION['last_order_id'] ?? 0)));
        if (!$order || !can_view_order($order, $user)) {
            flash('error', 'That order record is not available for your account.');
            redirect($user['role'] === 'admin' ? 'admin' : ($user['role'] === 'delivery' ? 'delivery' : 'account'));
        }
        render_header('Order receipt ' . $order['number'], 'invoice');
        render_invoice_page($order, isset($_GET['track']));
        break;
    case 'admin':
        $user = require_role('admin');
        render_header('Admin control room', 'admin');
        render_admin_page($user);
        break;
    case 'delivery':
        $user = require_role('delivery');
        render_header('Delivery partner hub', 'delivery');
        render_delivery_page($user);
        break;
}

render_footer();
