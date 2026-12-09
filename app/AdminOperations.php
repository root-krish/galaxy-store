<?php
declare(strict_types=1);

trait AdminOperations
{
    public function createAdministrator(array $attributes, array $actor): array
    {
        return $this->createAccount($attributes, 'admin', $actor);
    }

    public function administrators(): array
    {
        return array_values(array_filter($this->read()['users'], static fn(array $user): bool => $user['role'] === 'admin' && $user['is_active']));
    }

    public function updateAdminProfile(array $attributes, array $actor): array
    {
        return $this->write(function (array &$data) use ($attributes, $actor): array {
            $this->requireAdmin($data, $actor);
            $index = $this->findIndex($data['users'], (int) $actor['id']);
            $contact = $this->validatedContact($data, $attributes, (int) $actor['id']);
            $password = (string) ($attributes['password'] ?? '');
            if ($password !== '') {
                if (!password_verify((string) ($attributes['current_password'] ?? ''), $data['users'][$index]['password_hash'])) {
                    throw new RuntimeException('Enter your current password to choose a new password.');
                }
                if (strlen($password) < 8 || strlen($password) > 72) {
                    throw new RuntimeException('Use a new password between 8 and 72 bytes.');
                }
                $contact['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                $contact['auth_version'] = (int) ($data['users'][$index]['auth_version'] ?? 0) + 1;
            }
            $data['users'][$index] = array_replace($data['users'][$index], $contact);
            return $data['users'][$index];
        });
    }

    public function manageDeliveryPartner(int $partnerId, string $operation, string $reason, array $actor): array
    {
        return $this->write(function (array &$data) use ($partnerId, $operation, $reason, $actor): array {
            $this->requireAdmin($data, $actor);
            $index = $this->findIndex($data['users'], $partnerId);
            if ($index === null || $data['users'][$index]['role'] !== 'delivery' || !empty($data['users'][$index]['deleted_at'])) {
                throw new RuntimeException('This delivery partner is unavailable.');
            }
            if (!in_array($operation, ['block', 'restore', 'delete'], true)) {
                throw new RuntimeException('Choose a valid account action.');
            }
            $reason = trim($reason);
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
                throw new RuntimeException('Explain the account action in 5 to 500 characters.');
            }
            $partner =& $data['users'][$index];
            if (($operation === 'block' && !$partner['is_active']) || ($operation === 'restore' && $partner['is_active'])) {
                throw new RuntimeException('This account already has that status.');
            }
            $now = date('Y-m-d H:i:s');
            $partner['is_active'] = $operation === 'restore';
            $partner['auth_version'] = (int) ($partner['auth_version'] ?? 0) + 1;
            $partner['account_reason'] = $reason;
            if ($operation === 'delete') $partner['deleted_at'] = $now;
            $partner['account_events'][] = ['action' => $operation, 'reason' => $reason, 'at' => $now, 'actor' => $actor['name'], 'actor_id' => $actor['id']];
            if ($operation !== 'restore') {
                foreach ($data['orders'] as &$order) {
                    if ((int) ($order['delivery_partner_id'] ?? 0) !== $partnerId || in_array($order['status'], ['delivered', 'cancelled'], true)) continue;
                    $order['delivery_partner_id'] = null;
                    $order['status'] = 'packed';
                    $order['updated_at'] = $now;
                    $order['delivery_events'][] = ['status' => 'packed', 'note' => 'Delivery assignment withdrawn. The store is arranging a new partner.', 'at' => $now, 'actor' => $actor['name']];
                    $this->notify($data, null, 'delivery', 'Reassign ' . $order['number'], 'A delivery partner account was ' . ($operation === 'block' ? 'blocked' : 'deleted') . '. This order is ready for reassignment.');
                }
                unset($order);
            }
            return $partner;
        });
    }

