<?php
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) ) return;

$tabs = array(
    'live' => array('Live CFG', ''),
    'general' => array('General', 'swg-auth-general-server-settings'),
    'zones' => array('Zones', 'swg-auth-zones-settings'),
    'events' => array('Events', 'swg-auth-events-settings'),
    'calendar' => array('Event Schedule', ''),
    'advanced' => array('Advanced', 'swg-auth-advanced-server-settings'),
    'custom' => array('Custom', 'swg-auth-custom-server-settings'),
);
$tab = is_string($_GET['tab'] ?? null) && isset($tabs[$_GET['tab']]) ? $_GET['tab'] : 'live';
$galaxies = $clusterNames ?? array_map('strval', array_keys(swg_ops_galaxies()));
$requested = is_string($_GET['galaxy'] ?? null) ? wp_unslash($_GET['galaxy']) : '';
$galaxy = in_array($requested, $galaxies, true) ? $requested : ($galaxies[0] ?? '');
$prefix = swg_ops_prefix($galaxy);
$config = $galaxy !== '' ? get_option($prefix.'live_cfg', array()) : array();
$snapshot = $galaxy !== '' ? get_option($prefix.'snapshot', array()) : array();
if ($config) $config['time'] = $snapshot['cfgTime'] ?? $config['time'] ?? 0;
$online = time() - ($snapshot['time'] ?? 0) <= 20;
$fresh = $online && time() - ($config['time'] ?? 0) <= 75;
$values = $config['values'] ?? array();
$clusterTitle = $galaxy;
if ($fresh && $galaxy !== '') {
    foreach (['CentralServer', 'TaskManager', 'ChatServer'] as $service) {
        $reportedName = $values[$service.'.clusterName'][0] ?? null;
        if (is_string($reportedName) && trim($reportedName) !== '') {
            $clusterTitle = trim($reportedName);
            break;
        }
    }
}
$map = swg_cfg_map();
$scheduled = swg_cfg_scheduled_values();
$proposals = $fresh && swg_ops_pg_state($snapshot)==='ready' && !empty($snapshot['cfgWrite']) ? swg_cfg_proposals($values,$scheduled) : array();
$pending = $galaxy !== '' ? get_option($prefix.'job') : false;
$monitorUrl = admin_url('admin.php?page=swg-ops');
$liveUrl = add_query_arg(array('page'=>'swg-auth-server-settings','tab'=>'live','galaxy'=>rawurlencode($galaxy)),admin_url('admin.php'));
$options = $conflicts = $rows = $sections = array();
$differences = 0;
foreach ( $values as $key => $row ) {
    if ( !isset($map[$key]) ) continue;
    list($option,$type) = $map[$key];
    if ( isset($options[$option]) && $options[$option] !== $row[0] ) $conflicts[$option] = true;
    $options[$option] = $row[0];
    $saved = (string) get_option($option,'');
    if ( $type === 'bool' || $type === 'planet' ) $saved = $saved === 'on' ? 'on' : 'off';
    if (isset($scheduled[$key])) $saved=$scheduled[$key];
    $manualSpring = !isset($scheduled[$key]) && in_array($key, ['GameServer.enableAbandonedHousePackup','GameServer.allowPlayersToPackAbandonedStructures'],true);
    if ($manualSpring) $saved='Manual';
    list($section,$setting) = explode('.', $key, 2);
    $sections[$section] = $section;
    $changed = !$manualSpring && $saved !== $row[0];
    if ( $changed ) ++$differences;
    $rows[] = array($section,$setting,$row[0],$saved,$row[1],$changed,$option,$key);
}
$options = array_diff_key($options,$conflicts);
unset($options['swg-auth-cluster-name']);
$mode = ($_GET['source'] ?? '') === 'live' && empty($_GET['settings-updated']) ? 'live' : 'saved';
$useLive = $fresh && $options && $tab !== 'custom' && $mode === 'live';
$base = add_query_arg(array('page'=>'swg-auth-server-settings','galaxy'=>rawurlencode($galaxy)),admin_url('admin.php'));

