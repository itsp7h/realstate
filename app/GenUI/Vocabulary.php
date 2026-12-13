<?php

namespace App\GenUI;

/**
 * The closed design vocabulary shared by reports and decks. Everything an AI
 * can say about *appearance* is one of these words — never a raw colour, CSS
 * string or font name — which is what keeps two hundred different AI-designed
 * reports inside one coherent visual language (§10, §44).
 */
final class Vocabulary
{
    public const REPORT_PROFILES = [
        'executive', 'financial', 'analytical', 'operational', 'security', 'profile',
        'performance', 'editorial', 'comparison', 'minimal', 'technical',
    ];

    public const DECK_PROFILES = [
        'executive_editorial', 'boardroom', 'financial_review', 'investor', 'strategy',
        'keynote', 'operational_review', 'research', 'incident_briefing', 'proposal',
        'product_launch', 'performance_analysis', 'training', 'educational', 'technical_architecture',
    ];

    /** Named accent palettes. The renderer owns the actual colour values. */
    public const ACCENTS = ['gold', 'navy', 'teal', 'emerald', 'indigo', 'violet', 'crimson', 'amber', 'slate', 'ocean', 'coral', 'graphite'];

    public const TONES = ['neutral', 'positive', 'negative', 'warning', 'info', 'accent', 'muted'];

    public const EMPHASIS = ['low', 'normal', 'high'];

    public const SURFACES = ['card', 'plain', 'tinted', 'inverse', 'outline'];

    public const NUMBER_FORMATS = ['auto', 'integer', 'decimal', 'money', 'money_compact', 'percent', 'compact', 'raw'];

    public const ENTRANCES = ['none', 'fade', 'rise', 'grow', 'draw', 'count', 'slide_left', 'slide_right', 'zoom'];

    public const ANIMATION_PROFILES = ['none', 'subtle', 'professional', 'expressive'];

    public const DENSITY = ['compact', 'balanced', 'spacious'];

    public const CONFIDENTIALITY = ['public', 'internal', 'confidential', 'restricted'];

    public const LOCALES = ['en', 'ar'];

    public const PRESENTATION_MODES = ['modal', 'drawer', 'fullscreen', 'embedded'];

    public const SIZES = ['standard', 'large', 'full'];

    public const THEMES = ['adaptive', 'light', 'dark'];

    public const GAPS = ['none', 'xs', 'sm', 'md', 'lg', 'xl'];

    public const TRANSITIONS = ['none', 'fade', 'slide', 'push', 'zoom', 'morph'];

    public const ASPECT_RATIOS = ['16:9', '4:3', '16:10', '1:1'];

    /** Font Awesome 6 free-solid icon names the renderer ships (subset, see components/icons.js). */
    public const ICONS = [
        'building', 'city', 'house', 'door-open', 'key', 'user', 'users', 'user-tie', 'id-card',
        'file-contract', 'file-invoice', 'receipt', 'money-bill-wave', 'coins', 'sack-dollar', 'wallet',
        'chart-line', 'chart-pie', 'chart-column', 'chart-simple', 'arrow-trend-up', 'arrow-trend-down',
        'scale-balanced', 'calendar', 'calendar-check', 'clock', 'hourglass-half', 'triangle-exclamation',
        'circle-exclamation', 'circle-check', 'circle-info', 'shield-halved', 'lock', 'bolt', 'droplet',
        'wrench', 'screwdriver-wrench', 'helmet-safety', 'gauge-high', 'bullseye', 'flag', 'flag-checkered',
        'lightbulb', 'rocket', 'layer-group', 'diagram-project', 'sitemap', 'network-wired', 'server',
        'database', 'cloud', 'gears', 'magnifying-glass-chart', 'list-check', 'clipboard-check',
        'handshake', 'briefcase', 'landmark', 'percent', 'star', 'trophy', 'medal', 'globe',
        'location-dot', 'map', 'envelope', 'phone', 'comments', 'quote-left', 'arrow-right',
        'arrows-rotate', 'leaf', 'fire', 'heart-pulse', 'graduation-cap', 'book-open', 'scale-unbalanced',
    ];
}
