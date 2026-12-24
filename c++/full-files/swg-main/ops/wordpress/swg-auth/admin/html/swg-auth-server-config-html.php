<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

if ( ! current_user_can( 'manage_options' ) ) {
  return;
}

// Check for the secret keys
$loginserver_key = get_option( 'swg-auth-loginserver-key' );
$serverutility_key = get_option( 'swg-auth-serverutility-key' );
$centralserver_key = get_option( 'swg-auth-centralserver-key' );
$admin_command_bridge_key = get_option( 'swg-auth-admin-command-bridge-key', '' );
$account_bits_key = get_option( 'swg-auth-account-bits-key', '' );
$names = swg_cluster_names();
$keys = swg_ops_saved_keys();
if (!$names) $names = array_map('strval',array_keys(swg_ops_galaxies()));
$requested = is_string($_GET['galaxy'] ?? null) ? wp_unslash($_GET['galaxy']) : '';
$galaxy = in_array($requested,$names,true) ? $requested : ($names[0] ?? '');

?>

<div class="wrap">

<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
<?php if (count($names)>1) : ?>
  <form method="get"><input type="hidden" name="page" value="swg-auth-server-config">
  <label>Galaxy <select name="galaxy">
    <?php foreach ($names as $name) : ?><option value="<?php echo esc_attr($name); ?>" <?php selected($name,$galaxy); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?>
  </select></label> <button class="button">Load galaxy</button></form>
<?php endif; ?>
<?php if ($galaxy !== '') : ?>
  <p><a href="<?php echo esc_url(add_query_arg(['page'=>'swg-auth-server-settings','galaxy'=>rawurlencode($galaxy)],admin_url('admin.php'))); ?>">Edit server settings for <?php echo esc_html($galaxy); ?></a></p>
<?php endif; ?>

<p>This is the SWG Server Configuration you need. Edit these values in your existing configuration files, or else just paste all of it at the bottom of <kbd>localOptions.cfg</kbd>.</p>

<p><strong>Note:</strong> Always make sure you've downloaded and compiled the latest SWG src.</p>

<p>
  <code>
    [LoginServer]<br>
    useExternalAuth=true<br>
    <?php echo ( get_option( 'swg-auth-auth-type' ) === 'JsonWebAPI' ) ? "useJsonWebApi=true<br>" : ''; ?>
    externalAuthURL=<?php echo get_site_url(); ?>/?action=swg-auth
    <?php echo ( $loginserver_key !== '' ) ? '<br>externalAuthSecretKey=' . $loginserver_key : ''; ?>
  </code>
</p>
<p>
  <code>
    [ServerUtility]<br>
    externalAdminLevelsEnabled=true<br>
    externalAdminLevelsURL=<?php echo get_site_url(); ?>/?action=swg-auth-admin-level
    <?php echo ( $serverutility_key !== '' ) ? '<br>externalAdminLevelsSecretKey=' . $serverutility_key : ''; ?>
  </code>
</p>
<p>
  <code>
    [CentralServer]<br>
    <?php if ($galaxy !== '') echo 'clusterName='.esc_html($galaxy).'<br>'; ?>
    metricsDataURL=<?php echo get_site_url(); ?>/?action=swg-auth-metrics<br>
    webUpdateIntervalSeconds=5
    <?php echo ( $centralserver_key !== '' ) ? '<br>metricsSecretKey=' . $centralserver_key : ''; ?>
  </code>
</p>

<p>
  <code>
    [ConnectionServer]<br>
    accountBitsURL=<?php echo get_site_url(); ?>/?action=swg-auth-account-bits
    <?php echo ( $account_bits_key !== '' ) ? '<br>accountBitsSecretKey=' . esc_html( $account_bits_key ) : ''; ?>
  </code>
</p>

<p>
  <code>
    [AdminCommandBridge]<br>
    adminCommandBridgeURL=<?php echo get_site_url(); ?>/?action=swg-auth-admin-command
    <?php echo ( $admin_command_bridge_key !== '' ) ? '<br>adminCommandBridgeKey=' . esc_html( $admin_command_bridge_key ) : ''; ?>
  </code>
</p>

<hr>
<h2>Server monitor</h2>
<p>Keep these settings separate from <kbd>localOptions.cfg</kbd>. Only the monitor needs the key.</p>
<?php
if (defined('SWG_OPS_KEYS') && isset(SWG_OPS_KEYS[$galaxy])) : ?>
  <p>The key for <?php echo esc_html($galaxy); ?> is managed in <kbd>wp-config.php</kbd>.</p>
<?php elseif (empty($keys[$galaxy])) : ?>
  <p>Save a galaxy and <a href="<?php echo esc_url( admin_url( 'admin.php?page=swg-auth-settings&tab=keys' ) ); ?>">SWG_OPS_KEY under Secret Keys</a> to display the monitor configuration.</p>
<?php else :
  $endpoint = rest_url( 'swg-ops/v1/heartbeat' );
  ?>
  <h3>Monitor environment for <?php echo esc_html( $galaxy ); ?></h3>
  <p>Save this line in <kbd>~/.config/swg-monitor.env</kbd> with file permissions <kbd>600</kbd>.</p>
  <input class="large-text code" aria-label="Monitor environment setting" type="text" readonly
         onclick="this.select()" value="<?php echo esc_attr( 'SWG_OPS_KEY=' . $keys[$galaxy] ); ?>">
  <h3>ops/monitor.json</h3>
  <p>Replace the first two fields in the example file. Keep the remaining settings for your server.</p>
  <?php if ( 'https' !== wp_parse_url( $endpoint, PHP_URL_SCHEME ) ) : ?>
    <p><strong>The monitor requires HTTPS.</strong> Replace the example URL below with your public HTTPS endpoint before starting the monitor.</p>
    <?php $endpoint = 'https://your-site.example/wp-json/swg-ops/v1/heartbeat'; ?>
  <?php endif; ?>
  <textarea class="large-text code" aria-label="Monitor JSON fields" rows="2" readonly onclick="this.select()"><?php
    echo esc_textarea( '"galaxy": ' . wp_json_encode( $galaxy ) . ",\n" .
      '"url": ' . wp_json_encode( $endpoint, JSON_UNESCAPED_SLASHES ) . ',' );
  ?></textarea>
  <h3>Game server and monitor</h3>
  <p>Use the following line in the <kbd>[Service]</kbd> section of both user units, <kbd>swg-taskmanager.service</kbd> and <kbd>swg-monitor.service</kbd>. The sample units already include it. TaskManager must pass the directory to CentralServer.</p>
  <input class="large-text code" aria-label="Shared operations directory" type="text" readonly
         onclick="this.select()" value="Environment=SWG_OPS_DIR=%h/.swg-ops">
  <p>Create the private directory with <code>install -d -m 700 "$HOME/.swg-ops"</code>. Restart the monitor after changing its key.</p>
<?php endif; ?>
</div>
