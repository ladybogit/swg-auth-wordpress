<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH',__DIR__);
define('DAY_IN_SECONDS',86400);
function add_filter($name,$callback,...$args) { $GLOBALS['hooks'][$name]=$callback; }
function add_action(...$args) {}
function verify_security($ok) { if (!$ok) throw new RuntimeException('Security regression'); }
require __DIR__.'/../swg-auth/includes/swg-security.php';
$headers=swg_security_headers(['x-frame-options'=>'DENY','X-Pingback'=>'test','Referrer-Policy'=>'no-referrer']);
verify_security(!isset($headers['X-Pingback']) && !isset($headers['X-Frame-Options']) && $headers['x-frame-options']==='DENY');
verify_security($headers['Referrer-Policy']==='no-referrer' && $headers['X-Content-Type-Options']==='nosniff');
verify_security($hooks['xmlrpc_methods'](['pingback.ping'=>1,'other'=>2])===['other'=>2]);
verify_security($hooks['map_meta_cap']([], 'edit_plugins')===['do_not_allow']);
verify_security($hooks['map_meta_cap'](['update_plugins'], 'update_plugins')===['update_plugins']);
foreach (['example.SVG','example.html','example.php.jpg'] as $name) verify_security(!empty(swg_security_upload(['name'=>$name])['error']));
foreach (['photo.jpg','theme.zip','document.pdf'] as $name) verify_security(swg_security_upload(['name'=>$name])===['name'=>$name]);
$data=(object)['last_checked'=>100000,'updates'=>[(object)['response'=>'latest','current'=>'7.2']]];
verify_security(swg_security_update_status($data,'core','7.2',100001)==='No update offered');
verify_security(swg_security_update_status($data,'custom','1',100001)==='Manual review required');
verify_security(swg_security_update_status($data,'core','7.2',200000)==='Check overdue or unavailable');
$data->response=['sample'=>['new_version'=>'2']];
verify_security(swg_security_update_status($data,'sample','1',100001)==='Update available to 2');
echo "Security tests passed\n";
