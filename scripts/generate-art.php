<?php
/**
 * riahgh — artwork generator
 * Creates the on-brand SVG illustrations used across the storefront.
 * Run: php scripts/generate-art.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$dirs = [
    'products'    => "$root/assets/img/products",
    'collections' => "$root/assets/img/collections",
    'art'         => "$root/assets/img/art",
];
foreach ($dirs as $d) {
    if (!is_dir($d)) { mkdir($d, 0777, true); }
}

$GLOBALS['uid'] = 0;
function uid(string $p = 'u'): string { return $p . (++$GLOBALS['uid']); }
function x(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/* ------------------------------------------------------------------ */
/*  Botanical bits                                                     */
/* ------------------------------------------------------------------ */
function leaf(string $fill = '#556B2F', float $op = 1.0, string $vein = '#FFFFFF'): string {
    return '<g opacity="' . $op . '">'
        . '<path d="M0 0 C 16 -16 18 -48 0 -78 C -18 -48 -16 -16 0 0 Z" fill="' . $fill . '"/>'
        . '<path d="M0 -8 L0 -60" stroke="' . $vein . '" stroke-width="2" opacity="0.32" fill="none" stroke-linecap="round"/>'
        . '</g>';
}

function sprig(string $color = '#556B2F', float $op = 1.0): string {
    $leaves = [
        [10, -48, -46, 0.62], [10, -76, 44, 0.66],
        [13, -104, -42, 0.72], [14, -134, 42, 0.76],
        [13, -162, -40, 0.64], [15, -192, 40, 0.62],
        [16, -218, -38, 0.58], [26, -278, 6, 0.70],
    ];
    $s = '<g opacity="' . $op . '">';
    $s .= '<path d="M0 0 C 22 -80 8 -180 26 -280" fill="none" stroke="' . $color . '" stroke-width="5" stroke-linecap="round"/>';
    foreach ($leaves as [$lx, $ly, $rot, $sc]) {
        $s .= '<g transform="translate(' . $lx . ',' . $ly . ') rotate(' . $rot . ') scale(' . $sc . ')">' . leaf($color, 1.0, '#FFFFFF') . '</g>';
    }
    $s .= '</g>';
    return $s;
}

function star4(float $x, float $y, float $s, string $color, float $op = 1.0): string {
    return '<g transform="translate(' . $x . ',' . $y . ') scale(' . $s . ')" opacity="' . $op . '">'
        . '<path d="M0 -10 Q1.6 -1.6 10 0 Q1.6 1.6 0 10 Q-1.6 1.6 -10 0 Q-1.6 -1.6 0 -10 Z" fill="' . $color . '"/></g>';
}

function place(string $content, float $x, float $y, float $rot = 0, float $scale = 1): string {
    return '<g transform="translate(' . $x . ',' . $y . ') rotate(' . $rot . ') scale(' . $scale . ')">' . $content . '</g>';
}

/* ------------------------------------------------------------------ */
/*  Product illustrations (baseline y = 0, centred on x = 0)           */
/* ------------------------------------------------------------------ */
function pouch(array $lines, string $sub, string $weight, string $body = '#6F8447', string $dark = '#4F6231', string $light = '#93A765', bool $mini = false, string $labelBg = '#FBF6E9'): string {
    $c  = '<path d="M -138 -396 Q -150 -396 -150 -380 L -140 -24 Q -138 0 -112 0 L 112 0 Q 138 0 140 -24 L 150 -380 Q 150 -396 138 -396 Z" fill="' . $body . '"/>';
    $c .= '<path d="M -132 -384 L -122 -38 Q -120 -18 -104 -14 L -88 -14 L -98 -384 Z" fill="' . $light . '" opacity="0.55"/>';
    $c .= '<path d="M 132 -384 L 122 -38 Q 120 -18 104 -14 L 70 -14 L 82 -384 Z" fill="' . $dark . '" opacity="0.6"/>';
    $c .= '<rect x="-144" y="-396" width="288" height="46" rx="6" fill="' . $dark . '" opacity="0.38"/>';
    $c .= '<path d="M -132 -370 l 10 0 M 122 -370 l 10 0" stroke="#FBF6E9" stroke-width="3" opacity="0.4" stroke-linecap="round"/>';
    $c .= '<path d="M -140 -342 L 140 -342" stroke="' . $dark . '" stroke-width="5" opacity="0.6" stroke-linecap="round" stroke-dasharray="2 9"/>';
    // label
    $c .= '<rect x="-98" y="-292" width="196" height="226" rx="16" fill="' . $labelBg . '"/>';
    $c .= '<rect x="-89" y="-283" width="178" height="208" rx="10" fill="none" stroke="#3A4520" stroke-opacity="0.15" stroke-width="1.5"/>';
    $c .= '<g transform="translate(0,-252) scale(0.46)">' . leaf('#556B2F') . '</g>';
    $c .= '<text x="0" y="-220" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="30" font-weight="700" letter-spacing="5" fill="#3A4520">riahgh</text>';
    $c .= '<path d="M -36 -209 L 36 -209" stroke="#556B2F" stroke-opacity="0.55" stroke-width="2"/>';
    $yy = -176;
    foreach ($lines as $i => $line) {
        $size = $i === 0 ? 29 : 27;
        $c .= '<text x="0" y="' . $yy . '" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="' . $size . '" font-weight="600" letter-spacing="2" fill="#2F3A1A">' . x($line) . '</text>';
        $yy += 31;
    }
    $c .= '<text x="0" y="-100" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="9.5" font-weight="700" letter-spacing="1.6" fill="#556B2F">' . x($sub) . '</text>';
    $c .= '<text x="0" y="-83" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="10" letter-spacing="1.2" fill="#3A4520" opacity="0.72">' . x($weight) . '</text>';
    // base gusset
    $c .= '<path d="M -136 -26 Q 0 -2 136 -26 L 132 -10 Q 0 8 -132 -10 Z" fill="' . $dark . '" opacity="0.30"/>';
    // re-order label above highlights
    $s = $mini ? 0.76 : 1.0;
    return '<g transform="scale(' . $s . ')">' . $c . '</g>';
}