settings_errors();
?>
<div class="wrap" id="swg-cfg">
<h1>SWG Server Settings</h1>
<?php echo swg_ops_pg_summary($snapshot); ?>
<?php if (isset($clusterNames)) : ?>
<p><?php echo count($galaxies)===1 ? '1 galaxy' : count($galaxies).' galaxies'; ?> in CLUSTER_LIST. Changes on this page apply to <strong><?php echo esc_html($galaxy); ?></strong> only.</p>
<details><summary>WebCFG for <?php echo esc_html($galaxy); ?></summary>
<p><code><?php echo esc_html(add_query_arg(['action'=>'swg-auth-webcfg','galaxy'=>rawurlencode($galaxy)],set_url_scheme(get_site_url().'/','https'))); ?></code></p>
<p>Exports contain credentials. Use an administrator session or send this galaxy’s monitor key in the X-SWG-Ops header over HTTPS.</p></details>
<?php endif; ?>
<div class="cfg-head">
 <div><span class="cfg-status <?php echo $fresh ? 'current' : ''; ?>"><?php echo esc_html(!$galaxies ? 'Setup required' : (!$online ? 'Monitor offline' : ($fresh ? 'Monitor online' : 'Waiting for CFG'))); ?></span>
 <h2><?php echo esc_html($clusterTitle !== '' ? $clusterTitle : 'No galaxy configured'); ?></h2>
 <?php if ($clusterTitle !== $galaxy) : ?>
 <div>Settings apply to <?php echo esc_html($galaxy); ?>.</div>
 <?php endif; ?>
 <span><?php echo !empty($config['time']) ? 'CFG received '.esc_html(gmdate('Y-m-d H:i:s',$config['time'])).' UTC' : 'No configuration received yet'; ?></span></div>
 <form method="get">
  <input type="hidden" name="page" value="swg-auth-server-settings">
  <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
  <input type="hidden" name="source" value="<?php echo esc_attr($mode); ?>">
  <?php if ( count($galaxies)>1 ) : ?>
  <label>Galaxy <select name="galaxy"><?php foreach ($galaxies as $name) : ?>
   <option value="<?php echo esc_attr($name); ?>" <?php selected($name,$galaxy); ?>><?php echo esc_html($name); ?></option>
  <?php endforeach; ?></select></label>
  <?php endif; ?>
  <button class="button"><?php echo count($galaxies)>1 ? 'Load galaxy' : 'Refresh'; ?></button>
  <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=swg-ops')); ?>">Server Monitor</a>
 </form>
</div>
<?php if (isset($clusterNames)) swg_profile_tools($galaxy); ?>
<nav class="nav-tab-wrapper" aria-label="Server settings">
<?php foreach ($tabs as $slug=>$definition) : ?>
 <a class="nav-tab <?php echo $tab===$slug ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('tab'=>$slug,'source'=>'saved'),$base)); ?>"><?php echo esc_html($definition[0]); ?></a>
<?php endforeach; ?>
</nav>
<?php if ($pending) : ?>
 <div class="notice notice-info inline"><p>Restart status — <?php echo esc_html($pending['phase']); ?>.
 <a href="<?php echo esc_url($monitorUrl); ?>">Track restart</a></p></div>
<?php endif; ?>
<?php if ($tab==='calendar') : ?>
 <?php swg_event_form($fresh ? $values : array(), $galaxy); ?>
