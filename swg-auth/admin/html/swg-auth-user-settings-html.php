<?php

// No Direct Access
if ( ! defined( 'ABSPATH' ) ) {
  die;
}

?>

<h3>SWG Settings</h3>

<?php
// We're going to need OCI8 to look up character names.
if ( extension_loaded( 'oci8' ) ) {
  // Do we have a Station ID on file for this account?
  $station_id = get_user_meta( $user->ID, 'swg-auth-station-id', true );
  if ( $station_id ) {
    // If so, ask Oracle for a list of characters on this account.
    $connection = swg_auth_oci_connect();
    if ( $connection ) {
      $station_id_number = absint( $station_id );
      $statement = oci_parse( $connection, "SELECT * FROM PLAYERS WHERE STATION_ID = :station_id" );
      oci_bind_by_name( $statement, ':station_id', $station_id_number );
      $results = oci_execute( $statement );
      // Create a list of characters.
      $format = get_option( 'date_format' );
      echo '<p>Characters associated with this account:</p>';
      echo '<ul>';
      while ( $result = oci_fetch_array( $statement, OCI_ASSOC + OCI_RETURN_NULLS ) ) {
        echo '<li>' . $result['CHARACTER_FULL_NAME'] . ' (Last Login: ' . wp_date( $format, strtotime( $result['LAST_LOGIN_TIME'] ) ) . '; Created: ' . wp_date( $format, strtotime( $result['CREATE_TIME'] ) ) . ')' . '</li>';
      }
      echo '</ul>';
      oci_free_statement( $statement );
      oci_close( $connection );
    } else {
      echo '<p>Unable to connect to the database. Please check your database settings.</p>';
    }
  } else {
    // No Station ID in user meta
    echo '<p>Station ID unknown. Waiting for next account authentication...</p>';
  }
}
?>

<?php
$native_station_id = absint( get_user_meta( $user->ID, 'swg-auth-station-id', true ) );
$native_account = $native_station_id > 0 ? swg_auth_get_native_account_data( $native_station_id ) : array();
if ( $native_station_id > 0 ) :
?>
<h3>Native SWG-Source Account Data</h3>
<table class="form-table">
  <?php if ( ! empty( $native_account['account_extract'] ) ) : ?>
  <tr>
    <th>Account Extract</th>
    <td>
      Subscription ID: <?php echo esc_html( $native_account['account_extract']['SUBSCRIPTION_ID'] ?? '' ); ?><br>
      Plan: <?php echo esc_html( $native_account['account_extract']['PLAN_DESC'] ?? '' ); ?><br>
      Status: <?php echo esc_html( $native_account['account_extract']['STATUS_DESC'] ?? '' ); ?><br>
      Total Entitled Time: <?php echo esc_html( number_format( intval( $native_account['account_extract']['TOTAL_ENTITLED_TIME'] ?? 0 ) ) ); ?> seconds
    </td>
  </tr>
  <?php endif; ?>
  <tr>
    <th>Tutorial State</th>
    <td><?php echo ( ( $native_account['completed_tutorial'] ?? '' ) === 'Y' ) ? 'Completed' : 'Not completed'; ?></td>
  </tr>
  <?php if ( ! empty( $native_account['characters'] ) ) : ?>
  <tr>
    <th>Login Database Characters</th>
    <td>
      <?php foreach ( $native_account['characters'] as $character ) : ?>
        <?php echo esc_html( $character['CHARACTER_NAME'] ); ?>
        (Cluster <?php echo esc_html( $character['CLUSTER_ID'] ); ?>,
        Type <?php echo esc_html( $character['CHARACTER_TYPE'] ); ?>,
        <?php echo ( $character['ENABLED'] === 'Y' ) ? 'Enabled' : 'Disabled'; ?>)<br>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endif; ?>
  <?php if ( ! empty( $native_account['extra_slots'] ) ) : ?>
  <tr>
    <th>Extra Character Slots</th>
    <td>
      <?php foreach ( $native_account['extra_slots'] as $slot ) : ?>
        Cluster <?php echo esc_html( $slot['CLUSTER_ID'] ); ?>,
        Type <?php echo esc_html( $slot['CHARACTER_TYPE_ID'] ); ?>:
        <?php echo esc_html( $slot['NUM_EXTRA_SLOTS'] ); ?><br>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endif; ?>
  <?php if ( ! empty( $native_account['reward_events'] ) ) : ?>
  <tr>
    <th>Claimed Reward Events</th>
    <td>
      <?php foreach ( $native_account['reward_events'] as $event ) : ?>
        <?php echo esc_html( $event['EVENT_ID'] ); ?><br>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endif; ?>
  <?php if ( ! empty( $native_account['reward_items'] ) ) : ?>
  <tr>
    <th>Claimed Reward Items</th>
    <td>
      <?php foreach ( $native_account['reward_items'] as $item ) : ?>
        <?php echo esc_html( $item['ITEM_ID'] ); ?><br>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endif; ?>
  <?php if ( ! empty( $native_account['feature_transactions'] ) ) : ?>
  <tr>
    <th>Feature-ID Transactions</th>
    <td>
      <?php foreach ( $native_account['feature_transactions'] as $transaction ) : ?>
        <?php echo esc_html( $transaction['ITEM_ID'] ); ?> =
        <?php echo esc_html( $transaction['COUNT'] ); ?><br>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endif; ?>
  <?php if ( ! empty( $native_account['account_map'] ) ) : ?>
  <tr>
    <th>Mapped Accounts</th>
    <td>
      <?php foreach ( $native_account['account_map'] as $mapping ) : ?>
        Parent <?php echo esc_html( $mapping['PARENT_ID'] ); ?> /
        Child <?php echo esc_html( $mapping['CHILD_ID'] ); ?><br>
      <?php endforeach; ?>
    </td>
  </tr>
  <?php endif; ?>