function serum_core(): string {
    $c  = '<path d="M -22 -318 L -22 -352 Q -22 -394 0 -394 Q 22 -394 22 -352 L 22 -318 Z" fill="#3A4520"/>';
    $c .= '<rect x="-26" y="-334" width="52" height="18" rx="6" fill="#2C3616"/>';
    $c .= '<rect x="-32" y="-320" width="64" height="28" rx="6" fill="#556B2F"/>';
    $c .= '<rect x="-20" y="-296" width="40" height="22" fill="#475729"/>';
    $c .= '<path d="M -22 -294 Q -66 -280 -66 -236 L -66 -28 Q -66 0 -38 0 L 38 0 Q 66 0 66 -28 L 66 -236 Q 66 -280 22 -294 Z" fill="#5E7039"/>';
    $c .= '<path d="M -50 -232 L -50 -34 Q -50 -14 -34 -12 L -22 -12 L -24 -248 Q -42 -238 -50 -232 Z" fill="#93A765" opacity="0.55"/>';
    $c .= '<path d="M 50 -232 L 50 -34 Q 50 -14 34 -12 L 16 -12 L 14 -252 Q 38 -244 50 -232 Z" fill="#3B4A22" opacity="0.55"/>';
    $c .= '<rect x="-51" y="-208" width="102" height="148" rx="9" fill="#FBF6E9"/>';
    $c .= '<rect x="-44" y="-201" width="88" height="134" rx="6" fill="none" stroke="#3A4520" stroke-opacity="0.15" stroke-width="1.4"/>';
    $c .= '<text x="0" y="-177" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="17" font-weight="700" letter-spacing="2.5" fill="#3A4520">riahgh</text>';
    $c .= '<path d="M -18 -167 L 18 -167" stroke="#556B2F" stroke-width="1.5" opacity="0.55"/>';
    $c .= '<text x="0" y="-138" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="18" font-weight="600" letter-spacing="1" fill="#2F3A1A">SUNRISE</text>';
    $c .= '<text x="0" y="-117" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="18" font-weight="600" letter-spacing="1" fill="#2F3A1A">GLOW</text>';
    $c .= '<text x="0" y="-93" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="8.5" font-weight="700" letter-spacing="1.6" fill="#556B2F">SERUM · 30ml</text>';
    return $c;
}
function serum(float $scale = 1): string { return '<g transform="scale(' . $scale . ')">' . serum_core() . '</g>'; }

function jar_core(): string {
    $c  = '<rect x="-92" y="-150" width="184" height="150" rx="32" fill="#6F8447"/>';
    $c .= '<path d="M -86 -132 L -86 -36 Q -86 -12 -62 -8 L -48 -8 L -50 -142 Z" fill="#93A765" opacity="0.5"/>';
    $c .= '<path d="M 86 -132 L 86 -36 Q 86 -12 62 -8 L 40 -8 L 38 -142 Z" fill="#3B4A22" opacity="0.45"/>';
    $c .= '<rect x="-84" y="-126" width="168" height="98" rx="8" fill="#FBF6E9"/>';
    $c .= '<rect x="-77" y="-119" width="154" height="84" rx="5" fill="none" stroke="#3A4520" stroke-opacity="0.14" stroke-width="1.3"/>';
    $c .= '<text x="0" y="-99" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="16" font-weight="700" letter-spacing="2.5" fill="#3A4520">riahgh</text>';
    $c .= '<path d="M -16 -91 L 16 -91" stroke="#556B2F" stroke-width="1.4" opacity="0.55"/>';
    $c .= '<text x="0" y="-70" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="17" font-weight="600" letter-spacing="1.2" fill="#2F3A1A">SHEA DEW</text>';
    $c .= '<text x="0" y="-51" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="8" font-weight="700" letter-spacing="1.4" fill="#556B2F">MOISTURISER · 50ml</text>';
    $c .= '<rect x="-100" y="-202" width="200" height="60" rx="18" fill="#3A4520"/>';
    $c .= '<rect x="-88" y="-192" width="176" height="10" rx="5" fill="#556B2F" opacity="0.85"/>';
    $c .= '<rect x="-78" y="-172" width="156" height="4" rx="2" fill="#F6F1E6" opacity="0.15"/>';
    return $c;
}
function jar(float $scale = 1): string { return '<g transform="scale(' . $scale . ')">' . jar_core() . '</g>'; }

function carton(float $w, float $h, string $front, string $top, string $side, array $lines, string $band, string $bandText, string $bandInk = '#F6F1E6', bool $pearls = false): string {
    $hw = $w / 2;
    $d = 20;
    $c  = '<path d="M ' . (-$hw) . ' ' . (-$h) . ' L ' . $hw . ' ' . (-$h) . ' L ' . ($hw + $d) . ' ' . (-$h - 16) . ' L ' . (-$hw + $d) . ' ' . (-$h - 16) . ' Z" fill="' . $top . '"/>';
    $c .= '<path d="M ' . $hw . ' ' . (-$h) . ' L ' . ($hw + $d) . ' ' . (-$h - 16) . ' L ' . ($hw + $d) . ' -16 L ' . $hw . ' 0 Z" fill="' . $side . '"/>';
    $c .= '<rect x="' . (-$hw) . '" y="' . (-$h) . '" width="' . $w . '" height="' . $h . '" rx="8" fill="' . $front . '"/>';
    $c .= '<rect x="' . (-$hw + 8) . '" y="' . (-$h + 10) . '" width="' . ($w - 16) . '" height="' . ($h - 70) . '" rx="5" fill="none" stroke="#3A4520" stroke-opacity="0.14" stroke-width="1.4"/>';
    $c .= '<g transform="translate(0,' . (-$h + 34) . ') scale(0.34)">' . leaf('#556B2F') . '</g>';
    $c .= '<text x="0" y="' . (-$h + 66) . '" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="19" font-weight="700" letter-spacing="3" fill="#3A4520">riahgh</text>';
    $c .= '<path d="M ' . (-$w * 0.17) . ' ' . (-$h + 77) . ' L ' . ($w * 0.17) . ' ' . (-$h + 77) . '" stroke="#556B2F" stroke-width="1.5" opacity="0.55"/>';
    $yy = -$h + 112;
    foreach ($lines as $i => $line) {
        $fs = $w < 90 ? 15 : 21;
        $c .= '<text x="0" y="' . $yy . '" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="' . $fs . '" font-weight="600" letter-spacing="1.2" fill="#2F3A1A">' . x($line) . '</text>';
        $yy += $fs + 7;
    }
    if ($pearls) {
        $py = -$h + 180;
        foreach ([[-34, 0], [0, -10], [34, 0]] as $p) {
            $c .= '<circle cx="' . $p[0] . '" cy="' . ($py + $p[1]) . '" r="13" fill="#FBF6E9" stroke="#8A6A46" stroke-opacity="0.45" stroke-width="1.5"/>';
            $c .= '<circle cx="' . ($p[0] - 4) . '" cy="' . ($py + $p[1] - 4) . '" r="3.5" fill="#FFFFFF" opacity="0.9"/>';
        }
    }
    // bottom band
    $c .= '<path d="M ' . (-$hw) . ' ' . (-40) . ' L ' . $hw . ' ' . (-40) . ' L ' . $hw . ' ' . (-8) . ' Q ' . $hw . ' 0 ' . ($hw - 8) . ' 0 L ' . (-$hw + 8) . ' 0 Q ' . (-$hw) . ' 0 ' . (-$hw) . ' ' . (-8) . ' Z" fill="' . $band . '"/>';
    $c .= '<text x="0" y="-17" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="' . ($w < 90 ? 6.6 : 9) . '" font-weight="700" letter-spacing="1.3" fill="' . $bandInk . '">' . x($bandText) . '</text>';
    return $c;
}
function cleanser_carton(float $scale = 1, bool $mini = false): string {
    $w = $mini ? 82 : 118; $h = $mini ? 200 : 304;
    $bandText = $mini ? 'CLEANSER · 50ml' : 'CLEANSER · 150ml';
    return '<g transform="scale(' . $scale . ')">' . carton($w, $h, '#F6F0E0', '#FCF8EC', '#D8CDB2', ['GENTLE', 'CLARITY'], '#556B2F', $bandText) . '</g>';
}
function pearl_carton(float $scale = 1): string {
    return '<g transform="scale(' . $scale . ')">' . carton(150, 224, '#F1E4D2', '#FBF3E7', '#D6BFA3', ['CARE', 'PEARLS'], '#3A4520', '5 PEARLS + APPLICATOR', '#F6F1E6', true) . '</g>';
}

