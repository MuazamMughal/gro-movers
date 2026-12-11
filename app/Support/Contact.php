<?php

namespace App\Support;

/**
 * Company contact details from Settings, formatted for links.
 */
class Contact
{
    public static function phone(): string
    {
        return (string) Settings::get('general.phone', '');
    }

    /** "tel:+12145550100" for a US number in any common format. */
    public static function telHref(?string $phone = null): string
    {
        $digits = preg_replace('/\D+/', '', $phone ?? static::phone());

        if (strlen($digits) === 10) {
            $digits = '1'.$digits;
        }

        return 'tel:+'.$digits;
    }

    public static function whatsapp(): string
    {
        return trim((string) Settings::get('general.whatsapp', ''));
    }

    /** "https://wa.me/12145550100?text=…", or '' when no number is set. A 10-digit number is taken as US. */
    public static function whatsappHref(): string
    {
        $digits = preg_replace('/\D+/', '', static::whatsapp());

        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 10) {
            $digits = '1'.$digits;
        }

        $message = trim((string) Settings::get('general.whatsapp_message', ''));

        return 'https://wa.me/'.$digits.($message !== '' ? '?text='.rawurlencode($message) : '');
    }

    /** True when the floating chat button should show. */
    public static function whatsappButton(): bool
    {
        return static::whatsappHref() !== '' && (bool) Settings::get('general.whatsapp_button', true);
    }

    public static function email(): string
    {
        return (string) Settings::get('general.email', '');
    }

    /** One-line postal address. */
    public static function address(): string
    {
        $g = Settings::group('general');
        $region = trim(($g['address_state'] ?? '').' '.($g['address_zip'] ?? ''));

        // "1234 Commerce St, Dallas, TX 75201", skipping whatever is empty.
        return implode(', ', array_filter([
            trim((string) ($g['address_street'] ?? '')),
            trim((string) ($g['address_city'] ?? '')),
            $region,
        ], fn (string $part) => $part !== ''));
    }

    /**
     * @return list<array{days: string, hours: string}>
     */
    public static function hours(): array
    {
        return (array) Settings::get('general.business_hours', []);
    }
}
