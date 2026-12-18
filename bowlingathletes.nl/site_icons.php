<?php
// Alleen na bootstrap.php inladen. Val terug op lokaal Bowling Athletes-pictogram.
function site_icon_url(?string $url): string {
    if (!$url) return 'assets/smarticon.svg';
    $p = parse_url($url);
    if (!$p || strtolower((string)($p['scheme'] ?? '')) !== 'https' || empty($p['host']) || isset($p['port']) || isset($p['user']) || isset($p['pass'])) return 'assets/smarticon.svg';
    $host = strtolower((string)$p['host']);
    if (!preg_match('/^[a-z0-9.-]+$/D', $host) || !str_contains($host,'.') || str_ends_with($host,'.local')) return 'assets/smarticon.svg';
    return 'https://' . $host . '/favicon.ico';
}
function site_icon_img(?string $url, string $label, string $class = 'site-favicon'): string {
    return '<img class="'.h($class).'" src="'.h(site_icon_url($url)).'" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src=\'assets/smarticon.svg\'">';
}