function soap_core(): string {
    $c  = '<ellipse cx="0" cy="10" rx="186" ry="30" fill="#D4C7AE"/>';
    $c .= '<ellipse cx="0" cy="2" rx="172" ry="23" fill="#EFE7D5"/>';
    $c .= '<path d="M -136 -30 Q -146 -94 -86 -112 Q -20 -130 54 -118 Q 136 -106 138 -52 Q 140 -8 78 -2 L -74 -2 Q -128 -2 -136 -30 Z" fill="#C9965F"/>';
    $c .= '<path d="M -126 -76 Q -92 -114 -20 -120 Q 60 -126 112 -98 Q 40 -110 -30 -102 Q -86 -94 -126 -76 Z" fill="#E7BF8A" opacity="0.85"/>';
    $c .= '<path d="M -134 -34 Q -60 -12 40 -14 Q 100 -15 138 -40 Q 136 -10 78 -2 L -74 -2 Q -124 -2 -134 -34 Z" fill="#9E6F43" opacity="0.35"/>';
    $c .= '<ellipse cx="0" cy="-58" rx="94" ry="38" fill="none" stroke="#8A5E34" stroke-width="2" stroke-opacity="0.55" stroke-dasharray="1 5" stroke-linecap="round"/>';
    $c .= '<text x="0" y="-64" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="30" font-style="italic" font-weight="700" letter-spacing="2" fill="#6B4423">riahgh</text>';
    $c .= '<text x="0" y="-42" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="8" font-weight="700" letter-spacing="1.8" fill="#6B4423" opacity="0.8">SHEA &amp; CARROT · 140g</text>';
    // bubbles
    foreach ([[92, -130, 20], [124, -104, 12], [70, -150, 10], [-116, -128, 9]] as $b) {
        $c .= '<circle cx="' . $b[0] . '" cy="' . $b[1] . '" r="' . $b[2] . '" fill="#FBF6E9" opacity="0.55" stroke="#FFFFFF" stroke-opacity="0.75" stroke-width="1.5"/>';
        $c .= '<circle cx="' . ($b[0] - $b[2] * 0.32) . '" cy="' . ($b[1] - $b[2] * 0.32) . '" r="' . ($b[2] * 0.22) . '" fill="#FFFFFF" opacity="0.85"/>';
    }
    return $c;
}
function soap(float $scale = 1): string { return '<g transform="scale(' . $scale . ')">' . soap_core() . '</g>'; }

function cloths_core(): string {
    $c = '';
    // mesh bag behind
    $g = '<rect x="0" y="-252" width="140" height="216" rx="26" fill="#A8B48A" opacity="0.5" stroke="#556B2F" stroke-opacity="0.4" stroke-width="2.5"/>';
    for ($i = 1; $i < 8; $i++) {
        $g .= '<path d="M ' . ($i * 17) . ' -246 L ' . ($i * 17) . ' -42" stroke="#556B2F" stroke-opacity="0.25" stroke-width="1.5"/>';
    }
    for ($i = 1; $i < 10; $i++) {
        $g .= '<path d="M 6 ' . (-252 + $i * 21) . ' L 134 ' . (-252 + $i * 21) . '" stroke="#556B2F" stroke-opacity="0.25" stroke-width="1.5"/>';
    }
    $g .= '<path d="M 30 -252 Q 42 -280 70 -276 Q 98 -280 110 -252" fill="none" stroke="#556B2F" stroke-width="5" stroke-linecap="round"/>';
    $c .= place($g, 56, -24, 9, 1);
    // stack of cloths
    $cols = ['#F7F1E2', '#DCE3CA', '#F7F1E2', '#C9D3B0', '#FBF6E9'];
    for ($i = 0; $i < 5; $i++) {
        $y = -$i * 42;
        $ox = ($i % 2 === 0) ? -6 : 6;
        $c .= '<rect x="' . (-150 + $ox) . '" y="' . ($y - 44) . '" width="300" height="46" rx="18" fill="' . $cols[$i] . '" stroke="#3A4520" stroke-opacity="0.12" stroke-width="1.5"/>';
        $c .= '<path d="M ' . (110 + $ox) . ' ' . ($y - 36) . ' L ' . (110 + $ox) . ' ' . ($y - 8) . '" stroke="#556B2F" stroke-opacity="0.3" stroke-width="2" stroke-dasharray="3 4" stroke-linecap="round"/>';
    }
    $c .= '<g transform="translate(-120,-198) scale(0.36)">' . leaf('#556B2F') . '</g>';
    $c .= '<text x="10" y="-171" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="17" font-style="italic" font-weight="700" letter-spacing="2" fill="#3A4520">riahgh</text>';
    return $c;
}
function cloths(float $scale = 1): string { return '<g transform="scale(' . $scale . ')">' . cloths_core() . '</g>'; }