</table>
<?php endif; ?>

<?php
$is_admin = false;
// Collect the user's existing meta values
$approved = get_user_meta( $user->ID, 'swg-auth-approved', true );
$banned = get_user_meta( $user->ID, 'swg-auth-banned', true );
$admin_level = get_user_meta( $user->ID, 'swg-auth-admin-level', true );
?>

<?php if ( user_can( $user, 'administrator' ) ): ?>
  <?php $is_admin = true; ?>
  <span class="description">This user is an Administrator and therefore has Game Access and Admin Level 50.</span>
<?php endif; ?>

<table class="form-table">

  <?php if ( $approved === 'on' || $is_admin ): ?>
    <input type="hidden" name="swg-auth-approved" value="on">
  <?php endif; ?>

  <?php if ( get_option( 'swg-auth-approval-required' ) ): ?>
    <tr>
      <th>
        <label for="swg-auth-approved">Approved For Game Access</label>
      </th>
      <td>
        <input type="checkbox" <?php echo ( $approved === 'on' || $is_admin ) ? 'checked disabled' : 'name="swg-auth-approved"'; ?>>
        <span class="description">Once approved, cannot be unapproved</span>
      </td>
    </tr>
  <?php endif; ?>

  <tr>
    <th>
      <label for="swg-auth-banned">Banned From Game Access</label>
    </th>
    <td>
      <?php if ( $is_admin ): ?>
        <input type="checkbox" name="swg-auth-banned" disabled>
      <?php else: ?>
        <input type="checkbox" name="swg-auth-banned" <?php echo ( $banned === 'on' ) ? 'checked' : ''; ?>>
        <?php
        $quick_ban_action = ( $banned === 'on' ) ? 'unban' : 'ban';
        $quick_ban_label = ( $banned === 'on' ) ? 'Unban Player' : 'Ban Player';
        $quick_ban_url = wp_nonce_url(
          add_query_arg(
            array(
              'swg-auth-user-action' => $quick_ban_action,
              'user_id' => $user->ID,
              'return_url' => get_edit_user_link( $user->ID ),
            ),
            admin_url( 'users.php' )
          ),
          'swg_auth_manage_player_' . $quick_ban_action . '_' . $user->ID
        );
        ?>
        <a class="button" href="<?php echo esc_url( $quick_ban_url ); ?>" onclick="return confirm('<?php echo esc_js( $quick_ban_label . '?' ); ?>');"><?php echo esc_html( $quick_ban_label ); ?></a>
      <?php endif; ?>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-admin-level">Admin Level (For God Mode)</label>
    </th>
    <td>
      <?php if ( $is_admin ): ?>
        <input type="hidden" name="swg-auth-admin-level" value="0">
        <input type="number" value="50" min="0" max="50" disabled>
      <?php else: ?>
        <input type="number" name="swg-auth-admin-level" min="0" max="50" value="<?php echo ( $admin_level === null ) ? '0' : esc_attr( $admin_level ); ?>">
      <?php endif; ?>
      <span class="description">Must be between 0 and 50</span>
    </td>
  </tr>