    public function customerDirectory(string $search = ''): array
    {
        $data = $this->read();
        $customers = array_values(array_filter($data['users'], static fn(array $user): bool => $user['role'] === 'customer'));
        usort($customers, static fn(array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
        $entries = array_map(fn(array $customer): array => $this->customerDirectoryEntry($data, $customer), $customers);
        $needle = mb_strtolower(trim($search));
        if ($needle === '') return $entries;
        return array_values(array_filter($entries, static function (array $customer) use ($needle): bool {
            $values = [$customer['id'], $customer['name'], $customer['email'], $customer['phone'], $customer['total_orders'], $customer['account_reason'], $customer['is_active'] ? 'active' : 'deactivated'];
            foreach ($customer['addresses'] as $address) $values = array_merge($values, array_values($address));
            return str_contains(mb_strtolower(implode(' ', array_map('strval', $values))), $needle);
        }));
    }

    public function customerDirectoryRecord(int $customerId): ?array
    {
        $data = $this->read();
        $customer = $this->findById($data['users'], $customerId);
        return $customer && $customer['role'] === 'customer'
            ? $this->customerDirectoryEntry($data, $customer)
            : null;
    }

    private function customerDirectoryEntry(array $data, array $customer): array
    {
        $addresses = [];
        $totalOrders = 0;
        foreach ($data['orders'] as $order) {
            if ((int) $order['user_id'] !== (int) $customer['id']) continue;
            $totalOrders++;
            if (($order['fulfillment_type'] ?? 'delivery') === 'store_pickup') continue;
            $source = $order['address'] ?? [];
            $address = [
                'recipient' => trim((string) ($source['recipient'] ?? '')),
                'phone' => trim((string) ($source['phone'] ?? '')),
                'street' => trim((string) ($source['line1'] ?? '')),
                'city' => trim((string) ($source['city'] ?? '')),
                'postal_code' => trim((string) ($source['postal_code'] ?? '')),
                'last_order_at' => (string) ($order['created_at'] ?? ''),
                'order_number' => (string) ($order['number'] ?? ''),
                'order_count' => 1,
            ];
            if ($address['street'] === '' && $address['city'] === '' && $address['postal_code'] === '') continue;
            $key = mb_strtolower(implode("\x1f", array_slice($address, 0, 5)));
            if (isset($addresses[$key])) {
                $addresses[$key]['order_count']++;
                if ($address['last_order_at'] > $addresses[$key]['last_order_at']) {
                    $addresses[$key]['last_order_at'] = $address['last_order_at'];
                    $addresses[$key]['order_number'] = $address['order_number'];
                }
            } else {
                $addresses[$key] = $address;
            }
        }
        $addresses = array_values($addresses);
        usort($addresses, static fn(array $a, array $b): int => strcmp($b['last_order_at'], $a['last_order_at']));
        return [
            'id' => (int) $customer['id'],
            'name' => (string) $customer['name'],
            'email' => (string) $customer['email'],
            'phone' => (string) $customer['phone'],
            'is_active' => (bool) $customer['is_active'],
            'total_orders' => $totalOrders,
            'account_reason' => (string) ($customer['account_reason'] ?? ''),
            'addresses' => $addresses,
        ];
    }

    public function manageCustomerAccess(int $customerId, string $operation, string $reason, array $actor): array
    {
        return $this->write(function (array &$data) use ($customerId, $operation, $reason, $actor): array {
            $this->requireAdmin($data, $actor);
            $index = $this->findIndex($data['users'], $customerId);
            if ($index === null || $data['users'][$index]['role'] !== 'customer' || !empty($data['users'][$index]['deleted_at'])) {
                throw new RuntimeException('This customer account is unavailable.');
            }
            if (!in_array($operation, ['activate', 'deactivate'], true)) {
                throw new RuntimeException('Choose activate or deactivate for the customer account.');
            }
            $reason = trim($reason);
            if ($operation === 'deactivate' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 500)) {
                throw new RuntimeException('Enter a deactivation reason between 5 and 500 characters.');
            }
            $customer =& $data['users'][$index];
            $activate = $operation === 'activate';
            if ((bool) $customer['is_active'] === $activate) {
                throw new RuntimeException($activate ? 'This customer is already active.' : 'This customer is already deactivated.');
            }
            $now = date('Y-m-d H:i:s');
            $eventAction = $activate ? 'restore' : 'block';
            $eventReason = $activate ? 'Customer account activated by administrator.' : $reason;
            $customer['is_active'] = $activate;
            $customer['auth_version'] = (int) ($customer['auth_version'] ?? 0) + 1;
            $customer['account_reason'] = $activate ? '' : $reason;
            $customer['account_events'] ??= [];
            $customer['account_events'][] = ['action' => $eventAction, 'reason' => $eventReason, 'at' => $now, 'actor' => $actor['name'], 'actor_id' => $actor['id']];
            return $customer;
        });
    }

    public function category(int $id): ?array
    {
        return $this->findById($this->read()['categories'], $id);
    }

    private function validatedIcon(mixed $value): string
    {
        $icon = trim((string) $value);
        if ($icon === '' || mb_strlen($icon) > 16 || preg_match('/[<>\x00-\x1f]/u', $icon)) {
            throw new RuntimeException('Choose an icon or enter a short symbol (up to 16 characters).');
        }
        return $icon;
    }

    public function saveCategory(array $attributes, array $actor): array
    {
        return $this->write(function (array &$data) use ($attributes, $actor): array {
            $this->requireAdmin($data, $actor);
            $id = (int) ($attributes['id'] ?? 0);
            $existing = $id ? $this->findById($data['categories'], $id) : null;
            if ($id && !$existing) throw new RuntimeException('Category not found.');
            $name = trim((string) ($attributes['name'] ?? ''));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) throw new RuntimeException('Use a category name between 2 and 100 characters.');
            foreach ($data['categories'] as $category) {
                if ((int) $category['id'] !== $id && mb_strtolower($category['name']) === mb_strtolower($name)) throw new RuntimeException('That category name already exists.');
            }
            $color = (string) ($attributes['color'] ?? 'lime');
            if (!in_array($color, ['lime', 'violet', 'orange', 'blue', 'pink'], true)) throw new RuntimeException('Choose a category tile colour.');
            $image = array_key_exists('image_path', $attributes) ? $attributes['image_path'] : ($existing['image_path'] ?? null);
            if ($image !== null && (!is_string($image) || !ImageUploads::isValidName($image))) throw new RuntimeException('Choose a valid category photo.');
            $icon = $this->validatedIcon($attributes['icon'] ?? '⚽');
            if (in_array($icon, ['✦', '★', '☆'], true)) throw new RuntimeException('Choose a sport icon instead of a decorative star.');
            $category = array_merge($existing ?? [], [
                'id' => $id ?: $this->nextId($data['categories']),
                'name' => $name,
                'icon' => $icon,
                'color' => $color,
                'image_path' => $image,
                'is_active' => (bool) ($existing['is_active'] ?? true),
                'archived_at' => $existing['archived_at'] ?? null,
                'archive_reason' => $existing['archive_reason'] ?? '',
            ]);
            if ($id) $data['categories'][$this->findIndex($data['categories'], $id)] = $category;
            else $data['categories'][] = $category;
            return $category;
        });
    }