function wash_core(): string {
    $c  = '<rect x="-34" y="-330" width="68" height="46" rx="13" fill="#C99A6E"/>';
    $c .= '<path d="M -34 -306 L 34 -306" stroke="#A87A50" stroke-width="4" opacity="0.65"/>';
    $c .= '<rect x="-26" y="-294" width="52" height="18" fill="#8FA35F"/>';
    $c .= '<path d="M -26 -286 Q -66 -272 -66 -230 L -66 -28 Q -66 0 -40 0 L 40 0 Q 66 0 66 -28 L 66 -230 Q 66 -272 26 -286 Z" fill="#DCE3CA"/>';
    $c .= '<path d="M -50 -226 L -50 -34 Q -50 -14 -34 -12 L -22 -12 L -24 -248 Q -42 -238 -50 -226 Z" fill="#FFFFFF" opacity="0.45"/>';
    $c .= '<path d="M 50 -226 L 50 -34 Q 50 -14 34 -12 L 16 -12 L 14 -252 Q 38 -244 50 -226 Z" fill="#8FA35F" opacity="0.5"/>';
    $c .= '<rect x="-52" y="-214" width="104" height="150" rx="10" fill="#FBF6E9"/>';
    $c .= '<rect x="-45" y="-207" width="90" height="136" rx="6" fill="none" stroke="#3A4520" stroke-opacity="0.14" stroke-width="1.4"/>';
    $c .= '<g transform="translate(0,-186) scale(0.32)">' . leaf('#556B2F') . '</g>';
    $c .= '<text x="0" y="-152" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="17" font-weight="700" letter-spacing="2.5" fill="#3A4520">riahgh</text>';
    $c .= '<path d="M -18 -143 L 18 -143" stroke="#556B2F" stroke-width="1.5" opacity="0.55"/>';
    $c .= '<text x="0" y="-118" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="19" font-weight="600" letter-spacing="1" fill="#2F3A1A">FRESH</text>';
    $c .= '<text x="0" y="-97" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="19" font-weight="600" letter-spacing="1" fill="#2F3A1A">BLOOM</text>';
    $c .= '<text x="0" y="-77" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="8" font-weight="700" letter-spacing="1.4" fill="#556B2F">GENTLE WASH · 200ml</text>';
    return $c;
}
function wash_bottle(float $scale = 1): string { return '<g transform="scale(' . $scale . ')">' . wash_core() . '</g>'; }

function gift_tag(): string {
    $g  = '<path d="M 2 -6 Q -34 -36 -26 -68 Q -10 -82 8 -46" fill="none" stroke="#556B2F" stroke-width="4" stroke-linecap="round"/>';
    $g .= '<rect x="-36" y="-12" width="72" height="108" rx="10" fill="#FBF6E9" stroke="#3A4520" stroke-opacity="0.2" stroke-width="1.5"/>';
    $g .= '<circle cx="0" cy="4" r="5" fill="#556B2F" opacity="0.75"/>';
    $g .= '<text x="0" y="38" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-size="17" font-style="italic" font-weight="700" fill="#3A4520">riahgh</text>';
    $g .= '<text x="0" y="56" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="7.5" font-weight="700" letter-spacing="1.6" fill="#556B2F">MADE FOR YOU</text>';
    $g .= '<path d="M -16 68 L 16 68" stroke="#556B2F" stroke-width="1.5" opacity="0.5"/>';
    return $g;
}

/* ------------------------------------------------------------------ */
/*  Composite product drawings                                         */
/* ------------------------------------------------------------------ */
function draw_art(string $art): string {
    switch ($art) {
        case 'pouch':
            return pouch(['MORINGA', 'GLOW'], 'DAILY GREENS', '330g · 30 SERVINGS');
        case 'pouch-mini':
            return pouch(['MORINGA', 'GLOW'], 'DAILY GREENS', '55g · 5 SERVINGS', '#8A9A5B', '#65753D', '#A9B87B', true);
        case 'set3':
            $g  = place(cleanser_carton(0.95), -140, 0);
            $g .= place(serum(0.92), 0, 0);
            $g .= place(jar_core(), 145, 0, 0, 0.84);
            return $g;
        case 'set3mini':
            $g  = '<rect x="-188" y="-36" width="376" height="36" rx="14" fill="#D8CDB2"/>';
            $g .= '<rect x="-188" y="-38" width="376" height="14" rx="7" fill="#F4EDDD"/>';
            $g .= place(cleanser_carton(0.82, true), -122, -30);
            $g .= place(serum(0.66), 0, -30);
            $g .= place(jar_core(), 112, -30, 0, 0.62);
            return $g;
        case 'soap':
            return soap(1.0);
        case 'cloths':
            return cloths(0.98);
        case 'duo':
            $g  = place(wash_core(), -70, 0, 0, 0.98);
            $g .= place(pearl_carton(0.92), 66, 0);
            return $g;
        case 'bundle-glow':
            $g  = place(pouch(['MORINGA', 'GLOW'], 'DAILY GREENS', '330g · 30 SERVINGS', '#6F8447', '#4F6231', '#93A765', true), -122, 0, 0, 0.86);
            $g .= place(cleanser_carton(0.68), -14, 0);
            $g .= place(serum(0.64), 58, 0);
            $g .= place(jar_core(), 152, 0, 0, 0.70);
            $g .= place(gift_tag(), 208, -150, 14, 0.72);
            return $g;
        case 'bundle-inside':
            $g  = place(pouch(['MORINGA', 'GLOW'], 'DAILY GREENS', '330g · 30 SERVINGS', '#6F8447', '#4F6231', '#93A765', true), -116, 0, 0, 0.86);
            $g .= place(wash_core(), 46, 0, 0, 0.80);
            $g .= place(pearl_carton(0.70), 150, 0);
            $g .= place(gift_tag(), 206, -150, 14, 0.70);
            return $g;
    }
    return '';
}

/* ------------------------------------------------------------------ */
/*  Palettes & scenes                                                  */
/* ------------------------------------------------------------------ */
function palette(string $tone): array {
    $p = [
        'sage'  => ['bg1' => '#F8F4EA', 'bg2' => '#EAE4D3', 'a1' => '#DDE4CB', 'a2' => '#C8D2AF', 'accent' => '#556B2F', 'deep' => '#3A4520', 'cream' => '#FBF6E9', 'plinth' => '#EFE7D5', 'plinthSide' => '#D9CEB5', 'ink' => '#3A4520', 'soft' => '#A8B48A'],
        'sand'  => ['bg1' => '#F9F3E6', 'bg2' => '#EFE3CE', 'a1' => '#EADBC1', 'a2' => '#D9C39C', 'accent' => '#6E6438', 'deep' => '#3A4520', 'cream' => '#FCF8EF', 'plinth' => '#F1E8D6', 'plinthSide' => '#D9CBB0', 'ink' => '#3A4520', 'soft' => '#C2AE86'],
        'clay'  => ['bg1' => '#F8F0E4', 'bg2' => '#EDDDCB', 'a1' => '#E7D1B9', 'a2' => '#D4B390', 'accent' => '#8A6039', 'deep' => '#3A4520', 'cream' => '#FCF6EC', 'plinth' => '#F0E4D2', 'plinthSide' => '#D8C2A6', 'ink' => '#3A4520', 'soft' => '#C7A17B'],
        'olive' => ['bg1' => '#38441D', 'bg2' => '#4C5B29', 'a1' => '#62743A', 'a2' => '#47572A', 'accent' => '#DCE3CA', 'deep' => '#F6F1E6', 'cream' => '#F6F1E6', 'plinth' => '#EAE2CF', 'plinthSide' => '#C9BEA3', 'ink' => '#F6F1E6', 'soft' => '#93A765'],
    ];
    return $p[$tone] ?? $p['sage'];
}

