<?php
// Integration check for a disposable local swg_auth_test database with upstream schema.sql.
if (PHP_SAPI !== 'cli') exit;
if (!getenv('SWG_PG_TEST_PORT')) exit("Skipped PostgreSQL integration (set SWG_PG_TEST_PORT).\n");
define('ABSPATH',__DIR__);
$options=[
    'swg-auth-pg-name'=>'swg_auth_test', 'swg-auth-pg-ip'=>'127.0.0.1',
    'swg-auth-pg-port'=>getenv('SWG_PG_TEST_PORT'), 'swg-auth-pg-username'=>getenv('PGUSER') ?: 'swg',
    'swg-auth-pg-password'=>getenv('PGPASSWORD') ?: '',
];
function get_option($name,$default=''){return $GLOBALS['options'][$name]??$default;}
function check_pg($ok){if (!$ok) throw new RuntimeException('Check failed at line '.debug_backtrace()[0]['line']);}
function get_userdata($id){return (object)['ID'=>$id];}
function get_user_meta($id,$key,$single){return $GLOBALS['meta'][$key]??'';}
function user_can(...$args){return false;}
function absint($n){return abs((int)$n);}
function sanitize_text_field($s){return $s;}
function swg_auth_game_setting($id,$key,$access){return $access?'':'off';}
function add_action(...$args){}
function add_shortcode(...$args){}
function wp_style_is(...$args){return true;}
function wp_enqueue_script(...$args){}
function plugin_dir_path($file){return dirname($file).'/';}
function plugin_dir_url($file){return '/';}
function wp_unslash($s){return $s;}
function site_url(){return 'https://example.test';}
function plugins_url(){return '/plugins';}
function wp_date($format,$date){return gmdate('Y-m-d',$date);}
function esc_html($s){return htmlspecialchars($s);}
function esc_attr($s){return htmlspecialchars($s);}
function esc_url($s){return htmlspecialchars($s);}
require __DIR__.'/../swg-auth/includes/swg-auth-pgsql.php';
require __DIR__.'/../swg-auth/includes/swg-auth-subscription.php';
require __DIR__.'/../swg-auth/includes/swg-auth-account-store.php';
require __DIR__.'/../swg-auth/includes/swg-auth-tickets.php';
require __DIR__.'/../swg-auth/public/swg-auth-resources.php';
$options['swg-auth-pg-name']='swg;host=other';
check_pg(!swg_auth_pg_config());
$options['swg-auth-pg-name']='swg_auth_test';
check_pg(swg_auth_pg_test_connection()==='');
$db=swg_auth_pg_connect();
check_pg($db->query('SELECT current_database()')->fetchColumn()==='swg_auth_test');
check_pg(swg_auth_ensure_account_tables($db) && swg_auth_ensure_account_tables($db));
$station=4000000000;
$meta=['swg-auth-skip-tutorial'=>'on','swg-auth-feature-ids'=>"1:3\n2:10"];
check_pg(swg_auth_sync_account_features_to_pgsql(1,$station,90000,true));
$data=swg_auth_get_native_account_data($station);
check_pg($data['completed_tutorial']==='Y' && $data['account_extract']['CLOSE_DATE']===null);
$meta=['swg-auth-feature-ids'=>"2:9\n3:7",'swg-auth-subscription-until'=>1800000000];
check_pg(swg_auth_sync_account_features_to_pgsql(1,$station,91000,true));
$meta['swg-auth-feature-ids']='4:22';
$meta['swg-auth-account-extract-plan-desc']=str_repeat('X',256);
// Fail the final statement and confirm that earlier feature changes rolled back.
check_pg(!swg_auth_sync_account_features_to_pgsql(1,$station,92000,true));
$ids=$db->query('SELECT feature_id,amount FROM swg_auth_account_feature_ids WHERE station_id=-294967296 ORDER BY feature_id')->fetchAll(PDO::FETCH_KEY_PAIR);
check_pg(array_map('intval',$ids)===[2=>9,3=>7]);
$db->beginTransaction();
try {
    $db->exec("INSERT INTO planet_objects VALUES (91,'naboo');
        INSERT INTO clock VALUES (500,current_timestamp);
        INSERT INTO resource_types (resource_id,resource_name,resource_class,attributes,fractal_seeds,depleted_timestamp)
        SELECT i,'Sample '||i,'inorganic','','91 2:',510 FROM generate_series(1,52) i;
        INSERT INTO swg_characters(station_id,cluster_id,character_name,object_id) VALUES(-294967296,1,'Arden',1234567890123);
        INSERT INTO players(character_object,station_id,character_full_name) VALUES(1234567890123,-294967296,'Arden');
        INSERT INTO account_map VALUES(12,-294967296)");
    $db->commit();
} catch (Throwable $e) { $db->rollBack(); throw $e; }
$data=swg_auth_get_native_account_data($station);
check_pg($data['completed_tutorial']==='N' && (int)$data['account_extract']['TOTAL_ENTITLED_TIME']===91000);
check_pg($data['account_extract']['CLOSE_DATE']===gmdate('Y-m-d H:i:s',1800000000));
check_pg($data['characters'][0]['CHARACTER_NAME']==='Arden' && $data['players'][0]['CHARACTER_FULL_NAME']==='Arden');
check_pg(swg_auth_get_native_account_data($station,true)['characters']===$data['characters']);
check_pg($data['characters_loaded'] && isset(swg_crs_characters($station)['1:1234567890123']));
check_pg(swg_crs_characters(42,$message,$unavailable)===[] && !$unavailable);
check_pg(swg_crs_characters(4294967296,$message,$unavailable)===[] && $unavailable);
check_pg((int)$data['account_map'][0]['PARENT_ID']===12);
$db->exec('UPDATE account_extract SET user_id=-294967296 WHERE user_id=4000000000');
unset($meta['swg-auth-account-extract-plan-desc']);
check_pg(swg_auth_sync_account_features_to_pgsql(1,$station,93000,true));
check_pg((int)swg_auth_get_native_account_data($station)['account_extract']['USER_ID']===-294967296);
check_pg((int)$db->query('SELECT count(*) FROM account_extract WHERE user_id IN (4000000000,-294967296)')->fetchColumn()===1);
foreach (['1','2'] as $page){
    $_GET=['resource-class'=>'inorganic','display'=>'class','resource-page'=>$page];
    preg_match_all('/name="resource-name" value="([^"]+)"/',swg_auth_resources_html(),$matches);
    $pages[$page]=$matches[1];
}
check_pg(count($pages[1])===50 && count($pages[2])===2 && !array_intersect($pages[1],$pages[2]));
$_GET=['display'=>'single','resource-name'=>'Sample 3'];
check_pg(strpos(swg_auth_resources_html(),'Naboo')!==false);
echo "PostgreSQL integration passed\n";
