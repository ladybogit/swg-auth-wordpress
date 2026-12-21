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
$galaxies = array_map('strval', array_keys(swg_ops_galaxies()));
$requested = is_string($_GET['galaxy'] ?? null) ? wp_unslash($_GET['galaxy']) : '';
$galaxy = in_array($requested, $galaxies, true) ? $requested : ($galaxies[0] ?? '');
$prefix = swg_ops_prefix($galaxy);
$config = $galaxy !== '' ? get_option($prefix.'live_cfg', array()) : array();
$snapshot = $galaxy !== '' ? get_option($prefix.'snapshot', array()) : array();
$online = time() - ($snapshot['time'] ?? 0) <= 20;
$fresh = $online && time() - ($config['time'] ?? 0) <= 75;
$values = $config['values'] ?? array();
$map = swg_cfg_map();
$options = $conflicts = $rows = $sections = array();
$differences = 0;
foreach ( $values as $key => $row ) {
    if ( !isset($map[$key]) ) continue;
    list($option,$type) = $map[$key];
    if ( isset($options[$option]) && $options[$option] !== $row[0] ) $conflicts[$option] = true;
    $options[$option] = $row[0];
    $saved = (string) get_option($option,'');
    if ( $type === 'bool' || $type === 'planet' ) $saved = $saved === 'on' ? 'on' : 'off';
    list($section,$setting) = explode('.', $key, 2);
    $sections[$section] = $section;
    $changed = $saved !== $row[0];
    if ( $changed ) ++$differences;
    $rows[] = array($section,$setting,$row[0],$saved,$row[1],$changed,$option);
}
$options = array_diff_key($options,$conflicts);
$useLive = $fresh && $options && $tab !== 'custom' && ($_GET['source'] ?? '') !== 'saved';
$base = add_query_arg(array('page'=>'swg-auth-server-settings','galaxy'=>$galaxy),admin_url('admin.php'));
$mode = ($_GET['source'] ?? '') === 'saved' ? 'saved' : 'live';
settings_errors();
?>
<div class="wrap" id="swg-cfg">
<h1>SWG Server Settings</h1>
<div class="cfg-head">
 <div><span class="cfg-status <?php echo $fresh ? 'current' : ''; ?>"><?php echo esc_html(!$galaxies ? 'Setup required' : (!$online ? 'Monitor offline' : ($fresh ? 'Monitor online' : 'Waiting for CFG'))); ?></span>
 <h2><?php echo esc_html($galaxy ?: 'No galaxy configured'); ?></h2>
 <span><?php echo !empty($config['time']) ? 'CFG received '.esc_html(gmdate('Y-m-d H:i:s',$config['time'])).' UTC' : 'No configuration received yet'; ?></span></div>
 <form method="get">
  <input type="hidden" name="page" value="swg-auth-server-settings">
  <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
  <input type="hidden" name="source" value="<?php echo esc_attr($mode); ?>">
  <?php if ( count($galaxies)>1 ) : ?>
  <label>Galaxy <select name="galaxy"><?php foreach ($galaxies as $name) : ?>
   <option <?php selected($name,$galaxy); ?>><?php echo esc_html($name); ?></option>
  <?php endforeach; ?></select></label>
  <?php endif; ?>
  <button class="button">Refresh</button>
  <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=swg-ops')); ?>">Server Monitor</a>
 </form>
</div>
<nav class="nav-tab-wrapper" aria-label="Server settings">
<?php foreach ($tabs as $slug=>$definition) : ?>
 <a class="nav-tab <?php echo $tab===$slug ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('tab'=>$slug,'source'=>$mode),$base)); ?>"><?php echo esc_html($definition[0]); ?></a>
<?php endforeach; ?>
</nav>
<?php if ($tab==='calendar') : ?>
 <?php swg_event_form($fresh ? $values : array()); ?>
<?php elseif ($tab==='live') : ?>
 <div class="cfg-counts">
 <?php foreach (array('Files read'=>count($config['files']??array()),'Settings reported'=>count($rows),'Different from WordPress'=>$differences,'Shared fields in conflict'=>count($conflicts)) as $label=>$number) : ?>
   <div><b><?php echo (int)$number; ?></b><?php echo esc_html($label); ?></div>
 <?php endforeach; ?>
 </div>
 <?php if (!$galaxies) : ?>
 <p>Configure the monitor galaxy and key under <a href="<?php echo esc_url(admin_url('admin.php?page=swg-auth-settings&tab=keys')); ?>">Secret Keys</a>.</p>
 <?php elseif (!$config) : ?>
 <div class="notice notice-info inline"><p>To load configuration, copy the updated <code>monitor.php</code> and <code>swg-live-cfg.php</code> into <code>~/swg-main/ops/</code> on the game host. Run <code>bash ~/swg-main/ops/logging-control.sh monitor restart</code> and allow up to a minute for the first report.</p></div>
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
 <div class="cfg-tools">
 <input type="search" aria-label="Search settings" placeholder="Search settings, files or values">
 <select aria-label="Section" id="cfg-section"><option value="">All sections</option>
 <?php foreach ($sections as $section) echo '<option>'.esc_html($section).'</option>'; ?></select>
 <select aria-label="Comparison" id="cfg-filter"><option value="">All settings</option><option value="different">Differences</option><option value="conflict">Conflicts</option></select>
 <span aria-live="polite" id="cfg-total"></span></div>
 <div class="cfg-scroll"><table class="widefat striped"><thead><tr><th>Section / setting</th><th>CFG value</th><th>WordPress</th><th>Comparison</th><th>Source file</th></tr></thead><tbody>
 <?php foreach ($rows as list($section,$name,$value,$saved,$file,$changed,$option)) : ?>
 <tr data-section="<?php echo esc_attr($section); ?>" data-diff="<?php echo (int)$changed; ?>" data-conflict="<?php echo (int)isset($conflicts[$option]); ?>">
 <td><small><?php echo esc_html($section); ?></small><strong><?php echo esc_html($name); ?></strong></td>
 <td><?php echo esc_html($value); ?></td><td><?php echo $saved===''?'—':esc_html($saved); ?></td>
 <td><?php echo isset($conflicts[$option])?'Shared field conflict':($changed?'Different':'Matches'); ?></td>
 <td><?php echo esc_html($file); ?></td></tr>
 <?php endforeach; ?>
 </tbody></table></div>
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
 <p>Saving updates the whole tab in WordPress, including filtered fields. It does not write to Linux. Galaxies that use the same WebCFG endpoint share these settings.</p>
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
 submit_button('Save tab to WordPress');
 ?>
 </form>
<?php endif; ?>
</div>
