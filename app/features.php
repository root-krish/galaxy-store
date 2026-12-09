<?php
declare(strict_types=1);

function avatar_content(array $user): string
{
    $image = $user['profile_image'] ?? null;
    if (is_string($image) && ImageUploads::isValidName($image)) {
        return '<img src="' . h(url('media', ['image' => $image])) . '" alt="' . h($user['name'] . ' profile photo') . '">';
    }
    return h(mb_strtoupper(mb_substr($user['name'], 0, 1)));
}

function product_visual(array $product): string
{
    $image = $product['image_path'] ?? null;
    if (is_string($image) && ImageUploads::isValidName($image)) {
        return '<img class="product-photo" src="' . h(url('media', ['image' => $image])) . '" alt="' . h($product['name']) . '" loading="lazy">';
    }
    $asset = equipment_asset((string) ($product['visual'] ?? ''));
    return $asset ? '<img class="product-illustration" src="' . h($asset) . '" alt="' . h($product['name']) . '" loading="lazy">' : h($product['visual']);
}

function render_photo_input(string $field, string $label, bool $hasPhoto): void
{
    ?>
    <div class="photo-controls">
        <label><?= h($label) ?><input type="file" name="<?= h($field) ?>" accept="image/jpeg,image/png,image/webp" data-photo-input></label>
        <p class="quiet-copy">JPG, PNG, or WebP up to 2 MB and 4096 × 4096 pixels. Leave empty to keep the current photo or default.</p>
        <img class="photo-preview" data-photo-preview alt="Selected photo preview" hidden>
        <?php if ($hasPhoto): ?>
            <label class="checkbox-label"><input type="checkbox" name="default_photo" value="1"><span>Use the default instead of the current photo</span></label>
        <?php endif; ?>
    </div>
    <?php
}

function render_hero_image_input(array $settings, string $slot, array $image): void
{
    $setting = $image['setting'];
    ?>
    <div class="hero-orbit-image-option">
        <div class="hero-orbit-image-current"><strong><?= h($image['label']) ?></strong><img src="<?= h(Branding::heroImageUrl($settings, $slot)) ?>" alt=""></div>
        <div class="photo-controls">
            <label>Choose a replacement<input type="file" name="<?= h($image['upload']) ?>" accept="image/jpeg,image/png,image/webp" data-photo-input data-reset-field="<?= h($image['reset']) ?>"></label>
            <p class="quiet-copy">JPG, PNG, or WebP up to 2 MB and 4096 × 4096 pixels. Leave empty to keep the current image.</p>
            <img class="photo-preview" data-photo-preview alt="Selected image preview" hidden>
            <?php if (!empty($settings[$setting])): ?><label class="checkbox-label"><input type="checkbox" name="<?= h($image['reset']) ?>" value="1"><span>Restore default image</span></label><?php endif; ?>
        </div>
    </div>
    <?php
}

function render_profile_page(array $user): void
{
    ?>
    <section class="page-intro compact-intro"><p class="eyebrow">YOUR PROFILE</p><h1>Make it yours.</h1><p>Your photo appears in your account and workspace.</p></section>
    <section class="content-section profile-settings">
        <div class="profile-card"><span class="avatar avatar-large"><?= avatar_content($user) ?></span><div><strong><?= h($user['name']) ?></strong><p><?= h($user['email']) ?><br><?= h($user['phone']) ?></p></div><span class="profile-safe"><?= h(ucfirst($user['role'])) ?></span></div>
        <?php if (in_array($user['role'], ['customer', 'admin'], true)): ?>
            <form method="post" class="stacked-form contact-settings-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="<?= $user['role'] === 'admin' ? 'update_admin_profile' : 'update_customer_profile' ?>"><input type="hidden" name="return_page" value="profile">
                <h2>Contact details</h2>
                <?php render_contact_fields($user); ?>
                <?php if ($user['role'] === 'admin'): ?>
                    <details class="password-change"><summary>Change password (optional)</summary><label>Current password<input type="password" name="current_password" autocomplete="current-password"></label><label>New password<input type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password"></label></details>
                <?php endif; ?>
                <button class="button button-primary" type="submit">Save contact details</button>
            </form>
            <?php if ($user['role'] === 'customer'): ?>
            <form method="post" class="stacked-form password-settings-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="change_customer_password"><input type="hidden" name="return_page" value="profile">
                <h2>Change password</h2>
                <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
                <label>New password<input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
                <label>Confirm new password<input type="password" name="confirm_password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
                <button class="button button-primary" type="submit">Change password</button>
            </form>
            <?php endif; ?>
        <?php elseif ($user['role'] === 'delivery'): ?>
            <p class="profile-contact-note">To change your name, email, phone number, or account password, contact the store administrator. You can update your photo below.</p>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="stacked-form photo-settings-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile_photo">
            <input type="hidden" name="return_page" value="profile">
            <?php render_photo_input('profile_photo', 'Profile photo', !empty($user['profile_image'])); ?>
            <button class="button button-primary" type="submit">Save profile photo</button>
        </form>
        <a class="text-link" href="<?= h(url($user['role'] === 'admin' ? 'admin' : ($user['role'] === 'delivery' ? 'delivery' : 'account'))) ?>">Back to your workspace →</a>
    </section>
    <?php
}

