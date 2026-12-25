<?php
declare(strict_types=1);

/**
 * Inline SVG icon set (24×24, currentColor). Usage: icon('bag', 'icon-lg').
 */
function icon(string $name, string $class = ''): string
{
    $paths = [
        'search'      => '<circle cx="11" cy="11" r="7"/><path d="M16.5 16.5 21 21"/>',
        'bag'         => '<path d="M6 8h12l1 12H5L6 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'menu'        => '<path d="M4 7h16M4 12h16M4 17h10"/>',
        'close'       => '<path d="M6 6l12 12M18 6 6 18"/>',
        'arrow-right' => '<path d="M4 12h16M13 5l7 7-7 7"/>',
        'arrow-up-right' => '<path d="M7 17 17 7M8 7h9v9"/>',
        'arrow-up'    => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'arrow-left'  => '<path d="M20 12H4M11 5l-7 7 7 7"/>',
        'chevron-down'=> '<path d="m6 9 6 6 6-6"/>',
        'plus'        => '<path d="M12 5v14M5 12h14"/>',
        'minus'       => '<path d="M5 12h14"/>',
        'trash'       => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/>',
        'check'       => '<path d="m4 12.5 5 5L20 6.5"/>',
        'star'        => '<path d="M12 2.6l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.4 6.2 20.5l1.1-6.5L2.6 9.4l6.5-.9z" fill="currentColor" stroke="none"/>',
        'leaf'        => '<path d="M5 19c0-8 5-13 14-14 0 9-5 14-13 14"/><path d="M5 19c3-5 6-8 11-10"/>',
        'truck'       => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17.5" cy="18" r="2"/>',
        'shield'      => '<path d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"/><path d="m8.8 12 2.2 2.2 4.2-4.4"/>',
        'lock'        => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'sparkle'     => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M18.5 16.5l.7 2 2 .7-2 .7-.7 2-.7-2-2-.7 2-.7z"/>',
        'heart'       => '<path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/>',
        'mail'        => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'phone'       => '<path d="M5 4h4l2 5-2.5 1.5a12 12 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2.2 2C10 20 4 14 3 6.2A2 2 0 0 1 5 4z"/>',
        'pin'         => '<path d="M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'whatsapp'    => '<path d="M4 20l1.5-4.2A8 8 0 1 1 12 20a8 8 0 0 1-4-1L4 20z"/><path d="M9 9c.5 2.5 3.5 5.5 6 6l1.2-1.2-2-1.2-1 .8c-1-.4-2.2-1.6-2.6-2.6l.8-1L10.2 8 9 9z"/>',
        'instagram'   => '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1" fill="currentColor" stroke="none"/>',
        'tiktok'      => '<path d="M14 4v10.5a4 4 0 1 1-4-4"/><path d="M14 4c.5 2.5 2 4 4.5 4.2"/>',
        'facebook'    => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v7h4v-7h3l1-4h-4V8z"/>',
        'quote'       => '<path d="M9.5 7C6.5 8 4.5 11 4.5 15v2h5v-6H7c.2-1.5 1.3-2.5 2.5-3zM19 7c-3 1-5 4-5 8v2h5v-6h-2.5c.2-1.5 1.3-2.5 2.5-3z" fill="currentColor" stroke="none"/>',
        'gift'        => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v8h14v-8M12 8v12M12 8c-2-4-6-4-6-1.5S9 8 12 8zM12 8c2-4 6-4 6-1.5S15 8 12 8z"/>',
        'returns'     => '<path d="M4 9a8 8 0 1 1 2 8"/><path d="M4 4v5h5"/>',
        'info'        => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6"/><circle cx="12" cy="7.6" r="1" fill="currentColor" stroke="none"/>',
        'filter'      => '<path d="M4 7h16M7 12h10M10 17h4"/>',
        'sun'         => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.3 5.3l1.5 1.5M17.2 17.2l1.5 1.5M18.7 5.3l-1.5 1.5M6.8 17.2l-1.5 1.5"/>',
        'droplet'     => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
        'user'        => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>',
        'cloud'       => '<path d="M7 18a4.5 4.5 0 0 1-.6-8.96A6 6 0 0 1 18 10.5 3.75 3.75 0 0 1 17.5 18H7z"/><path d="M12 10.5v6M9.5 14l2.5 2.5 2.5-2.5"/>',
        'database'    => '<ellipse cx="12" cy="5.5" rx="7.5" ry="3"/><path d="M4.5 5.5v6c0 1.66 3.36 3 7.5 3s7.5-1.34 7.5-3v-6"/><path d="M4.5 11.5v6c0 1.66 3.36 3 7.5 3s7.5-1.34 7.5-3v-6"/>',
        'download'    => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'upload'      => '<path d="M12 16V5M7 9l5-5 5 5M5 20h14"/>',
    ];
    $inner = $paths[$name] ?? $paths['sparkle'];
    $cls = trim('icon ' . $class);
    return '<svg class="' . e($cls) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
}