</table>

<h3>Account Features</h3>

<?php
$skip_tutorial = get_user_meta( $user->ID, 'swg-auth-skip-tutorial', true );
$track = get_user_meta( $user->ID, 'swg-auth-track', true );
$buddy_points = get_user_meta( $user->ID, 'swg-auth-buddy-points', true );
$subscription_state = get_user_meta( $user->ID, 'swg-auth-subscription-state', true );
$extract_subscription_id = get_user_meta( $user->ID, 'swg-auth-account-extract-subscription-id', true );
$extract_plan_id = get_user_meta( $user->ID, 'swg-auth-account-extract-plan-id', true );
$extract_plan_desc = get_user_meta( $user->ID, 'swg-auth-account-extract-plan-desc', true );
$extract_status = get_user_meta( $user->ID, 'swg-auth-account-extract-status', true );
$extract_status_desc = get_user_meta( $user->ID, 'swg-auth-account-extract-status-desc', true );
$extract_close_date = get_user_meta( $user->ID, 'swg-auth-account-extract-close-date', true );

if ( $extract_subscription_id === '' ) {
  $extract_subscription_id = $subscription_state === 'freetrial' ? '2' : ( $subscription_state === 'freetrial2' ? '3' : '1' );
}
if ( $extract_plan_id === '' ) {
  $extract_plan_id = $subscription_state === 'freetrial' ? '2' : ( $subscription_state === 'freetrial2' ? '3' : '1' );
}
if ( $extract_plan_desc === '' ) {
  $extract_plan_desc = $subscription_state === 'freetrial' ? 'Free Trial' : ( $subscription_state === 'freetrial2' ? 'Free Trial 2' : 'Base' );
}
if ( $extract_status === '' ) {
  $extract_status = '1';
}
if ( $extract_status_desc === '' ) {
  $extract_status_desc = 'Active';
}

// Entitlement times - Calculate automatically from account age
$account_created = strtotime( $user->user_registered . ' UTC' );
$account_age_seconds = $account_created === false ? 0 : max(0, time() - $account_created);
$account_age_days = swg_auth_veteran_days($account_age_seconds);
$entitlement_override = max(0, (int)get_user_meta($user->ID, 'swg-auth-entitlement-override', true));
$calculated_entitlement = swg_auth_veteran_seconds($user);
$entitlement_total = $calculated_entitlement;
$entitlement_total_since_login = get_user_meta( $user->ID, 'swg-auth-entitlement-total-since-login', true );
$entitlement_entitled_since_login = get_user_meta( $user->ID, 'swg-auth-entitlement-entitled-since-login', true );

$feature_ids = get_user_meta( $user->ID, 'swg-auth-feature-ids', true );
?>