function render_contact_fields(array $user): void
{
    $phoneDigits = preg_replace('/[^0-9]/', '', (string) ($user['phone'] ?? '')) ?? '';
    if (str_starts_with($phoneDigits, '91') && strlen($phoneDigits) === 12) $phoneDigits = substr($phoneDigits, 2);
    ?>
    <label>Full name<input name="name" required pattern="(?=.*[A-Za-z])[A-Za-z ]{3,50}" minlength="3" maxlength="50" title="Use 3–50 letters and spaces, with at least one letter. Example: Ananya Roy." autocomplete="name" value="<?= h($user['name'] ?? '') ?>"></label>
    <label>Email address<input type="email" name="email" required maxlength="190" autocomplete="email" value="<?= h($user['email'] ?? '') ?>"></label>
    <label>Phone number<input type="tel" name="phone" required pattern="[6-9][0-9]{9}" maxlength="10" title="Enter 10 digits starting with 6, 7, 8, or 9. Example: 9876543210." inputmode="numeric" autocomplete="tel" value="<?= h($phoneDigits) ?>"></label>
    <?php
}

function render_delivery_partners_admin(array $partners): void
{
    $editing = isset($_GET['edit_partner']) ? store()->user((int) $_GET['edit_partner']) : null;
    $editing = $editing && $editing['role'] === 'delivery' && empty($editing['deleted_at']) ? $editing : null;
    ?>
    <div class="workspace-content-head"><div><p class="eyebrow">DELIVERY TEAM</p><h2><?= $editing ? 'Edit partner details.' : 'Create a partner account.' ?></h2><p>Only administrators can create delivery accounts or change partner contact details.</p></div><a class="button button-ghost" href="<?= h(url('admin', ['tab' => 'partners'])) ?>">+ New partner</a></div>
    <div class="admin-main-grid lower-grid">
        <section class="admin-card">
            <form method="post" class="stacked-form partner-editor-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editing ? 'update_delivery_partner' : 'create_delivery_partner' ?>">
                <input type="hidden" name="partner_id" value="<?= (int) ($editing['id'] ?? 0) ?>">
                <input type="hidden" name="return_page" value="admin"><input type="hidden" name="return_tab" value="partners">
                <?php render_contact_fields($editing ?? []); ?>
                <label><?= $editing ? 'New password (optional)' : 'Initial password' ?><input type="password" name="password" <?= $editing ? '' : 'required' ?> minlength="8" maxlength="72" autocomplete="new-password"></label>
                <?php if ($editing): ?><p class="quiet-copy">Leave the password empty to keep the current password.</p><?php endif; ?>
                <button class="button button-primary" type="submit"><?= $editing ? 'Save partner details' : 'Create delivery partner' ?></button>
            </form>
        </section>
        <section class="admin-card"><p class="eyebrow">PARTNER ACCOUNTS</p><h3>Your delivery team.</h3>
            <p class="quiet-copy">Blocked accounts can be restored. Deleted accounts lose access permanently; order history is retained. Active jobs return to Orders for reassignment.</p>
            <div class="partner-list">
                <?php foreach (store()->deliveryPartners(true) as $partner): render_partner_account($partner); endforeach; ?>
                <?php if (!store()->deliveryPartners(true)): ?><p class="quiet-copy">No delivery partners yet.</p><?php endif; ?>
            </div>
        </section>
    </div>
    <?php
}

