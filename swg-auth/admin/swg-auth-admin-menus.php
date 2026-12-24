<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

// Build the Admin Menus
add_action( 'admin_menu', 'swg_auth_admin_menus' );
function swg_auth_admin_menus() {

  add_menu_page(
    'SWG Auth',
    'SWG Auth',
    'administrator',
    'swg-auth-settings',
    'swg_auth_settings_html',
    'dashicons-swg',
    3
  );

  add_submenu_page(
    'swg-auth-settings',
    'SWG Auth Settings',
    'Settings',
    'administrator',
    'swg-auth-settings',
    'swg_auth_settings_html',
    1
  );

  add_submenu_page(
    'swg-auth-settings',
    'SWG Server Settings',
    'Server Settings',
    'administrator',
    'swg-auth-server-settings',
    'swg_auth_server_settings_html',
    1
  );

  add_submenu_page(
    'swg-auth-settings',
    'Server Config',
    'Server Config',
    'administrator',
    'swg-auth-server-config',
    'swg_auth_server_config_html',
    10
  );

  add_submenu_page(
    'swg-auth-settings',
    'Admin Command Reference',
    'Admin Commands',
    'manage_options',
    'swg-auth-admin-commands',
    'swg_auth_admin_commands_html',
    11
  );

}

// Include the Admin Menu HTML files
function swg_auth_settings_html() {
  if ( ! current_user_can( 'manage_options' ) ) {
    return;
  }
  include( plugin_dir_path( __FILE__ ) . 'html/swg-auth-settings-html.php' );
}

function swg_auth_server_settings_html() {
  if ( ! current_user_can( 'manage_options' ) ) {
    return;
  }
  $clusterNames = swg_cluster_names();
  if (!$clusterNames) {
    echo '<div class="wrap"><h1>SWG Server Settings</h1><p>Could not find unique galaxy names. Check the PostgreSQL connection and CLUSTER_LIST.NAME.</p></div>';
    return;
  }
  $name = array_key_exists('galaxy',$_GET) ? wp_unslash($_GET['galaxy']) : $clusterNames[0];
  if (!in_array($name,$clusterNames,true)) wp_die('Unknown galaxy. Reopen Server Settings.');
  swg_with_cluster($name, static function () use ($clusterNames) {
    include __DIR__.'/html/swg-auth-server-settings-html.php';
  });
}

function swg_auth_server_config_html() {
  if ( ! current_user_can( 'manage_options' ) ) {
    return;
  }
  include( plugin_dir_path( __FILE__ ) . 'html/swg-auth-server-config-html.php' );
}

function swg_auth_admin_commands_html() {
  if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'You do not have permission to view SWG admin commands.', 'swg-auth' ) );
  }
  include( plugin_dir_path( __FILE__ ) . 'html/swg-auth-admin-commands-html.php' );
}

// Include the Admin CSS
add_action( 'admin_enqueue_scripts', 'swg_auth_admin_enqueue_scripts' );
function swg_auth_admin_enqueue_scripts() {
  if ( in_array( $_GET['page'] ?? '', array('swg-auth-server-settings','swg-user-defaults'), true ) ) {
    wp_enqueue_style( 'swg-server-settings', plugins_url( 'css/swg-server-settings.css', __FILE__ ), array(), filemtime(__DIR__.'/css/swg-server-settings.css') );
  }
  if ( ( $_GET['page'] ?? '' ) === 'swg-auth-server-settings' ) {
    wp_enqueue_script( 'swg-server-settings', plugins_url( 'js/swg-server-settings.js', __FILE__ ), array(), filemtime(__DIR__.'/js/swg-server-settings.js'), true );
  }
  if ( isset( $_GET['page'] ) && 'swg-auth-admin-commands' === $_GET['page'] ) {
    wp_enqueue_style( 'swg-command-reference', plugins_url( 'css/swg-command-reference.css', __FILE__ ), array(), '1.0' );
    wp_enqueue_script( 'swg-command-reference', plugins_url( 'js/swg-command-reference.js', __FILE__ ), array(), '1.0', true );
  }
  wp_register_style( 'swg_auth_dashicons', plugins_url( '/swg-auth/admin/css/swg-auth-dashicons.css' ) );
  wp_enqueue_style( 'swg_auth_dashicons' );
}
