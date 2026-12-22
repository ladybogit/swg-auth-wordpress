<?php
defined('ABSPATH') || exit;

// WordPress registration timestamps are UTC. Only completed days count in events.tab.
function swg_auth_veteran_seconds($user, $now = null) {
    if (!$user || empty($user->user_registered)) return 0;
    $created = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $user->user_registered, new DateTimeZone('UTC'));
    if (!$created || $created->format('Y-m-d H:i:s') !== $user->user_registered) return 0;
    $age = max(0, ($now ?? time()) - $created->getTimestamp());
    $extra = max(0, (int)get_user_meta($user->ID, 'swg-auth-entitlement-override', true));
    return (int)min(4294967295, $age + $extra);
}

function swg_auth_refresh_veteran_time($user, $now = null) {
    if (!$user) return 0;
    $seconds = swg_auth_veteran_seconds($user, $now);
    // Replace legacy first-login grants. Previously synchronized values are snapshots,
    // never a source of additional days on the next login.
    update_user_meta($user->ID, 'swg-auth-entitlement-total', $seconds);
    update_user_meta($user->ID, 'swg-auth-entitlement-entitled', $seconds);
    return $seconds;
}

function swg_auth_veteran_days($seconds) {
    return intdiv(max(0, (int)$seconds), 86400);
}