function svg_head(int $w, int $h): string {
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" role="img" aria-hidden="true">';
}
function blur_def(): string {
    $id = uid('bl');
    return '<filter id="' . $id . '" x="-40%" y="-80%" width="180%" height="260%"><feGaussianBlur stdDeviation="18"/></filter>';
}

function product_scene(string $art, int $variant, string $tone): string {
    $p = palette($tone);
    $w = 900; $h = 1100;
    $bgId = uid('bg'); $archId = uid('ar'); $blur = uid('bl');
    $s  = svg_head($w, $h);
    $s .= '<defs>'
        . '<linearGradient id="' . $bgId . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $p['bg1'] . '"/><stop offset="1" stop-color="' . $p['bg2'] . '"/></linearGradient>'
        . '<linearGradient id="' . $archId . '" x1="0" y1="0" x2="0.4" y2="1"><stop offset="0" stop-color="' . $p['a1'] . '"/><stop offset="1" stop-color="' . $p['a2'] . '"/></linearGradient>'
        . '<filter id="' . $blur . '" x="-40%" y="-120%" width="180%" height="340%"><feGaussianBlur stdDeviation="18"/></filter>'
        . '</defs>';
    $s .= '<rect width="' . $w . '" height="' . $h . '" fill="url(#' . $bgId . ')"/>';

    $baseScale = [
        'pouch' => 1.22, 'pouch-mini' => 1.34, 'set3' => 1.2, 'set3mini' => 1.24, 'soap' => 1.28,
        'cloths' => 1.22, 'duo' => 1.24, 'bundle-glow' => 1.16, 'bundle-inside' => 1.18,
    ][$art] ?? 1.0;

    if ($variant === 1) {
        // arch + pedestal
        $s .= '<path d="M 120 908 L 120 512 A 330 330 0 0 1 780 512 L 780 908 Z" fill="url(#' . $archId . ')"/>';
        $s .= '<path d="M 152 906 L 152 520 A 298 298 0 0 1 748 520 L 748 906" fill="none" stroke="' . $p['cream'] . '" stroke-opacity="0.55" stroke-width="2.5"/>';
        $s .= '<circle cx="450" cy="548" r="205" fill="' . $p['cream'] . '" opacity="' . ($tone === 'olive' ? '0.10' : '0.30') . '"/>';
        $s .= place(sprig($p['soft'], 0.75), 786, 470, 142, 1.1);
        $s .= '<ellipse cx="450" cy="906" rx="340" ry="54" fill="' . $p['plinthSide'] . '"/>';
        $s .= '<ellipse cx="450" cy="896" rx="340" ry="52" fill="' . $p['plinth'] . '"/>';
        $s .= '<ellipse cx="450" cy="874" rx="215" ry="30" fill="#1F2711" opacity="0.28" filter="url(#' . $blur . ')"/>';
        $s .= place(draw_art($art), 450, 868, 0, $baseScale);
        $s .= place(sprig($p['accent'], 0.92), 132, 1016, -20, 1.55);
        $s .= star4(226, 300, 1.4, $p['deep'], 0.55);
        $s .= star4(720, 250, 1.0, $p['deep'], 0.45);
        $s .= star4(184, 430, 0.8, $p['deep'], 0.5);
    } elseif ($variant === 2) {
        $s .= '<circle cx="238" cy="262" r="212" fill="' . $p['cream'] . '" opacity="' . ($tone === 'olive' ? '0.12' : '0.55') . '"/>';
        $s .= '<circle cx="238" cy="262" r="238" fill="none" stroke="' . $p['accent'] . '" stroke-opacity="0.28" stroke-width="2.5"/>';
        $s .= '<text x="842" y="186" text-anchor="end" font-family="Georgia, \'Times New Roman\', serif" font-style="italic" font-size="116" font-weight="600" fill="' . $p['ink'] . '" opacity="' . ($tone === 'olive' ? '0.20' : '0.16') . '">riahgh</text>';
        $s .= '<rect x="54" y="906" width="792" height="130" rx="64" fill="' . $p['plinthSide'] . '"/>';
        $s .= '<rect x="54" y="886" width="792" height="130" rx="64" fill="' . $p['plinth'] . '"/>';
        $s .= '<ellipse cx="530" cy="868" rx="230" ry="32" fill="#1F2711" opacity="0.28" filter="url(#' . $blur . ')"/>';
        $s .= place(sprig($p['accent'], 0.85), 104, 1052, -16, 1.7);
        $s .= place(sprig($p['soft'], 0.7), 806, 500, 152, 1.25);
        $s .= place(draw_art($art), 525, 858, -3, $baseScale * 1.08);
        $s .= star4(760, 620, 1.2, $p['ink'], 0.4);
        $s .= star4(150, 640, 1.0, $p['ink'], 0.4);
    } else {
        // editorial flat-lay
        $s .= '<path d="M -80 80 L 560 -40 L 660 330 L -20 470 Z" fill="' . $p['soft'] . '" opacity="' . ($tone === 'olive' ? '0.22' : '0.38') . '"/>';
        $s .= '<circle cx="760" cy="820" r="250" fill="' . $p['cream'] . '" opacity="' . ($tone === 'olive' ? '0.10' : '0.42') . '"/>';
        $s .= '<g transform="translate(430,820) rotate(-5)">'
            . '<rect x="-238" y="-42" width="476" height="112" rx="56" fill="' . $p['plinthSide'] . '"/>'
            . '<rect x="-238" y="-58" width="476" height="112" rx="56" fill="' . $p['plinth'] . '"/>'
            . '</g>';
        $s .= '<ellipse cx="430" cy="828" rx="200" ry="30" fill="#1F2711" opacity="0.22" filter="url(#' . $blur . ')"/>';
        $s .= place(draw_art($art), 430, 822, -5, $baseScale * 0.86);
        $s .= place(sprig($p['accent'], 0.9), 118, 1000, -30, 1.9);
        $s .= place(sprig($p['soft'], 0.85), 826, 990, 168, 1.45);
        foreach ([[710, 1010, 26, 0], [762, 1042, 16, 1], [670, 1052, 12, 2], [806, 1000, 10, 3]] as $b) {
            $s .= '<circle cx="' . $b[0] . '" cy="' . $b[1] . '" r="' . $b[2] . '" fill="' . $p['cream'] . '" stroke="' . $p['accent'] . '" stroke-opacity="0.4" stroke-width="2"/>';
            $s .= '<circle cx="' . ($b[0] - $b[2] * 0.3) . '" cy="' . ($b[1] - $b[2] * 0.3) . '" r="' . ($b[2] * 0.24) . '" fill="#FFFFFF" opacity="0.8"/>';
        }
        $s .= '<text x="450" y="1072" text-anchor="middle" font-family="Georgia, \'Times New Roman\', serif" font-style="italic" font-size="44" font-weight="600" letter-spacing="6" fill="' . $p['ink'] . '" opacity="0.55">riahgh</text>';
        $s .= star4(180, 250, 1.4, $p['ink'], 0.5);
        $s .= star4(740, 300, 1.0, $p['ink'], 0.45);
    }
    $s .= '</svg>';
    return $s;
}