<table class="form-table">

  <tr>
    <th>
      <label for="swg-auth-skip-tutorial">Can Skip Tutorial</label>
    </th>
    <td>
      <input type="checkbox" name="swg-auth-skip-tutorial" <?php echo ( $skip_tutorial === 'on' ) ? 'checked' : ''; ?>>
      <span class="description">Allow this account to skip the tutorial</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-subscription-state">Subscription State</label>
    </th>
    <td>
      <?php if (swg_auth_email_verified($user->ID)) : ?>
        <p>Email verified</p>
      <?php else : ?>
        <p><?php echo swg_auth_email_override($user->ID) ? 'Email unverified · Admin override active' : 'Email unverified · Free Trial and base game only'; ?></p>
        <?php if (current_user_can('manage_options') && current_user_can('edit_user',$user->ID) && swg_auth_email_identity($user->ID)) : ?>
          <?php wp_nonce_field('swg_email_override_'.$user->ID.'_'.swg_auth_email_identity($user->ID),'swg_email_override_nonce',false); ?>
          <label for="swg_email_override">Email verification for game access</label>
          <select id="swg_email_override" name="swg_email_override">
            <option value="off" <?php selected(swg_auth_email_override($user->ID), false); ?>>Require verification (Free Trial until verified)</option>
            <option value="on" <?php selected(swg_auth_email_override($user->ID), true); ?>>Override verification (use assigned plan)</option>
          </select>
          <p class="description">The override allows the assigned subscription and expansions without an email code on the next game login. Changing the email resets the override.</p>
        <?php endif; ?>
      <?php endif; ?>
      <select name="swg-auth-subscription-state">
        <option value="base" <?php echo ( $subscription_state === '' || $subscription_state === 'base' ) ? 'selected' : ''; ?>>Base (Paid Subscription)</option>
        <option value="freetrial" <?php echo ( $subscription_state === 'freetrial' ) ? 'selected' : ''; ?>>Free Trial (14-day)</option>
        <option value="freetrial2" <?php echo ( $subscription_state === 'freetrial2' ) ? 'selected' : ''; ?>>Free Trial 2 (Converted Trial)</option>
      </select>
      <span class="description">Free trials have restricted access to expansions</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-account-extract-subscription-id">Account Extract Subscription ID</label>
    </th>
    <td>
      <input type="number" name="swg-auth-account-extract-subscription-id" min="0" value="<?php echo esc_attr( $extract_subscription_id ); ?>">
      <span class="description">Written to ACCOUNT_EXTRACT.SUBSCRIPTION_ID on login.</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-account-extract-plan-id">Account Extract Plan ID</label>
    </th>
    <td>
      <input type="number" name="swg-auth-account-extract-plan-id" min="0" value="<?php echo esc_attr( $extract_plan_id ); ?>">
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-account-extract-plan-desc">Account Extract Plan Description</label>
    </th>
    <td>
      <input type="text" name="swg-auth-account-extract-plan-desc" class="regular-text" value="<?php echo esc_attr( $extract_plan_desc ); ?>">
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-account-extract-status">Account Extract Status</label>
    </th>
    <td>
      <input type="number" name="swg-auth-account-extract-status" min="0" value="<?php echo esc_attr( $extract_status ); ?>">
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-account-extract-status-desc">Account Extract Status Description</label>
    </th>
    <td>
      <input type="text" name="swg-auth-account-extract-status-desc" class="regular-text" value="<?php echo esc_attr( $extract_status_desc ); ?>">
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-account-extract-close-date">Account Extract Close Date</label>
    </th>
    <td>
      <input type="date" name="swg-auth-account-extract-close-date" value="<?php echo esc_attr( $extract_close_date ); ?>">
      <span class="description">Optional override for ACCOUNT_EXTRACT. Leave blank to use the rolling subscription expiry.</span>
      <p><strong>Subscription time remaining</strong> <?php swg_auth_subscription_clock( $user->ID ); ?></p>
      <p class="description">Resets to 30 days on every successful game login.</p>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-track">Track Number</label>
    </th>
    <td>
      <input type="number" name="swg-auth-track" min="0" value="<?php echo ( $track === '' ) ? '0' : esc_attr( $track ); ?>">
      <span class="description">Account tracking/grouping number (default: 0)</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-buddy-points">Buddy Points</label>
    </th>
    <td>
      <input type="number" name="swg-auth-buddy-points" min="0" value="<?php echo ( $buddy_points === '' ) ? '0' : esc_attr( $buddy_points ); ?>">
      <span class="description">Referral reward points</span>
      <?php swg_buddy_admin_summary($user->ID); ?>
    </td>
  </tr>

  <tr style="background-color: #f0f8ff;">
    <th colspan="2">
      <h3 style="margin: 10px 0;">Veteran Rewards (Auto-Calculated)</h3>
    </th>
  </tr>

  <tr>
    <th>Account Information</th>
    <td>
      <strong>Created:</strong> <?php echo date('Y-m-d H:i:s', $account_created); ?><br>
      <strong>Account Age:</strong> <?php echo $account_age_days; ?> days (<?php echo number_format($account_age_seconds); ?> seconds)<br>
      <strong>Override Value:</strong> <span id="override-display"><?php echo number_format($entitlement_override ? intval($entitlement_override) : 0); ?></span> seconds<br>
      <strong style="color: green;">Total Entitlement:</strong> <span id="calculated-display" style="color: green; font-weight: bold;"><?php echo number_format($calculated_entitlement); ?></span> seconds (<span id="days-display"><?php echo swg_auth_veteran_days($calculated_entitlement); ?></span> days)<br>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-entitlement-override">Entitlement Time Override</label>
    </th>
    <td>
      <input type="number" id="swg-auth-entitlement-override" name="swg-auth-entitlement-override" min="0" value="<?php echo ( $entitlement_override === '' ) ? '0' : esc_attr( $entitlement_override ); ?>">
      <span class="description">Additional entitled seconds to add to account age.</span>
    </td>
  </tr>
  
  <script>
  document.addEventListener('DOMContentLoaded', function() {
    const accountAge = <?php echo $account_age_seconds; ?>;
    const overrideInput = document.getElementById('swg-auth-entitlement-override');
    const overrideDisplay = document.getElementById('override-display');
    const calculatedDisplay = document.getElementById('calculated-display');
    const daysDisplay = document.getElementById('days-display');
    
    overrideInput.addEventListener('input', function() {
      const override = parseInt(this.value) || 0;
      const total = accountAge + override;
      const days = Math.floor(total / 86400);
      overrideDisplay.textContent = override.toLocaleString();
      calculatedDisplay.textContent = total.toLocaleString();
      daysDisplay.textContent = days;
    });
  });
  </script>

  <tr>
    <th>
      <label for="swg-auth-entitlement-total">Total Entitlement Time (Calculated)</label>
    </th>
    <td>
      <input type="number" name="swg-auth-entitlement-total" min="0" value="<?php echo ( $entitlement_total === '' ) ? '0' : esc_attr( $entitlement_total ); ?>" readonly style="background-color: #f0f0f0;">
      <span class="description">Auto-calculated: Account Age + Override = <?php echo number_format($calculated_entitlement); ?> seconds</span>
    </td>
  </tr>

  <tr>
    <th>
      Veteran reward age
    </th>
    <td>
      <strong><?php echo swg_auth_veteran_days($calculated_entitlement); ?> completed days</strong>
      <p class="description">Recalculated at login from registration time plus extra seconds. The first veteran milestone is 90 days. Server buddy point bonuses and debug settings can change eligibility.</p>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-entitlement-total-since-login">Total Time Since Last Login</label>
    </th>
    <td>
      <input type="number" name="swg-auth-entitlement-total-since-login" min="0" value="<?php echo ( $entitlement_total_since_login === '' ) ? '0' : esc_attr( $entitlement_total_since_login ); ?>">
      <span class="description">Total subscribed time since last login in seconds</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-entitlement-entitled-since-login">Entitled Time Since Last Login</label>
    </th>
    <td>
      <input type="number" name="swg-auth-entitlement-entitled-since-login" min="0" value="<?php echo ( $entitlement_entitled_since_login === '' ) ? '0' : esc_attr( $entitlement_entitled_since_login ); ?>">
      <span class="description">Entitled play time since last login in seconds</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-feature-ids">Account Feature IDs</label>
    </th>
    <td>
      <textarea name="swg-auth-feature-ids" rows="5" cols="50" class="large-text"><?php echo esc_textarea( $feature_ids ); ?></textarea>
      <span class="description">One per line, format: FEATURE_ID:AMOUNT (e.g., 12345:1 for TCG items)</span>
    </td>
  </tr>