<?php elseif ($tab==='live') : ?>
 <div class="cfg-counts">
 <?php foreach (array('Files read'=>count($config['files']??array()),'Settings reported'=>count($rows),'Different from WordPress'=>$differences,'Shared fields in conflict'=>count($conflicts)) as $label=>$number) : ?>
   <div><b><?php echo (int)$number; ?></b><?php echo esc_html($label); ?></div>
 <?php endforeach; ?>
 </div>
 <?php if (!isset(swg_ops_galaxies()[$galaxy])) : ?>
 <p>Configure the monitor galaxy and key under <a href="<?php echo esc_url(admin_url('admin.php?page=swg-auth-settings&tab=keys')); ?>">Secret Keys</a>.</p>
 <?php elseif (!$config) : ?>
 <div class="notice notice-info inline"><p>Copy <code>monitor.php</code>, <code>cfg-write.php</code> and <code>swg-live-cfg.php</code> into <code>~/swg-main/ops/</code> on the game host. Run <code>bash ~/swg-main/ops/logging-control.sh monitor restart</code> and allow up to a minute for the first report.</p></div>
 <?php elseif (!$fresh) : ?>
 <div class="notice notice-warning inline"><p>Last known configuration. Check the monitor before using these values. Editors are showing WordPress settings.</p></div>
 <?php endif; ?>
 <?php if ($config && empty($config['files'])) : ?><p>Cannot read <code>exe/linux/servercommon.cfg</code>. Check the monitor root and file permissions.</p><?php endif; ?>
 <?php if (!empty($config['skipped'])) : ?><p><strong>Partial report.</strong> <?php echo (int)$config['skipped']; ?> includes or values could not be read or validated.</p><?php endif; ?>
 <p>Latest files on disk, starting at <code>exe/linux/servercommon.cfg</code>. Running processes may still have earlier values. The monitor reads supported fields about every 30 seconds. Credentials, URLs, environment variables and custom text are excluded.</p>
 <?php if (!empty($config['files'])) : ?>
 <details><summary>Configuration files read</summary><ul><?php foreach ($config['files'] as $file) echo '<li><code>'.esc_html($file).'</code></li>'; ?></ul></details>
 <?php endif; ?>
 <?php if ($rows) : ?>
 <?php if ($fresh && empty($snapshot['cfgWrite'])) : ?>
 <p>Direct editing is unavailable. Check the monitor version, monitor-only mode and webcfg.properties on the game host.</p>
 <?php elseif ($fresh) : ?>
 <p>WordPress values include automatic event schedules. Select only the differences you want to write to <?php echo esc_html($galaxy); ?>. The monitor backs up each affected file before writing. Repeated planet lists and settings outside the supported Linux files require manual editing.</p>
 <?php endif; ?>
 <?php $canApply = $proposals && !$pending; if ($canApply) : ?>
 <form class="cfg-apply" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
 <input type="hidden" name="action" value="swg_cfg_apply">
 <input type="hidden" name="galaxy" value="<?php echo esc_attr($galaxy); ?>">
 <?php wp_nonce_field('swg_cfg_apply_'.$galaxy); ?>
 <?php endif; ?>
 <div class="cfg-tools">
 <input type="search" aria-label="Search settings" placeholder="Search settings, files or values">
 <select aria-label="Section" id="cfg-section"><option value="">All sections</option>
 <?php foreach ($sections as $section) echo '<option>'.esc_html($section).'</option>'; ?></select>
 <select aria-label="Comparison" id="cfg-filter"><option value="">All settings</option><option value="different">Differences</option><option value="conflict">Conflicts</option></select>
 <span aria-live="polite" id="cfg-total"></span></div>
 <div class="cfg-scroll"><table class="widefat striped"><thead><tr><th>Section / setting</th><th>CFG value</th><th>WordPress</th><th>Comparison</th><th>Source file</th></tr></thead><tbody>
 <?php foreach ($rows as list($section,$name,$value,$saved,$file,$changed,$option,$key)) : ?>
 <tr data-section="<?php echo esc_attr($section); ?>" data-diff="<?php echo (int)$changed; ?>" data-conflict="<?php echo (int)isset($conflicts[$option]); ?>">
 <td><small><?php echo esc_html($section); ?></small><strong><?php echo esc_html($name); ?></strong><?php if ($changed) echo '<small>Restart required for live CFG changes</small>'; ?></td>
 <td><?php echo esc_html($value); ?></td><td><?php echo $saved===''?'—':esc_html($saved); ?><?php if (isset($scheduled[$key])) : ?> <small>Scheduled</small><?php endif; ?></td>
 <td><?php if ($canApply && isset($proposals[$key])) : ?>
 <label><input type="checkbox" name="changes[]" value="<?php echo esc_attr(wp_json_encode([$key,$proposals[$key]])); ?>"> Apply <?php echo esc_html($name); ?></label>
 <?php else : echo isset($conflicts[$option])?'Shared field conflict':($changed?'Different':'Matches'); endif; ?></td>
 <td><?php echo esc_html($file); ?></td></tr>
 <?php endforeach; ?>
 </tbody></table></div>
 <?php if ($canApply) : ?>
 <p>Selected rows stay selected when filtered. Players receive a five-minute warning before the entire galaxy restarts.</p>
 <button class="button button-primary" type="submit">Apply selected changes and restart galaxy</button>
 </form>
 <?php endif; ?>
 <p>When sections disagree on one WordPress field, the editor keeps its saved value. Repeated planet entries are listed separately. A missing setting does not imply it is disabled.</p>
 <?php endif; ?>
<?php else : ?>
 <?php if ($tab==='events') : ?>
 <p>Scheduled events override manual switches in WebCFG. <a href="<?php echo esc_url(add_query_arg(array('tab'=>'calendar'),$base)); ?>">Manage the annual schedule</a></p>
 <?php endif; ?>
 <?php if ($tab!=='custom') : ?>
 <div class="cfg-tools"><strong><?php echo $useLive?'Live CFG with WordPress fallbacks':'Saved WordPress settings'; ?></strong>
 <?php if ($fresh && $options) : ?><a class="button" href="<?php echo esc_url(add_query_arg(array('tab'=>$tab,'source'=>$useLive?'saved':'live'),$base)); ?>"><?php echo $useLive?'Show saved values':'Load live values'; ?></a><?php endif; ?>
 <input type="search" aria-label="Filter fields" placeholder="Filter fields in this tab"></div>
 <?php endif; ?>
 <p>Save this tab to WordPress, then <a href="<?php echo esc_url($liveUrl); ?>">review changes in Live CFG</a> to apply selected settings and restart <?php echo esc_html($galaxy); ?>. Saving alone leaves the running game unchanged.</p>
 <form class="cfg-editor" data-live="<?php echo esc_attr(wp_json_encode($useLive ? array_keys($options) : array())); ?>" action="options.php" method="post">
 <?php
 $group=$tabs[$tab][1];
 settings_fields($group);
 $filters=array();
 if ($useLive) {
     foreach ($options as $key=>$value) {
         $filters[$key]=static function () use ($value) {return $value;};
         add_filter('pre_option_'.$key,$filters[$key]);
     }
 }
 try { do_settings_sections($group); }
 finally { foreach ($filters as $key=>$callback) remove_filter('pre_option_'.$key,$callback); }
 if (isset($clusterNames)) swg_cluster_fields($galaxy,$group);
 submit_button('Save tab to WordPress');
 ?>
 </form>
<?php endif; ?>
</div>
