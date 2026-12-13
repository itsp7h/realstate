<?php

namespace App\GenUI\Support;

use App\Models\BrandingSetting;

/** Organisation branding for reports, PDFs and decks, from the app's existing settings (§21). */
class Branding
{
    public function forRender(): array
    {
        try {
            $b = BrandingSetting::query()->first();
        } catch (\Throwable) {
            $b = null;
        }

        return [
            'organization' => $b?->company_name ?: ($b?->site_name ?: config('app.name')),
            'tagline' => $b?->tagline,
            'email' => $b?->company_email,
            'primary_color' => self::hex($b?->primary_color),
            'secondary_color' => self::hex($b?->secondary_color),
            'logo' => $this->logo(),
        ];
    }

    private function logo(): ?string
    {
        try {
            $uri = BrandingSetting::letterheadLogoDataUri();
        } catch (\Throwable) {
            return null;
        }

        // Only embedded raster/SVG data URIs: never a remote URL in a report.
        return is_string($uri) && preg_match('#^data:image/(png|jpeg|webp|svg\+xml);base64,#', $uri) ? $uri : null;
    }

    private static function hex(?string $c): ?string
    {
        return is_string($c) && preg_match('/^#[0-9A-Fa-f]{6}$/', $c) ? strtoupper($c) : null;
    }
}