/* ------------------------------------------------------------------ */
/*  Collection covers                                                  */
/* ------------------------------------------------------------------ */
function collection_cover(string $slug, string $name, string $eyebrow, string $tone): string {
    $p = palette($tone);
    $w = 900; $h = 1100;
    $bgId = uid('bg'); $archId = uid('ar'); $blur = uid('bl');
    $s  = svg_head($w, $h);
    $s .= '<defs>'
        . '<linearGradient id="' . $bgId . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $p['bg1'] . '"/><stop offset="1" stop-color="' . $p['bg2'] . '"/></linearGradient>'
        . '<linearGradient id="' . $archId . '" x1="0" y1="0" x2="0.4" y2="1"><stop offset="0" stop-color="' . $p['a1'] . '"/><stop offset="1" stop-color="' . $p['a2'] . '"/></linearGradient>'
        . '<filter id="' . $blur . '" x="-40%" y="-120%" width="180%" height="340%"><feGaussianBlur stdDeviation="16"/></filter>'
        . '</defs>';
    $s .= '<rect width="' . $w . '" height="' . $h . '" fill="url(#' . $bgId . ')"/>';
    $s .= '<path d="M 110 840 L 110 430 A 340 340 0 0 1 790 430 L 790 840 Z" fill="url(#' . $archId . ')"/>';
    $s .= '<path d="M 142 840 L 142 438 A 308 308 0 0 1 758 438 L 758 840" fill="none" stroke="' . $p['cream'] . '" stroke-opacity="0.5" stroke-width="2.5"/>';
    $s .= '<circle cx="450" cy="450" r="200" fill="' . $p['cream'] . '" opacity="' . ($tone === 'olive' ? '0.10' : '0.28') . '"/>';
    $s .= place(sprig($p['soft'], 0.75), 800, 420, 146, 1.05);
    $s .= '<ellipse cx="450" cy="812" rx="300" ry="44" fill="' . $p['plinthSide'] . '"/>';
    $s .= '<ellipse cx="450" cy="802" rx="300" ry="42" fill="' . $p['plinth'] . '"/>';
    $s .= '<ellipse cx="450" cy="784" rx="190" ry="26" fill="#1F2711" opacity="0.26" filter="url(#' . $blur . ')"/>';
    switch ($slug) {
        case 'wellness':
            $s .= place(draw_art('pouch'), 405, 772, 0, 0.92);
            $s .= place(draw_art('pouch-mini'), 610, 768, 9, 0.86);
            break;
        case 'skin':
            $s .= place(draw_art('set3'), 450, 770, 0, 0.92);
            break;
        case 'feminine':
            $s .= place(draw_art('duo'), 450, 774, 0, 0.95);
            break;
        case 'bundles':
            $s .= place(draw_art('bundle-glow'), 450, 774, 0, 0.92);
            break;
    }
    $s .= place(sprig($p['accent'], 0.9), 124, 960, -22, 1.25);
    $s .= star4(690, 250, 1.1, $p['deep'], 0.5);
    $s .= star4(210, 320, 0.9, $p['deep'], 0.45);
    // label plate (always deep olive with ivory type)
    $s .= '<rect x="44" y="866" width="812" height="190" rx="30" fill="#3A4520"/>';
    $s .= '<text x="86" y="916" font-family="Arial, Helvetica, sans-serif" font-size="15" font-weight="700" letter-spacing="3.5" fill="#F6F1E6" opacity="0.72">' . x(strtoupper($eyebrow)) . '</text>';
    $s .= '<text x="86" y="990" font-family="Georgia, \'Times New Roman\', serif" font-size="56" font-weight="600" fill="#F6F1E6">' . x($name) . '</text>';
    $s .= '<circle cx="774" cy="962" r="38" fill="none" stroke="#F6F1E6" stroke-opacity="0.5" stroke-width="2"/>';
    $s .= '<path d="M 760 962 L 788 962 M 778 952 L 788 962 L 778 972" fill="none" stroke="#F6F1E6" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>';
    $s .= '</svg>';
    return $s;
}

