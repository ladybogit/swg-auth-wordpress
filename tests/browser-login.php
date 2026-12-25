<?php
// Run with php -n tests/browser-login.php. No network or database required.
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS',60);
define('HOUR_IN_SECONDS',3600);
function check($ok,$description) {
    if (!$ok) throw new RuntimeException($description);
}
function add_action(...$args) {}
function add_shortcode(...$args) {}
function add_filter($name,$callback,...$args) { $GLOBALS['filters'][$name]=$callback; }
function remove_filter($name,...$args) { unset($GLOBALS['filters'][$name]); }
function wp_unslash($v) { return stripslashes($v); }
function wp_salt($scheme) { return 'fixture'; }
function wp_hash($key) { return hash('sha256',$key); }
function wp_parse_url($url) { return parse_url($url); }
function home_url(...$args) { return 'https://example.org/'; }
function set_url_scheme($url,$scheme) { return preg_replace('~^http:~','https:',$url); }
function wp_validate_redirect($url,$fallback) { return $url; }
function get_transient($k) { return $GLOBALS['cache'][$k] ?? false; }
function set_transient($k,$v,$ttl) { check($ttl===600,'timeout'); $GLOBALS['cache'][$k]=$v; }
function delete_transient($k) { unset($GLOBALS['cache'][$k]); }
class WP_Error {
    public $code;
    function __construct($code,$message) { $this->code=$code; }
}
class WP_User {}
function user_can($id,$cap) { return $id===1 && $cap==='manage_options'; }
function wp_signon($credentials,$secure) {
    check($secure && $GLOBALS['filters']['secure_logged_in_cookie'](),'secure cookies');
    $expiry=$GLOBALS['filters']['auth_cookie_expiration'];
    check($expiry(86400,1)===28800 && $expiry(86400,2)===86400,'session limits');
    return $credentials['user_password']==='ok' ? new WP_User : new WP_Error('bad','fixture');
}
require __DIR__.'/../swg-auth/includes/swg-auth-login.php';
$t=1700000000;
$c=str_repeat('a',64);
$form=['swg_time'=>(string)$t,'swg_proof'=>swg_browser_proof($c,$t,'/user/',false)];
check(swg_browser_valid_form($form,$c,'/user/',false,$t+599),'valid form');
foreach ([[$c,'/user/',false,$t+600],[$c,'/user/',false,$t-1],[$c,'/',false,$t],
          [$c,'/user/',true,$t],[str_repeat('b',64),'/user/',false,$t]] as $args) {
    check(!swg_browser_valid_form($form,...$args),'invalid form accepted');
}
check(swg_browser_destination('/user/')==='https://example.org/user/','relative return');
foreach (['//other.example','https://example.org:444/','https://other.example/','https://user@example.org/'] as $url) {
    check(swg_browser_destination($url)==='','unsafe redirect');
}
foreach (['a','b'] as $login) {
    for ($i=0;$i<5;$i++) check(swg_browser_authenticate(['log'=>$login,'pwd'=>'bad'],'ip')->code==='swg_invalid','generic error');
    check(swg_browser_authenticate(['log'=>$login,'pwd'=>'ok'],'ip')->code==='swg_wait','pair limit');
}
check(swg_browser_authenticate(['log'=>'c','pwd'=>'ok'],'ip')->code==='swg_wait','IP limit');
check(swg_browser_authenticate(['log'=>'c','pwd'=>'ok'],'other') instanceof WP_User,'successful sign-in');
check(!isset($filters['auth_cookie_expiration']),'filter cleanup');
echo "Browser login checks passed\n";