function render_external_income(?array $incomes = null, string $period = 'month', ?string $date = null): void
{
    $incomes ??= store()->incomes();
    $date ??= date('Y-m-d');
    ?>
    <div class="admin-main-grid lower-grid">
        <section class="admin-card">
            <p class="eyebrow">EXTERNAL INCOME</p><h3>Add profit from other sources.</h3>
            <form method="post" class="stacked-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_income">
                <input type="hidden" name="return_page" value="admin">
                <input type="hidden" name="return_tab" value="finance">
                <?php finance_return_fields($period, $date); ?>
                <label>Income date<input type="date" name="date" required value="<?= h($date) ?>"></label>
                <label>Income category<input name="category" required placeholder="e.g. Sponsorship"></label>
                <label>Income description<input name="description" required placeholder="Where did this income come from?"></label>
                <label>Income amount<input type="number" name="amount" min="0.01" step="0.01" required placeholder="0.00"></label>
                <button class="button button-primary" type="submit">Add external income</button>
            </form>
        </section>
        <section class="admin-card"><p class="eyebrow">OTHER EARNINGS</p><h3>External income ledger.</h3>
            <div class="expense-list">
                <?php foreach ($incomes as $income): ?>
                    <div><span class="expense-icon">+</span><span><strong><?= h($income['category']) ?></strong><small><?= h($income['description']) ?> · <?= h(format_date($income['date'], 'd M Y')) ?></small></span><em class="income-amount">+<?= money((float) $income['amount']) ?></em></div>
                <?php endforeach; ?>
                <?php if (!$incomes): ?><p class="quiet-copy">No external income recorded yet.</p><?php endif; ?>
            </div>
        </section>
    </div>
    <?php
}


function brand_markup(): string
{
    $settings = shop_settings();
    if (!empty($settings['shop_logo']) && ImageUploads::isValidName($settings['shop_logo'])) {
        $mark = '<span class="brand-mark brand-mark-custom"><img src="' . h(url('media', ['image' => $settings['shop_logo']])) . '" alt=""></span>';
    } else {
        $initial = $settings['shop_name'] === SG_NAME ? 'G' : mb_strtoupper(mb_substr($settings['shop_name'], 0, 1));
        $mark = '<span class="brand-mark"><span>' . h($initial) . '</span></span>';
    }
    return $mark . '<span class="brand-text" title="' . h($settings['shop_name']) . '">' . h($settings['shop_name']) . '</span>';
}

function cart_icon(): string
{
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 3h2l2.4 11.4a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 2-1.6L22 7H6"/><circle cx="10" cy="21" r="1"/><circle cx="19" cy="21" r="1"/></svg>';
}