    public function manageCatalogItem(string $type, int $id, string $operation, string $reason, array $actor): array
    {
        return $this->write(function (array &$data) use ($type, $id, $operation, $reason, $actor): array {
            $this->requireAdmin($data, $actor);
            if (!in_array($type, ['product', 'category'], true) || !in_array($operation, ['hide', 'unhide', 'permanent_delete'], true)) {
                throw new RuntimeException('Choose a valid catalog item and action.');
            }
            $reason = trim($reason);
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
                throw new RuntimeException('Enter a reason between 5 and 500 characters for this catalog change.');
            }
            $collection = $type === 'product' ? 'products' : 'categories';
            $index = $this->findIndex($data[$collection], $id);
            if ($index === null) throw new RuntimeException(ucfirst($type) . ' not found.');
            $item =& $data[$collection][$index];
            $itemName = (string) $item['name'];
            $isActive = (bool) ($item['is_active'] ?? true);
            if ($operation === 'hide') {
                if (!$isActive) throw new RuntimeException('This item is already hidden.');
                $item['is_active'] = false;
                $item['archived_at'] = date('Y-m-d H:i:s');
                $item['archive_reason'] = $reason;
            } elseif ($operation === 'unhide') {
                if ($isActive) throw new RuntimeException('This item is already visible.');
                $item['is_active'] = true;
                $item['archived_at'] = null;
                $item['archive_reason'] = '';
            } else {
                if ($isActive) throw new RuntimeException('Hide this item before permanently deleting it.');
                if ($type === 'category') {
                    foreach ($data['products'] as $product) {
                        if ((int) $product['category_id'] === $id) {
                            throw new RuntimeException('Cannot permanently delete a category while products are assigned to it. Reassign or permanently delete those products first.');
                        }
                    }
                } else {
                    foreach ($data['orders'] as $order) {
                        if (in_array($order['status'], ['delivered', 'cancelled'], true)) continue;
                        foreach ($order['lines'] as $line) {
                            if ((int) ($line['product_id'] ?? 0) === $id) {
                                throw new RuntimeException('Cannot permanently delete this product while it is in an active order. Complete or cancel that order first.');
                            }
                        }
                    }
                    foreach ($data['orders'] as &$order) {
                        foreach ($order['lines'] as &$line) {
                            if ((int) ($line['product_id'] ?? 0) === $id) $line['product_id'] = null;
                        }
                    }
                    unset($line, $order);
                    $data['inventory_movements'] ??= [];
                    foreach ($data['inventory_movements'] as &$movement) {
                        if ((int) ($movement['product_id'] ?? 0) === $id) $movement['product_id'] = null;
                    }
                    unset($movement);
                }
                $deletedItem = $item;
                array_splice($data[$collection], $index, 1);
                unset($item);
            }
            $data['catalog_events'] ??= [];
            $data['catalog_events'][] = [
                'id' => $this->nextId($data['catalog_events']),
                'item_type' => $type,
                'item_id' => $id,
                'item_name' => $itemName,
                'action' => $operation,
                'reason' => $reason,
                'actor_id' => (int) $actor['id'],
                'actor' => (string) $actor['name'],
                'created_at' => date('Y-m-d H:i:s'),
            ];
            return $operation === 'permanent_delete' ? $deletedItem : $item;
        });
    }

    public function catalogEvents(int $limit = 50): array
    {
        $events = $this->read()['catalog_events'] ?? [];
        usort($events, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']) ?: ((int) $b['id'] <=> (int) $a['id']));
        return array_slice($events, 0, max(0, min(200, $limit)));
    }

    public function serviceablePincodes(): array
    {
        $data = $this->read();
        $pincodes = $data['serviceable_pincodes'] ?? [];
        usort($pincodes, static fn(array $a, array $b): int => strcmp($a['pincode'], $b['pincode']));
        return $pincodes;
    }

    public function saveServiceablePincode(array $attributes, array $actor): array
    {
        return $this->write(function (array &$data) use ($attributes, $actor): array {
            $this->requireAdmin($data, $actor);
            $pincode = trim((string) ($attributes['pincode'] ?? ''));
            if (preg_match('/^[1-9][0-9]{5}$/D', $pincode) !== 1) {
                throw new RuntimeException('Enter a valid 6-digit PIN code.');
            }
            $status = (string) ($attributes['status'] ?? 'active');
            if (!in_array($status, ['active', 'inactive'], true)) {
                throw new RuntimeException('Choose active or inactive PIN code status.');
            }
            $data['serviceable_pincodes'] ??= [];
            foreach ($data['serviceable_pincodes'] as &$entry) {
                if ($entry['pincode'] === $pincode) {
                    $entry['status'] = $status;
                    $entry['updated_at'] = date('Y-m-d H:i:s');
                    $updatedEntry = $entry;
                    unset($entry);
                    return $updatedEntry;
                }
            }
            unset($entry);
            $entry = ['id' => $this->nextId($data['serviceable_pincodes']), 'pincode' => $pincode, 'status' => $status, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')];
            $data['serviceable_pincodes'][] = $entry;
            return $entry;
        });
    }

    public function togglePincode(string $pincode, array $actor): array
    {
        return $this->write(function (array &$data) use ($pincode, $actor): array {
            $this->requireAdmin($data, $actor);
            $data['serviceable_pincodes'] ??= [];
            foreach ($data['serviceable_pincodes'] as &$entry) {
                if ($entry['pincode'] === $pincode) {
                    $entry['status'] = $entry['status'] === 'active' ? 'inactive' : 'active';
                    $entry['updated_at'] = date('Y-m-d H:i:s');
                    $updatedEntry = $entry;
                    unset($entry);
                    return $updatedEntry;
                }
            }
            unset($entry);
            throw new RuntimeException('PIN code not found.');
        });
    }

    public function removePincode(string $pincode, array $actor): void
    {
        $this->write(function (array &$data) use ($pincode, $actor): void {
            $this->requireAdmin($data, $actor);
            $index = array_search($pincode, array_column($data['serviceable_pincodes'] ?? [], 'pincode'), true);
            if ($index === false) throw new RuntimeException('PIN code not found.');
            array_splice($data['serviceable_pincodes'], $index, 1);
        });
    }
}