/* ------------------------------------------------------------------ */
/*  Editorial portraits                                                */
/* ------------------------------------------------------------------ */
function portrait_hero(): string {
    $w = 900; $h = 1080;
    $bgId = uid('bg'); $archId = uid('ar');
    $s  = svg_head($w, $h);
    $s .= '<defs>'
        . '<linearGradient id="' . $bgId . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#EFE6D3"/><stop offset="1" stop-color="#DCCDB1"/></linearGradient>'
        . '<linearGradient id="' . $archId . '" x1="0" y1="0" x2="0.4" y2="1"><stop offset="0" stop-color="#61743A"/><stop offset="1" stop-color="#33401B"/></linearGradient>'
        . '</defs>';
    $s .= '<rect width="' . $w . '" height="' . $h . '" fill="url(#' . $bgId . ')"/>';
    // arch window
    $s .= '<path d="M 58 1080 L 58 486 A 392 392 0 0 1 842 486 L 842 1080 Z" fill="url(#' . $archId . ')"/>';
    $s .= '<path d="M 94 1080 L 94 494 A 356 356 0 0 1 806 494 L 806 1080" fill="none" stroke="#F6F1E6" stroke-opacity="0.45" stroke-width="3"/>';
    $s .= '<circle cx="450" cy="470" r="248" fill="#D9BE86" opacity="0.92"/>';
    $s .= '<circle cx="450" cy="470" r="278" fill="none" stroke="#F6F1E6" stroke-opacity="0.28" stroke-width="2.5"/>';
    $s .= '<path d="M 58 1000 Q 450 900 842 1000 L 842 1080 L 58 1080 Z" fill="#2A3416" opacity="0.55"/>';
    // neck
    $s .= '<path d="M 406 628 L 494 628 L 506 812 Q 450 856 394 812 Z" fill="#7C4E30"/>';
    $s .= '<path d="M 406 660 Q 450 706 494 660 L 494 628 L 406 628 Z" fill="#5E3A24" opacity="0.55"/>';
    // robe / shoulders
    $s .= '<path d="M 148 1080 C 164 902 286 824 392 802 L 508 802 C 614 824 736 902 752 1080 Z" fill="#EFE6D2"/>';
    $s .= '<path d="M 148 1080 C 160 910 250 838 372 806 L 352 1080 Z" fill="#DCE3CA"/>';
    $s .= '<path d="M 752 1080 C 740 910 650 838 528 806 L 548 1080 Z" fill="#CBD6B2"/>';
    $s .= '<path d="M 388 804 L 450 916 L 512 804 L 530 818 L 450 962 L 370 818 Z" fill="#B5A27F" opacity="0.55"/>';
    $s .= '<path d="M 370 818 C 352 940 350 1010 356 1080 L 300 1080 C 300 960 330 862 370 818 Z" fill="#556B2F" opacity="0.9"/>';
    $s .= '<path d="M 530 818 C 548 940 550 1010 544 1080 L 600 1080 C 600 960 570 862 530 818 Z" fill="#3A4520" opacity="0.9"/>';
    // ears
    $s .= '<ellipse cx="350" cy="466" rx="20" ry="32" fill="#7C4E30"/>';
    $s .= '<ellipse cx="550" cy="466" rx="20" ry="32" fill="#7C4E30"/>';
    // headwrap back / crown
    $s .= '<path d="M 322 464 C 296 330 348 236 450 222 C 566 206 626 306 596 462 C 590 392 562 346 520 328 C 470 304 386 326 350 402 C 334 432 326 448 322 464 Z" fill="#3A4520"/>';
    $s .= '<path d="M 366 276 C 388 182 530 172 572 262 C 598 312 580 344 562 348 C 540 292 458 262 366 276 Z" fill="#4E5D2B"/>';
    $s .= '<path d="M 342 386 C 372 312 438 268 520 268" fill="none" stroke="#D9BE86" stroke-opacity="0.65" stroke-width="7" stroke-linecap="round"/>';
    $s .= '<path d="M 332 424 C 364 350 432 300 548 300" fill="none" stroke="#D9BE86" stroke-opacity="0.4" stroke-width="6" stroke-linecap="round"/>';
    $s .= '<path d="M 396 258 C 416 214 470 196 520 208" fill="none" stroke="#D9BE86" stroke-opacity="0.55" stroke-width="6" stroke-linecap="round"/>';
    $s .= '<path d="M 574 300 C 592 316 600 338 598 360" fill="none" stroke="#2C3616" stroke-opacity="0.6" stroke-width="8" stroke-linecap="round"/>';
    // face
    $s .= '<path d="M 356 424 C 356 334 398 306 450 306 C 502 306 544 334 544 424 C 544 516 510 584 450 602 C 390 584 356 516 356 424 Z" fill="#8A5A3C"/>';
    $s .= '<ellipse cx="450" cy="366" rx="58" ry="30" fill="#A66E4A" opacity="0.45"/>';
    $s .= '<ellipse cx="394" cy="492" rx="30" ry="20" fill="#B96E57" opacity="0.28"/>';
    $s .= '<ellipse cx="506" cy="492" rx="30" ry="20" fill="#B96E57" opacity="0.28"/>';
    // brows
    $s .= '<path d="M 386 416 Q 408 402 432 412" fill="none" stroke="#241810" stroke-width="6.5" stroke-linecap="round"/>';
    $s .= '<path d="M 514 416 Q 492 402 468 412" fill="none" stroke="#241810" stroke-width="6.5" stroke-linecap="round"/>';
    // closed eyes
    $s .= '<path d="M 390 448 Q 411 464 432 448" fill="none" stroke="#231810" stroke-width="6" stroke-linecap="round"/>';
    $s .= '<path d="M 468 448 Q 489 464 510 448" fill="none" stroke="#231810" stroke-width="6" stroke-linecap="round"/>';
    $s .= '<path d="M 390 448 L 382 454 M 510 448 L 518 454" stroke="#231810" stroke-width="4" stroke-linecap="round"/>';
    // nose
    $s .= '<path d="M 450 442 Q 440 490 450 500 Q 458 506 466 498" fill="none" stroke="#5A3723" stroke-width="5" stroke-linecap="round"/>';
    // lips
    $s .= '<path d="M 420 534 Q 438 520 450 528 Q 462 520 480 534 Q 450 542 420 534 Z" fill="#8A3F2E"/>';
    $s .= '<path d="M 423 537 Q 450 566 477 537 Q 450 547 423 537 Z" fill="#A8503A"/>';
    $s .= '<path d="M 438 545 Q 450 551 462 545" fill="none" stroke="#D08A6E" stroke-width="3" stroke-linecap="round" opacity="0.6"/>';
    // earrings
    $s .= '<circle cx="346" cy="528" r="27" fill="none" stroke="#E0BE78" stroke-width="6"/>';
    $s .= '<circle cx="554" cy="528" r="27" fill="none" stroke="#E0BE78" stroke-width="6"/>';
    $s .= '<circle cx="346" cy="500" r="6" fill="#E0BE78"/>';
    $s .= '<circle cx="554" cy="500" r="6" fill="#E0BE78"/>';
    // necklace
    $s .= '<path d="M 408 792 Q 450 842 492 792" fill="none" stroke="#E0BE78" stroke-width="4" opacity="0.85"/>';
    // foliage foreground
    $s .= place(sprig('#A8B48A', 0.95), 118, 1080, -18, 1.8);
    $s .= place(sprig('#556B2F', 0.95), 792, 1080, 22, 1.65);
    $s .= star4(176, 250, 1.5, '#F6F1E6', 0.8);
    $s .= star4(742, 196, 1.1, '#F6F1E6', 0.7);
    $s .= star4(716, 640, 0.9, '#F6F1E6', 0.6);
    $s .= '</svg>';
    return $s;
}