</table>

<h3>Veteran Rewards</h3>

<?php
?>
<h3>Expansion Access</h3>

<?php
$expansion_jtl = get_user_meta( $user->ID, 'swg-auth-expansion-jtl', true );
$expansion_ep3 = get_user_meta( $user->ID, 'swg-auth-expansion-ep3', true );
$expansion_tow = get_user_meta( $user->ID, 'swg-auth-expansion-tow', true );
$expansion_cu = get_user_meta( $user->ID, 'swg-auth-expansion-cu', true );
$expansion_nge = get_user_meta( $user->ID, 'swg-auth-expansion-nge', true );
$expansion_coa = get_user_meta( $user->ID, 'swg-auth-expansion-coa', true );

// Default to enabled (checked) if not set
$jtl_checked = ( $expansion_jtl === '' || $expansion_jtl === 'on' );
$ep3_checked = ( $expansion_ep3 === '' || $expansion_ep3 === 'on' );
$tow_checked = ( $expansion_tow === '' || $expansion_tow === 'on' );
$cu_checked = ( $expansion_cu === '' || $expansion_cu === 'on' );
$nge_checked = ( $expansion_nge === '' || $expansion_nge === 'on' );
$coa_checked = ( $expansion_coa === '' || $expansion_coa === 'on' );
?>

