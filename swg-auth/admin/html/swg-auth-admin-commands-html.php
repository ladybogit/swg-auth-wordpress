<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

?>
<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<?php
	settings_errors( 'swg_auth_admin_commands' );

	$commands_enabled = get_option( 'swg-auth-commandsEnabled', 'on' ) === 'on';
	$bridge_url = get_site_url() . '/?action=swg-auth-admin-command';
	$bridge_key = (string) get_option( 'swg-auth-admin-command-bridge-key', '' );
	?>

	<?php if ( ! $commands_enabled ) : ?>
		<div class="notice notice-warning"><p>Server commands are disabled. Enable <strong>Commands</strong> in SWG Auth server settings first.</p></div>
	<?php elseif ( $bridge_url === '' || $bridge_key === '' ) : ?>
		<div class="notice notice-warning"><p>Configure an admin-command bridge URL and key in SWG Auth settings before running commands.</p></div>
	<?php endif; ?>

	<form method="post">
		<?php wp_nonce_field( 'swg_auth_run_admin_command', 'swg_auth_admin_command_nonce' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="swg-auth-admin-command">Command</label></th>
				<td>
					<select id="swg-auth-admin-command" name="swg_auth_admin_command" required>
						<option value="">Select a command</option>
						<option value="broadcast">Broadcast message</option>
						<option value="status">Server status</option>
						<option value="reload_admins">Reload admin accounts</option>
						<option value="reload_config">Reload server configuration</option>
						<option value="ban_account">Ban WordPress account</option>
						<option value="unban_account">Unban WordPress account</option>
						<option value="set_tutorial">Set tutorial completion</option>
						<option value="grant_feature">Grant account feature</option>
						<option value="revoke_feature">Revoke account feature</option>
						<option value="set_extra_slots">Set extra character slots</option>
						<option value="restart_server">Restart server</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="swg-auth-admin-target">Target</label></th>
				<td>
					<input type="text" id="swg-auth-admin-target" name="swg_auth_admin_target" class="regular-text" placeholder="Username, Station ID, or leave empty">
					<p class="description">Use a WordPress username for account actions or a Station ID for server-feature actions.</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="swg-auth-admin-value">Value</label></th>
				<td>
					<textarea id="swg-auth-admin-value" name="swg_auth_admin_value" rows="3" cols="50" class="large-text" placeholder="Message or numeric value"></textarea>
				</td>
			</tr>
		</table>

		<p>
			<label>
				<input type="checkbox" name="swg_auth_admin_confirm" value="1">
				I confirm that this command should run.
			</label>
		</p>

		<?php submit_button( 'Run Command', 'primary', 'swg_auth_run_admin_command', true, array( 'disabled' => ! $commands_enabled || $bridge_url === '' || $bridge_key === '' ? true : false ) ); ?>
	</form>

	<?php
	$history = get_option( 'swg-auth-admin-command-history', array() );
	if ( is_array( $history ) && ! empty( $history ) ) :
	?>
		<h2>Recent Command History</h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th>Time</th>
					<th>Administrator</th>
					<th>Command</th>
					<th>Target</th>
					<th>Result</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( array_reverse( $history ) as $entry ) : ?>
					<tr>
						<td><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $entry['administrator'] ) ? $entry['administrator'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $entry['command'] ) ? $entry['command'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $entry['target'] ) ? $entry['target'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $entry['result'] ) ? $entry['result'] : '' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
