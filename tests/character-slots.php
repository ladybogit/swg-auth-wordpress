<?php
// Standalone profile handler tests. No database access.
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function current_user_can($cap, ...$args) { return $cap !== $GLOBALS['denied']; }
function get_user_meta(...$args) { return $GLOBALS['station']; }
function wp_verify_nonce($nonce, $action) { return $nonce === $action; }
function wp_die($message) { throw new RuntimeException($message); }
function swg_auth_pg_connect() { throw new LogicException('Unexpected PostgreSQL write'); }
require __DIR__.'/../swg-auth/admin/swg-character-slots.php';

$station = '429800699';
$denied = '';
$valid = ['swg_slots'=>'3', 'swg_slots_before'=>'2', 'swg_slots_nonce'=>"swg_slots_7_{$station}_2"];
$_POST = [];
swg_auth_save_slots(7);
$_POST = ['swg_slots'=>'2'] + $valid;
swg_auth_save_slots(7);
$_POST = $valid;
foreach (['manage_options','edit_user'] as $denied) swg_auth_save_slots(7);
$denied = '';
foreach ([['swg_slots_nonce'=>'bad'], ['swg_slots_before'=>'0'], ['swg_slots'=>'-1'],
          ['swg_slots'=>'1.5'], ['swg_slots'=>[]], ['swg_slots'=>'2147483648']] as $edit) {
    $_POST = $edit + $valid;
    try { swg_auth_save_slots(7); } catch (RuntimeException $e) { continue; }
    throw new LogicException('Invalid submission accepted');
}
$_POST = $valid;
$station = '429800700';
try { swg_auth_save_slots(7); } catch (RuntimeException $e) {
    echo "Slot permissions, validation, unchanged values and station binding passed.\n";
    exit(0);
}
throw new LogicException('Changed Station ID accepted');