function portrait_founder(): string {
    $w = 900; $h = 1080;
    $bgId = uid('bg'); $blobId = uid('blob');
    $s  = svg_head($w, $h);
    $s .= '<defs>'
        . '<linearGradient id="' . $bgId . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#E9EDDD"/><stop offset="1" stop-color="#CFD9BB"/></linearGradient>'
        . '<linearGradient id="' . $blobId . '" x1="0" y1="0" x2="0.6" y2="1"><stop offset="0" stop-color="#F8F3E8"/><stop offset="1" stop-color="#EDE4D1"/></linearGradient>'
        . '</defs>';
    $s .= '<rect width="' . $w . '" height="' . $h . '" fill="url(#' . $bgId . ')"/>';
    $s .= '<path d="M 70 1080 L 70 400 A 380 380 0 0 1 830 400 L 830 1080" fill="none" stroke="#556B2F" stroke-opacity="0.28" stroke-width="3"/>';
    $s .= '<path d="M 190 820 C 150 560 220 260 450 230 C 690 200 770 480 730 760 C 700 930 560 980 440 980 C 310 980 220 940 190 820 Z" fill="url(#' . $blobId . ')"/>';
    // neck
    $s .= '<path d="M 408 612 L 492 612 L 504 792 Q 450 836 396 792 Z" fill="#7C4E30"/>';
    $s .= '<path d="M 408 642 Q 450 688 492 642 L 492 612 L 408 612 Z" fill="#5E3A24" opacity="0.5"/>';
    // blazer
    $s .= '<path d="M 128 1080 C 150 902 280 824 392 800 L 508 800 C 620 824 750 902 772 1080 Z" fill="#556B2F"/>';
    $s .= '<path d="M 392 800 L 450 946 L 508 800 L 528 816 L 450 990 L 372 816 Z" fill="#F6F1E6"/>';
    $s .= '<path d="M 392 800 C 344 880 310 990 300 1080 L 196 1080 C 214 930 290 846 392 800 Z" fill="#3A4520"/>';
    $s .= '<path d="M 508 800 C 556 880 590 990 600 1080 L 704 1080 C 686 930 610 846 508 800 Z" fill="#3A4520"/>';
    $s .= '<path d="M 450 946 L 450 1080" stroke="#2E3818" stroke-width="5" opacity="0.5"/>';
    $s .= '<circle cx="466" cy="1010" r="7" fill="#D9BE86"/><circle cx="466" cy="1050" r="7" fill="#D9BE86"/>';
    // necklace
    $s .= '<path d="M 408 766 Q 450 818 492 766" fill="none" stroke="#E0BE78" stroke-width="4"/>';
    $s .= '<circle cx="450" cy="806" r="7" fill="#E0BE78"/>';
    // ears
    $s .= '<ellipse cx="350" cy="466" rx="20" ry="32" fill="#7C4E30"/>';
    $s .= '<ellipse cx="550" cy="466" rx="20" ry="32" fill="#7C4E30"/>';
    // hair
    $s .= '<circle cx="450" cy="222" r="84" fill="#241B12"/>';
    $s .= '<path d="M 332 446 C 318 332 368 268 450 264 C 534 260 584 330 568 446 C 560 384 522 344 450 340 C 384 338 344 372 332 446 Z" fill="#241B12"/>';
    // curls texture
    $curls = [[396, 176, 26], [444, 152, 30], [496, 172, 28], [520, 214, 24], [410, 222, 24], [462, 208, 26], [376, 262, 20], [530, 262, 20]];
    foreach ($curls as $c) {
        $s .= '<circle cx="' . $c[0] . '" cy="' . $c[1] . '" r="' . $c[2] . '" fill="none" stroke="#4A3624" stroke-width="4" opacity="0.75"/>';
    }
    $curl2 = [[368, 344, 15], [396, 330, 15], [428, 320, 15], [460, 316, 15], [492, 320, 15], [524, 332, 15], [548, 352, 14]];
    foreach ($curl2 as $c) {
        $s .= '<circle cx="' . $c[0] . '" cy="' . $c[1] . '" r="' . $c[2] . '" fill="#241B12"/>';
    }
    // face
    $s .= '<path d="M 356 426 C 356 340 398 314 450 314 C 502 314 544 340 544 426 C 544 518 510 586 450 604 C 390 586 356 518 356 426 Z" fill="#8A5A3C"/>';
    $s .= '<ellipse cx="450" cy="372" rx="56" ry="28" fill="#A66E4A" opacity="0.45"/>';
    $s .= '<ellipse cx="392" cy="494" rx="30" ry="20" fill="#B96E57" opacity="0.3"/>';
    $s .= '<ellipse cx="508" cy="494" rx="30" ry="20" fill="#B96E57" opacity="0.3"/>';
    // brows
    $s .= '<path d="M 384 418 Q 406 402 432 412" fill="none" stroke="#241810" stroke-width="6.5" stroke-linecap="round"/>';
    $s .= '<path d="M 516 418 Q 494 402 468 412" fill="none" stroke="#241810" stroke-width="6.5" stroke-linecap="round"/>';
    // open eyes
    $s .= '<path d="M 388 448 Q 410 432 432 448 Q 410 460 388 448 Z" fill="#FBF6E9"/>';
    $s .= '<path d="M 468 448 Q 490 432 512 448 Q 490 460 468 448 Z" fill="#FBF6E9"/>';
    $s .= '<circle cx="411" cy="447" r="8" fill="#2A1C12"/><circle cx="489" cy="447" r="8" fill="#2A1C12"/>';
    $s .= '<circle cx="408" cy="444" r="2.5" fill="#FFFFFF" opacity="0.85"/><circle cx="486" cy="444" r="2.5" fill="#FFFFFF" opacity="0.85"/>';
    $s .= '<path d="M 388 448 Q 410 432 432 448" fill="none" stroke="#231810" stroke-width="5" stroke-linecap="round"/>';
    $s .= '<path d="M 468 448 Q 490 432 512 448" fill="none" stroke="#231810" stroke-width="5" stroke-linecap="round"/>';
    // nose
    $s .= '<path d="M 450 444 Q 440 492 450 502 Q 458 508 466 500" fill="none" stroke="#5A3723" stroke-width="5" stroke-linecap="round"/>';
    // smile
    $s .= '<path d="M 418 534 Q 450 546 482 534 Q 450 568 418 534 Z" fill="#8A3F2E"/>';
    $s .= '<path d="M 430 540 Q 450 548 470 540 Q 450 556 430 540 Z" fill="#FBF6E9"/>';
    $s .= '<path d="M 414 532 Q 450 544 486 532" fill="none" stroke="#6B2E20" stroke-width="4" stroke-linecap="round"/>';
    // earrings
    $s .= '<circle cx="346" cy="530" r="27" fill="none" stroke="#E0BE78" stroke-width="6"/>';
    $s .= '<circle cx="554" cy="530" r="27" fill="none" stroke="#E0BE78" stroke-width="6"/>';
    // foliage
    $s .= place(sprig('#556B2F', 0.85), 110, 1080, -22, 1.6);
    $s .= place(sprig('#6F8447', 0.85), 800, 1080, 26, 1.45);
    $s .= star4(180, 220, 1.3, '#556B2F', 0.55);
    $s .= star4(760, 250, 1.0, '#556B2F', 0.5);
    $s .= '</svg>';
    return $s;
}

/* ------------------------------------------------------------------ */
/*  Write files                                                        */
/* ------------------------------------------------------------------ */
$catalogue = json_decode(file_get_contents("$root/data/products.json"), true);
$variants = ['1' => 1, '2' => 2, '3' => 3];
$count = 0;
foreach ($catalogue as $prod) {
    foreach ($variants as $suffix => $variant) {
        $file = $dirs['products'] . '/' . $prod['slug'] . '-' . $suffix . '.svg';
        file_put_contents($file, product_scene($prod['art'], $variant, $prod['art_tone']));
        $count++;
    }
}

$collections = json_decode(file_get_contents("$root/data/collections.json"), true);
foreach ($collections as $col) {
    file_put_contents($dirs['collections'] . '/' . $col['slug'] . '.svg', collection_cover($col['slug'], $col['name'], $col['eyebrow'], $col['tone']));
    $count++;
}

file_put_contents($dirs['art'] . '/hero.svg', portrait_hero());
file_put_contents($dirs['art'] . '/founder.svg', portrait_founder());
$count += 2;

echo "Generated $count SVG files.\n";
