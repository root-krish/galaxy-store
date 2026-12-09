<?php
declare(strict_types=1);

final class Branding
{
    public const HERO_IMAGES = [
        'center' => ['setting' => 'hero_orbit_center_image', 'fallback' => 'football.svg', 'upload' => 'hero_orbit_center_file', 'reset' => 'hero_orbit_center_default', 'label' => 'Center graphic'],
        'one' => ['setting' => 'hero_orbit_icon_one_image', 'fallback' => 'bat.svg', 'upload' => 'hero_orbit_icon_one_file', 'reset' => 'hero_orbit_icon_one_default', 'label' => 'Orbit icon 1'],
        'two' => ['setting' => 'hero_orbit_icon_two_image', 'fallback' => 'racket.svg', 'upload' => 'hero_orbit_icon_two_file', 'reset' => 'hero_orbit_icon_two_default', 'label' => 'Orbit icon 2'],
        'three' => ['setting' => 'hero_orbit_icon_three_image', 'fallback' => 'basketball.svg', 'upload' => 'hero_orbit_icon_three_file', 'reset' => 'hero_orbit_icon_three_default', 'label' => 'Orbit icon 3'],
        'proof_one' => ['setting' => 'hero_proof_icon_one_image', 'fallback' => 'football.svg', 'upload' => 'hero_proof_icon_one_file', 'reset' => 'hero_proof_icon_one_default', 'label' => 'Player proof icon 1'],
        'proof_two' => ['setting' => 'hero_proof_icon_two_image', 'fallback' => 'bat.svg', 'upload' => 'hero_proof_icon_two_file', 'reset' => 'hero_proof_icon_two_default', 'label' => 'Player proof icon 2'],
        'proof_three' => ['setting' => 'hero_proof_icon_three_image', 'fallback' => 'racket.svg', 'upload' => 'hero_proof_icon_three_file', 'reset' => 'hero_proof_icon_three_default', 'label' => 'Player proof icon 3'],
    ];

    public const HERO_ORBIT_STYLES = [
        'default' => 'Default orbit',
        'clean' => 'Clean (hide grid and rings)',
        'compact' => 'Compact (smaller spheres)',
    ];

    public const DEFAULTS = [
        'shop_name' => 'Sports Galaxy', 'shop_logo' => null,
        'accent_color' => '#c7f548', 'background_color' => '#f6f5ef', 'text_color' => '#0b1821',
        'secondary_color' => '#8f7aff', 'heading_font' => 'classic', 'card_style' => 'rounded', 'catalogue_columns' => '4',
        'announcement_text' => 'Free express delivery above ₹999 · Use GALAXY10 for 10% off',
        'hero_title' => 'Find your game. Own your orbit.',
        'hero_description' => 'Thoughtfully selected sport essentials, delivered with the kind of speed that keeps your momentum moving.',
        'hero_button_text' => 'Shop the collection',
        'hero_kicker' => 'THE SEASON IS YOURS',
        'hero_secondary_button_text' => 'See what’s new',
        'hero_proof_rating' => '4.9 / 5 from players',
        'hero_proof_copy' => 'Gear that earns a place in your kit.',
        'hero_dispatch_value' => '48h',
        'hero_dispatch_label' => 'dispatch',
        'hero_players_value' => '12k+',
        'hero_players_label' => 'players equipped',
        'hero_scroll_label' => 'SCROLL TO EXPLORE',
        'footer_description' => 'Curated gear for the way you play. Built for every first serve, final sprint, and weekend win.',
        'support_email' => '', 'support_phone' => '',
        'pickup_address' => 'Sports Galaxy Store, Kolkata',
        'pickup_map_url' => '',
        'hero_orbit_style' => 'default',
        'hero_orbit_center_image' => null,
        'hero_orbit_icon_one_image' => null,
        'hero_orbit_icon_two_image' => null,
        'hero_orbit_icon_three_image' => null,
        'hero_proof_icon_one_image' => null,
        'hero_proof_icon_two_image' => null,
        'hero_proof_icon_three_image' => null,
        'demo_access' => '1', 'show_categories' => '1', 'show_featured' => '1', 'show_benefits' => '1', 'show_story' => '1', 'show_quote' => '1',
    ];

