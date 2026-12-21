<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

settings_errors();

// Get current tab
$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( $_GET['tab'] ) : 'general';
$active_css_subtab = isset( $_GET['css_subtab'] ) ? sanitize_text_field( $_GET['css_subtab'] ) : 'general';

?>

<div class="wrap">

  <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

  <nav class="nav-tab-wrapper">
    <a href="?page=swg-auth-settings&tab=general" class="nav-tab <?php echo $active_tab === 'general' ? 'nav-tab-active' : ''; ?>">General</a>
    <a href="?page=swg-auth-settings&tab=database" class="nav-tab <?php echo $active_tab === 'database' ? 'nav-tab-active' : ''; ?>">Database</a>
    <a href="?page=swg-auth-settings&tab=keys" class="nav-tab <?php echo $active_tab === 'keys' ? 'nav-tab-active' : ''; ?>">Secret Keys</a>
    <a href="?page=swg-auth-settings&tab=css" class="nav-tab <?php echo $active_tab === 'css' ? 'nav-tab-active' : ''; ?>">CSS</a>
  </nav>

  <form action="options.php" method="post">
    <?php
    if ( $active_tab === 'general' ) {
      settings_fields( 'swg-auth-settings-general' );
      do_settings_sections( 'swg-auth-settings-general' );
    } elseif ( $active_tab === 'database' ) {
      settings_fields( 'swg-auth-settings-database' );
      do_settings_sections( 'swg-auth-settings-database' );
    } elseif ( $active_tab === 'keys' ) {
      settings_fields( 'swg-auth-settings-keys' );
      do_settings_sections( 'swg-auth-settings-keys' );
      submit_button( 'Save Settings' );
      ?>
      <hr style="margin: 30px 0;">
      <h2>Server Configuration</h2>
      <p>Copy and paste this configuration into your SWG server config files:</p>
      <textarea id="swg-auth-cfg-output" readonly style="width: 100%; height: 200px; font-family: monospace; background-color: #f5f5f5; padding: 10px; border: 1px solid #ddd;"><?php
        $loginserver_key = get_option( 'swg-auth-loginserver-key', '' );
        $serverutility_key = get_option( 'swg-auth-serverutility-key', '' );
        $centralserver_key = get_option( 'swg-auth-centralserver-key', '' );
        
        echo "# LoginServer configuration\n";
        echo "loginServerKey=" . esc_html( $loginserver_key ) . "\n\n";
        
        echo "# ServerUtility configuration\n";
        echo "serverUtilityKey=" . esc_html( $serverutility_key ) . "\n\n";
        
        echo "# CentralServer configuration\n";
        echo "centralServerKey=" . esc_html( $centralserver_key ) . "\n";
      ?></textarea>
      <?php
    } elseif ( $active_tab === 'css' ) {
      // Use single option group for all CSS settings
      settings_fields( 'swg-auth-settings-css-all' );
      
      // Main CSS settings
      do_settings_sections( 'swg-auth-settings-css' );
      ?>
      <div class="swg-auth-css-subtabs">
        <h2 class="nav-tab-wrapper" style="margin-top: 20px;">
          <a href="#" class="nav-tab <?php echo $active_css_subtab === 'general' ? 'nav-tab-active' : ''; ?>" data-subtab="general">General Pages</a>
          <a href="#" class="nav-tab <?php echo $active_css_subtab === 'resources' ? 'nav-tab-active' : ''; ?>" data-subtab="resources">Resources Page</a>
          <a href="#" class="nav-tab <?php echo $active_css_subtab === 'widget' ? 'nav-tab-active' : ''; ?>" data-subtab="widget">Metrics Widget</a>
        </h2>
        <div class="swg-auth-subtab-content" data-subtab="general" style="display:none;">
          <?php do_settings_sections( 'swg-auth-settings-css-general' ); ?>
        </div>
        <div class="swg-auth-subtab-content" data-subtab="resources" style="display:none;">
          <?php do_settings_sections( 'swg-auth-settings-css-resources' ); ?>
        </div>
        <div class="swg-auth-subtab-content" data-subtab="widget" style="display:none;">
          <?php do_settings_sections( 'swg-auth-settings-css-widget' ); ?>
        </div>
      </div>
      <?php
    }
    
    // Only show submit button if NOT on keys tab (keys tab handles it separately)
    if ( $active_tab !== 'keys' ) {
      submit_button( 'Save Settings' );
    }
    ?>
  </form>

  <?php if ( 'database' === $active_tab && current_user_can( 'manage_options' ) ) : ?>
    <hr>
    <h2>Oracle connection</h2>
    <p><?php echo esc_html( swg_auth_has_oci8() ? 'OCI8 ' . phpversion( 'oci8' ) . ' · Oracle Client ' . oci_client_version() : 'OCI8 is unavailable.' ); ?></p>
    <?php
    if ( isset( $_POST['swg_auth_test_oci'] ) ) {
        check_admin_referer( 'swg_auth_test_oci' );
        $failure = swg_auth_oci_test_connection();
        printf( '<div class="notice notice-%s inline"><p>%s</p></div>', $failure ? 'error' : 'success',
            esc_html( $failure ?: 'Connection successful. Oracle returned the expected test result.' ) );
    }
    ?>
    <form method="post">
      <?php wp_nonce_field( 'swg_auth_test_oci' ); ?>
      <p>Save changes before testing. This check uses the saved database settings.</p>
      <?php submit_button( 'Test saved connection', 'secondary', 'swg_auth_test_oci' ); ?>
    </form>
  <?php endif; ?>

</div>
