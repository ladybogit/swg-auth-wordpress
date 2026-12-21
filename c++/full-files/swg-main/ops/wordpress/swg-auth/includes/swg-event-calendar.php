<?php
defined('ABSPATH') || exit;

function swg_event_calendar() {
    return [
        'love' => ['The Ewok Festival of Love', 2, 2, 'loveday'],
        'spring' => ['Spring Cleaning', 5, 5, ''],
        'harmony' => ['Festival of Harmony', 6, 6, ''],
        'empire' => ['Empire Day / Remembrance Day', 7, 7, 'empireday_ceremony'],
        'moon' => ['Galactic Moon Festival', 10, 10, 'halloween'],
        'life' => ['Life Day', 12, 1, 'lifeday'],
    ];
}

function swg_event_validate($input) {
    $output = [];
    $reserved = ['foolsday', 'grantgift'];
    foreach (swg_event_calendar() as $event) {
        if ($event[3]) $reserved[] = strtolower($event[3]);
    }
    foreach (swg_event_calendar() as $id => [$label,$start,$end,$key]) {
        $row = $input[$id] ?? [];
        foreach (['start','end'] as $side) {
            $month = $row[$side] ?? null;
            if (is_scalar($month) && in_array((string)$month, array_map('strval',range(1,12)), true)) {
                $output[$id][$side] = (int)$month;
            } else {
                $output[$id][$side] = $side === 'start' ? $start : $end;
            }
        }
        if (!$key) {
            $key = is_string($row['key'] ?? null) ? trim($row['key']) : '';
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D',$key) || in_array(strtolower($key),$reserved,true)) {
                $key = '';
            }
            if ($key) $reserved[] = strtolower($key);
        }
        $output[$id]['key'] = $key;
        $output[$id]['auto'] = $key !== '' && !empty($row['auto']);
    }
    return $output;
}

function swg_event_flags($calendar,$month,$day) {
    $flags = [];
    foreach ($calendar as $row) {
        if (!$row['auto']) continue;
        $after = $month >= $row['start'];
        $before = $month <= $row['end'];
        $flags[$row['key']] = $row['start'] <= $row['end'] ? ($after && $before) : ($after || $before);
    }
    if (isset($flags['lifeday'])) {
        // January and later months qualify only when the same season crosses New Year.
        $life = $calendar['life'];
        $afterChristmas = $month === 12 ? $day > 25 :
            ($life['start'] > $life['end'] && $month <= $life['end']);
        $flags['grantGift'] = $flags['lifeday'] && $afterChristmas;
    }
    return $flags;
}

function swg_event_current_flags($calendar) {
    $now = current_datetime();
    return swg_event_flags($calendar, (int)$now->format('n'), (int)$now->format('j'));
}

add_action('admin_init', static function () {
    register_setting('swg-event-calendar','swg_event_calendar',[
        'type'=>'array', 'sanitize_callback'=>'swg_event_validate',
    ]);
});

function swg_event_form($values) {
    $rows = swg_event_validate(get_option('swg_event_calendar',[]));
    $flags = swg_event_current_flags($rows);
    ?>
    <form class="cfg-editor" method="post" action="options.php">
    <?php settings_fields('swg-event-calendar'); ?>
    <h2>Annual event calendar</h2>
    <p>Automatic events run every year for the full months selected, including the end month. The calendar uses WordPress time
    (<?php echo esc_html(wp_date('j F Y').' · '.wp_timezone_string()); ?>).</p>
    <p>Automatic settings override the manual event switches in WebCFG. The game picks up changes when it next loads WebCFG. No automatic restart is scheduled.</p>
    <p><strong>Life Day gifts</strong> · With Auto enabled, <code>grantGift</code> turns on at midnight on December 26 and off when Life Day ends.
    Current WebCFG setting: <strong><?php echo isset($flags['grantGift']) ? ($flags['grantGift'] ? 'On' : 'Off') : 'Manual'; ?></strong>.</p>
    <div class="cfg-scroll"><table class="widefat striped"><thead><tr>
    <th>Event</th><th>Automatic</th><th>From</th><th>Through</th><th>WebCFG now</th><th>Latest CFG on disk</th>
    </tr></thead><tbody>
    <?php foreach (swg_event_calendar() as $id => [$label,,,$builtin]) :
        $row = $rows[$id];
        $key = $row['key'];
        $name = 'swg_event_calendar['.$id.']';
        $state = $flags[$key] ?? ($builtin ? get_option('swg-auth-'.$key,'') === 'on' : null);
        ?>
        <tr><th scope="row"><?php echo esc_html($label); ?><br>
        <?php if ($builtin) : ?><code><?php echo esc_html($key); ?></code>
        <?php else : ?><input type="text" name="<?php echo esc_attr($name); ?>[key]" aria-label="<?php echo esc_attr($label); ?> GameServer key" placeholder="GameServer key" pattern="[A-Za-z][A-Za-z0-9_]{0,63}" value="<?php echo esc_attr($key); ?>">
        <?php if (!$key) echo '<small>Requires a unique game switch</small>'; endif; ?></th>
        <td><label><input type="checkbox" name="<?php echo esc_attr($name); ?>[auto]" value="1" <?php checked($row['auto']); ?>> Auto</label></td>
        <?php foreach (['start','end'] as $side) : ?>
        <td><select name="<?php echo esc_attr($name.'['.$side.']'); ?>" aria-label="<?php echo esc_attr($label.' '.$side); ?>">
        <?php for ($i=1;$i<=12;$i++) : ?>
        <option value="<?php echo $i; ?>" <?php selected($row[$side],$i); ?>><?php echo gmdate('F',gmmktime(0,0,0,$i,1,2024)); ?></option>
        <?php endfor; ?></select></td>
        <?php endforeach; ?>
        <td><?php echo $state === null ? 'Omitted' : ($state ? 'On' : 'Off'); ?>
        <small><?php echo $row['auto'] ? 'Scheduled' : 'Unscheduled'; ?></small></td>
        <td><?php echo esc_html($values['GameServer.'.$key][0] ?? 'Unknown'); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <p>Use only confirmed boolean GameServer keys for custom events. Blank or duplicate keys disable scheduling. A custom switch requires matching game scripts. Avoid defining the same switch in Custom CFG.</p>
    <?php submit_button('Save annual schedule'); ?>
    </form>
    <?php
}
