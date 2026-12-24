<?php
if ( PHP_SAPI !== 'cli' ) exit;
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
function is_user_logged_in() { return $GLOBALS['member']; }
function swg_crs_staff_portal_access() { return is_user_logged_in() && !empty($GLOBALS['staff']); }
function current_user_can($cap) { return $GLOBALS['allowed'] && $cap==='edit_theme_options'; }
function wp_verify_nonce($value,$action) { return $value==='ok' && $action==='update-nav_menu'; }
function wp_unslash($value) { return $value; }
function get_post_meta($id,$key,$single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta($id,$key,$value) { $GLOBALS['meta'][$id][$key]=$value; }
function delete_post_meta($id,$key) { unset($GLOBALS['meta'][$id][$key]); }
function verify_menu($ok) { if (!$ok) throw new RuntimeException('Menu check failed on line '.debug_backtrace()[0]['line']); }
require __DIR__.'/../swg-auth/includes/swg-auth-menu-visibility.php';
$allowed=true;
$member=false;
foreach ([5=>4,4=>3,1=>0,2=>0,3=>1] as $id=>$parent) {
    $items[$id]=(object)['ID'=>$id,'menu_item_parent'=>$parent,'classes'=>in_array($id,[1,3,4])?['menu-item-has-children','custom']:[]];
}
verify_menu(swg_auth_visible_menu_items($items)===$items);
$_POST=['swg_menu_visibility'=>[2=>'guest',3=>'member'],'update-nav-menu-nonce'=>'ok'];
foreach ([2,3] as $id) swg_auth_save_menu_visibility(1,$id);
$visible=swg_auth_visible_menu_items($items);
verify_menu(array_keys($visible)===[1,2]);
verify_menu(array_values($visible[1]->classes)===['custom']);
$member=true;
verify_menu(array_keys(swg_auth_visible_menu_items($items))===[5,4,1,3]);
verify_menu(count($items[1]->classes)===2);
foreach ([[false,'ok','all'],[true,'bad','all'],[true,'ok','invalid'],[true,'ok',null]] as [$allowed,$nonce,$value]) {
    $_POST=['swg_menu_visibility'=>[2=>$value],'update-nav-menu-nonce'=>$nonce];
    swg_auth_save_menu_visibility(1,2);
    verify_menu(!isset(swg_auth_visible_menu_items($items)[2]));
}
$_POST['swg_menu_visibility'][2]='all';
swg_auth_save_menu_visibility(1,2);
verify_menu(swg_auth_visible_menu_items($items)===$items);
$_POST['swg_menu_visibility'][3]='staff';
swg_auth_save_menu_visibility(1,3);
verify_menu(array_keys(swg_auth_visible_menu_items($items))===[1,2]);
$staff=true;
verify_menu(swg_auth_visible_menu_items($items)===$items);
$member=false;
verify_menu(array_keys(swg_auth_visible_menu_items($items))===[1,2]);
echo "Menu visibility checks passed\n";