<p class="description">Save changes, fully exit the game and sign back in to refresh expansion access.</p>
<?php $report = get_user_meta( $user->ID, 'swg-auth-last-bits-report', true ); ?>
<?php if ( isset( $report['bits'], $report['time'] ) ) : ?>
<p>Last ConnectionServer lookup
    <code><?php echo esc_html( sprintf( '0x%08X', $report['bits'] ) ); ?></code>
    on <?php echo esc_html( wp_date( 'Y-m-d H:i:s T', $report['time'] ) ); ?>.
    <?php if (isset($report['veteran_days'])) echo 'Veteran days sent: '.(int)$report['veteran_days'].'. '; ?>
    <?php foreach ( array( 'JTL'=>16, 'RoW'=>512, 'ToOW'=>32768, 'CoA'=>524288 ) as $label=>$mask ) {
        echo esc_html( $label . ( ($report['bits'] & $mask) ? ' on' : ' off' ) ) . ' ';
    } ?>
</p>
<?php else : ?>
<p>No successful account-bits lookup recorded since this update.</p>
<?php endif; ?>

<table class="form-table">

  <tr>
    <th>
      <label for="swg-auth-expansion-jtl">Jump to Lightspeed (JTL)</label>
    </th>
    <td>
      <input type="hidden" name="swg-auth-expansion-jtl" value="off">
      <input type="checkbox" id="swg-auth-expansion-jtl" name="swg-auth-expansion-jtl" value="on" <?php echo $jtl_checked ? 'checked' : ''; ?>>
      <span class="description">Enable Jump to Lightspeed expansion access</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-expansion-ep3">Episode 3: Revenge of the Sith</label>
    </th>
    <td>
      <input type="hidden" name="swg-auth-expansion-ep3" value="off">
      <input type="checkbox" id="swg-auth-expansion-ep3" name="swg-auth-expansion-ep3" value="on" <?php echo $ep3_checked ? 'checked' : ''; ?>>
      <span class="description">Enable Episode 3 expansion access</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-expansion-tow">Trials of Obi-Wan</label>
    </th>
    <td>
      <input type="hidden" name="swg-auth-expansion-tow" value="off">
      <input type="checkbox" id="swg-auth-expansion-tow" name="swg-auth-expansion-tow" value="on" <?php echo $tow_checked ? 'checked' : ''; ?>>
      <span class="description">Enable Trials of Obi-Wan expansion access</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-expansion-cu">Combat Upgrade</label>
    </th>
    <td>
      <input type="hidden" name="swg-auth-expansion-cu" value="off">
      <input type="checkbox" id="swg-auth-expansion-cu" name="swg-auth-expansion-cu" value="on" <?php echo $cu_checked ? 'checked' : ''; ?>>
      <span class="description">Enable Combat Upgrade expansion access</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-expansion-nge">New Game Enhancements (NGE)</label>
    </th>
    <td>
      <input type="hidden" name="swg-auth-expansion-nge" value="off">
      <input type="checkbox" id="swg-auth-expansion-nge" name="swg-auth-expansion-nge" value="on" <?php echo $nge_checked ? 'checked' : ''; ?>>
      <span class="description">Enable New Game Enhancements expansion access</span>
    </td>
  </tr>

  <tr>
    <th>
      <label for="swg-auth-expansion-coa">Complete Online Adventures</label>
    </th>
    <td>
      <input type="hidden" name="swg-auth-expansion-coa" value="off">
      <input type="checkbox" id="swg-auth-expansion-coa" name="swg-auth-expansion-coa" value="on" <?php echo $coa_checked ? 'checked' : ''; ?>>
      <span class="description">Enable Complete Online Adventures expansion access</span>
    </td>
  </tr>

</table>