function render_branding_settings(): void
{
    $settings = shop_settings();
    ?>
    <div class="workspace-content-head"><div><p class="eyebrow">STORE SETTINGS</p><h2>Your shop, your identity.</h2><p>Update your storefront identity, homepage content, and hero visuals.</p></div></div>
    <section class="admin-card demo-access-panel"><h3>Demo access</h3><p>Demo access is <strong><?= $settings['demo_access'] === '1' ? 'On' : 'Off' ?></strong>. Turning it off blocks all seeded demo accounts and ends their existing sessions. Create a personal administrator in Administrators first.</p><form method="post" class="finance-filters"><?= csrf_field() ?><input type="hidden" name="action" value="set_demo_access"><input type="hidden" name="return_page" value="admin"><input type="hidden" name="return_tab" value="settings"><label>Demo account access<select name="demo_access"><option value="1" <?= $settings['demo_access'] === '1' ? 'selected' : '' ?>>On</option><option value="0" <?= $settings['demo_access'] === '0' ? 'selected' : '' ?>>Off</option></select></label><button class="button button-primary" type="submit">Save demo access</button></form></section>
    <section class="admin-card"><h3>Delivery PIN codes</h3><p>Customers can check out only for active PIN codes.</p>
        <form method="post" class="finance-filters"><?= csrf_field() ?><input type="hidden" name="action" value="save_serviceable_pincode"><input type="hidden" name="return_page" value="admin"><input type="hidden" name="return_tab" value="settings"><label>PIN code<input name="pincode" required pattern="[1-9][0-9]{5}" maxlength="6" inputmode="numeric" placeholder="700001"></label><label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label><button class="button button-primary" type="submit">Add or update PIN code</button></form>
        <div class="table-scroll"><table class="admin-table"><thead><tr><th>PIN code</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach (store()->serviceablePincodes() as $entry): ?><tr><td><?= h($entry['pincode']) ?></td><td><?= h(ucfirst($entry['status'])) ?></td><td><form method="post" style="display:inline"><?php admin_form_fields('toggle_serviceable_pincode', 'settings'); ?><input type="hidden" name="pincode" value="<?= h($entry['pincode']) ?>"><button class="text-button" type="submit"><?= $entry['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button></form> <form method="post" style="display:inline"><?php admin_form_fields('remove_serviceable_pincode', 'settings'); ?><input type="hidden" name="pincode" value="<?= h($entry['pincode']) ?>"><button class="text-button" type="submit">Remove</button></form></td></tr><?php endforeach; ?></tbody></table></div>
    </section>
    <div class="admin-main-grid lower-grid">
        <section class="admin-card">
            <form method="post" enctype="multipart/form-data" class="stacked-form branding-form" data-branding-form>
                <?= csrf_field() ?><input type="hidden" name="action" value="save_branding"><input type="hidden" name="return_page" value="admin"><input type="hidden" name="return_tab" value="settings">
                <label>Shop name<input name="shop_name" required minlength="2" maxlength="60" value="<?= h($settings['shop_name']) ?>" data-brand-name></label>
                <div class="color-settings">
                    <label>Accent colour<input type="color" name="accent_color" value="<?= h($settings['accent_color']) ?>" data-brand-color="--lime"></label>
                    <label>Page background<input type="color" name="background_color" value="<?= h($settings['background_color']) ?>" data-brand-color="--paper"></label>
                    <label>Text and dark panels<input type="color" name="text_color" value="<?= h($settings['text_color']) ?>" data-brand-color="--ink"></label>
                </div>
                <p class="quiet-copy">Use a light page background and dark text. Button text adjusts to your accent colour.</p>
                <?php render_photo_input('shop_logo_file', 'Shop logo', !empty($settings['shop_logo'])); ?>
                <?php render_extended_settings($settings); ?>
                <button class="button button-primary" type="submit">Save store settings</button>
            </form>
            <form method="post" class="branding-reset-form"><?= csrf_field() ?><input type="hidden" name="action" value="reset_branding"><input type="hidden" name="return_page" value="admin"><input type="hidden" name="return_tab" value="settings"><button class="text-button" type="submit">Restore default website settings</button></form>
        </section>
        <section class="admin-card">
            <p class="eyebrow">PREVIEW</p><h3>Try your colours.</h3>
            <div class="branding-preview" data-brand-preview><div class="brand"><?= brand_markup() ?></div><h2 data-brand-name-preview><?= h($settings['shop_name']) ?></h2><p>Equipment for your next game.</p><span class="branding-preview-button">Shop the collection →</span></div>
        </section>
    </div>
    <?php
}

function render_order_actions(array $order): void
{
    ?>
    <div class="row-actions"><a class="text-link" href="<?= h(url('invoice', ['id' => $order['id'], 'track' => 1])) ?>">Track</a>
    <?php if (!in_array($order['status'], ['delivered', 'cancelled'], true)): $canPack = in_array($order['status'], ['placed', 'confirmed'], true); ?>
        <form method="post" class="order-action-form" data-order-action-form>
            <?= csrf_field() ?><input type="hidden" name="action" value="update_order_status"><input type="hidden" name="return_page" value="admin"><input type="hidden" name="return_tab" value="orders"><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
            <label class="order-action-label">Order action<select name="status" aria-label="Order action" data-order-status><?php if ($canPack): ?><option value="packed">Pack order</option><?php endif; ?><option value="cancelled">Cancel order</option></select></label>
            <label data-cancel-reason>Reason for cancellation<textarea name="note" maxlength="500" rows="3" <?= $canPack ? '' : 'required' ?> placeholder="Explain why this order is being cancelled" aria-label="Reason for cancellation"></textarea></label>
            <button class="button button-small button-dark" type="submit">Apply action</button>
        </form>
    <?php elseif ($order['status'] === 'cancelled' && !empty($order['cancellation_reason'])): ?><p class="cancellation-reason"><?= h($order['cancellation_reason']) ?></p><?php endif; ?>
    </div>
    <?php
}

function equipment_asset(string $icon): ?string
{
    $name = ['⚽'=>'football','🏀'=>'basketball','🏏'=>'bat','🏃'=>'shoe','👟'=>'shoe','🏸'=>'racket','🎾'=>'racket','🏋️'=>'weights','🧘'=>'mat','🥊'=>'gloves','🥅'=>'gloves','🚴'=>'bottle','🔴'=>'ball','🏐'=>'football'][$icon] ?? null;
    return $name ? '/assets/images/' . $name . '.svg' : null;
}