    public static function validate(array $settings): array
    {
        $name = trim((string) ($settings['shop_name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw new RuntimeException('Enter a shop name between 2 and 60 characters.');
        }
        $result = ['shop_name' => $name, 'shop_logo' => $settings['shop_logo'] ?? null];
        if ($result['shop_logo'] !== null && (!is_string($result['shop_logo']) || !ImageUploads::isValidName($result['shop_logo']))) {
            throw new RuntimeException('Choose a valid uploaded shop logo.');
        }
        foreach (['accent_color', 'background_color', 'text_color', 'secondary_color'] as $key) {
            if (!is_string($settings[$key] ?? null) || preg_match('/^#[a-fA-F0-9]{6}$/D', $settings[$key]) !== 1) {
                throw new RuntimeException('Choose valid colours using the colour fields.');
            }
            $result[$key] = strtolower($settings[$key]);
        }
        foreach (self::HERO_IMAGES as $image) {
            $key = $image['setting'];
            $value = $settings[$key] ?? null;
            if ($value === '') $value = null;
            if ($value !== null && (!is_string($value) || !ImageUploads::isValidName($value))) {
                throw new RuntimeException('Choose a valid uploaded hero orbit image.');
            }
            $result[$key] = $value;
        }
        if (self::contrast($result['text_color'], $result['background_color']) < 4.5 || self::contrast($result['text_color'], '#ffffff') < 4.5) {
            throw new RuntimeException('Choose a darker text colour and a lighter page background so text stays readable.');
        }
        foreach (['announcement_text' => [0, 160], 'hero_title' => [2, 120], 'hero_description' => [2, 300], 'hero_button_text' => [2, 40], 'hero_kicker' => [0, 60], 'hero_secondary_button_text' => [0, 40], 'hero_proof_rating' => [0, 60], 'hero_proof_copy' => [0, 100], 'hero_dispatch_value' => [0, 20], 'hero_dispatch_label' => [0, 30], 'hero_players_value' => [0, 20], 'hero_players_label' => [0, 30], 'hero_scroll_label' => [0, 40], 'footer_description' => [0, 300], 'support_email' => [0, 190], 'support_phone' => [0, 30], 'pickup_address' => [3, 255], 'pickup_map_url' => [0, 2048]] as $key => [$min, $max]) {
            $rawValue = $settings[$key] ?? self::DEFAULTS[$key];
            if (!is_string($rawValue)) throw new RuntimeException('Check the value of ' . str_replace('_', ' ', $key) . '.');
            $value = trim($rawValue);
            if (mb_strlen($value) < $min || mb_strlen($value) > $max) throw new RuntimeException('Check the length of ' . str_replace('_', ' ', $key) . '.');
            $result[$key] = $value;
        }
        if ($result['support_email'] !== '' && !filter_var($result['support_email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid support email.');
        if ($result['support_phone'] !== '' && preg_match('/^\+?[0-9 ()-]{7,30}$/D', $result['support_phone']) !== 1) throw new RuntimeException('Enter a valid support phone number.');
        if (self::googleMapsUrl($result['pickup_map_url']) === null && $result['pickup_map_url'] !== '') {
            throw new RuntimeException('Enter a valid HTTPS Google Maps link, such as a maps.app.goo.gl share link.');
        }
        foreach (['hero_orbit_style' => array_keys(self::HERO_ORBIT_STYLES), 'heading_font' => ['classic', 'modern', 'rounded'], 'card_style' => ['rounded', 'square'], 'catalogue_columns' => ['3', '4'], 'demo_access' => ['0', '1'], 'show_categories' => ['0', '1'], 'show_featured' => ['0', '1'], 'show_benefits' => ['0', '1'], 'show_story' => ['0', '1'], 'show_quote' => ['0', '1']] as $key => $allowed) {
            $value = (string) ($settings[$key] ?? self::DEFAULTS[$key]);
            if (!in_array($value, $allowed, true)) throw new RuntimeException('Choose a valid ' . str_replace('_', ' ', $key) . '.');
            $result[$key] = $value;
        }
        return $result;
    }

    public static function heroImageUrl(array $settings, string $slot): string
    {
        if (!isset(self::HERO_IMAGES[$slot])) {
            throw new InvalidArgumentException('Unknown hero image slot.');
        }
        $image = self::HERO_IMAGES[$slot];
        $filename = $settings[$image['setting']] ?? null;
        $directory = getenv('SG_UPLOAD_PATH') ?: SG_ROOT . '/storage/uploads';
        if (is_string($filename) && ImageUploads::isValidName($filename) && is_file($directory . '/' . $filename)) {
            return url('media', ['image' => $filename]);
        }
        return '/assets/images/' . $image['fallback'];
    }

    public static function heroOrbitStyle(array $settings): string
    {
        $style = $settings['hero_orbit_style'] ?? 'default';
        return is_string($style) && array_key_exists($style, self::HERO_ORBIT_STYLES) ? $style : 'default';
    }

    public static function googleMapsUrl(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') return null;
        $parts = parse_url($value);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = strtolower((string) ($parts['path'] ?? '/'));
        $isGoogleMaps = match ($host) {
            'maps.app.goo.gl', 'maps.google.com' => true,
            'goo.gl' => str_starts_with($path, '/maps/'),
            'google.com', 'www.google.com' => preg_match('~^/maps(?:/|$)~D', $path) === 1,
            default => false,
        };
        return $isGoogleMaps ? $value : null;
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(static function (string $channel): float {
            $value = hexdec($channel) / 255;
            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));
        return $channels[0] * 0.2126 + $channels[1] * 0.7152 + $channels[2] * 0.0722;
    }

    private static function contrast(string $a, string $b): float
    {
        $first = self::luminance($a); $second = self::luminance($b);
        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    private static function mix(string $hex, string $target, float $weight): string
    {
        $first = str_split(substr($hex, 1), 2); $second = str_split(substr($target, 1), 2);
        $result = '#';
        foreach ($first as $index => $channel) {
            $result .= str_pad(dechex((int) round(hexdec($channel) * (1 - $weight) + hexdec($second[$index]) * $weight)), 2, '0', STR_PAD_LEFT);
        }
        return $result;
    }

    public static function cssVariables(array $settings): array
    {
        $accent = $settings['accent_color']; $background = $settings['background_color']; $ink = $settings['text_color'];
        $link = $accent;
        for ($step = 1; self::contrast($link, $background) < 4.5 && $step <= 20; $step++) {
            $link = self::mix($accent, $ink, $step / 20);
        }
        $onAccent = self::contrast($accent, '#ffffff') > self::contrast($accent, '#0b1821') ? '#ffffff' : '#0b1821';
        return ['--lime' => $accent, '--lime-deep' => $link, '--paper' => $background, '--ink' => $ink,
            '--cream' => self::mix($background, $ink, 0.04), '--ink-soft' => self::mix($ink, '#ffffff', 0.15),
            '--on-accent' => $onAccent, '--violet' => $settings['secondary_color'] ?? self::DEFAULTS['secondary_color'],
            '--display' => match ($settings['heading_font'] ?? 'classic') { 'modern' => 'Arial, Helvetica, sans-serif', 'rounded' => 'Verdana, Geneva, sans-serif', default => 'Georgia, serif' }];
    }
}
