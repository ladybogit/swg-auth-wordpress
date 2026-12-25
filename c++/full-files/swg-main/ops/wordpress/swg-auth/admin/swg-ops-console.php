<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/swg-ops-profiles.php';

add_action('admin_menu',static function(){
    add_submenu_page('swg-auth-settings','Health & operations','Health & operations','manage_options','swg-health','swg_health_page');
},22);

function swg_health_form($g,$op,$label,$fields='',$confirm='') {
    echo '<form style="display:inline-flex;gap:8px;flex-wrap:wrap;align-items:center;margin:4px 6px 4px 0" method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"';
    if ($confirm) echo ' onsubmit="return confirm('.esc_attr(json_encode($confirm)).')"';
    echo '><input type="hidden" name="action" value="swg_health"><input type="hidden" name="galaxy" value="'.esc_attr($g).'"><input type="hidden" name="operation" value="'.esc_attr($op).'">';
    wp_nonce_field('swg_health|'.$g.'|'.$op);
    echo $fields.'<button class="button" type="submit">'.esc_html($label).'</button></form>';
}

function swg_health_download($name,$data) {
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$name.'.json"');
    echo wp_json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
    exit;
}

add_action('admin_post_swg_health',static function(){
    if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('Administrator access required.');
    $post=wp_unslash($_POST);
    $g=$post['galaxy']??null;
    $op=$post['operation']??null;
    if (!is_string($g) || !is_string($op)) wp_die('Invalid request.');
    check_admin_referer('swg_health|'.$g.'|'.$op);
    $p=swg_ops_prefix($g);
    $snap=get_option($p.'snapshot',[]);
    $now=time();
    $dest='swg-health';
    $archive=get_option($p.'live_archive',[]);
    if ($op==='reverse') {
        if (!swg_live_reverse($g,$post['id']??'')) wp_die('Live values changed, monitor unavailable or a job is pending.');
        $dest='swg-ops';
    } elseif (in_array($op,['import','export','rollback'],true)) {
        if (!in_array($g,swg_cluster_names(),true)) wp_die('Refresh the cluster list.');
        swg_profile_action($g,$op,$post);
        $dest='swg-auth-server-settings';
    } elseif (!isset(swg_ops_galaxies()[$g])) wp_die('Unknown galaxy.');
    elseif ($op==='forget') {
        $names=swg_cluster_names();
        if (!$names || in_array($g,$names,true) || empty($archive['hidden']) || ($archive['galaxy']??'')!==$g ||
            ($post['confirm']??'')!==$g || (defined('SWG_OPS_KEYS') && isset(SWG_OPS_KEYS[$g])) ||
            $now-($snap['time']??0)<300 || get_option($p.'job') || get_option($p.'schedule') || get_option($p.'upgrade'))
            wp_die('Only an absent, inactive, unmanaged galaxy with no pending work can be forgotten.');
        $keys=swg_ops_saved_keys();
        unset($keys[$g]);
        // The normal key editor intentionally preserves missing clusters. This operation
        // uses the saved map only, never key material supplied by a browser.
        $removed=remove_filter('sanitize_option_swg-auth-ops','swg_auth_validate_ops');
        try { update_option('swg-auth-ops',['keys'=>$keys],false); }
        finally { if ($removed) add_filter('sanitize_option_swg-auth-ops','swg_auth_validate_ops'); }
        if (swg_ops_saved_keys()!==$keys) wp_die('Could not remove this monitor key. Archive kept.');
        foreach (swg_cluster_groups() as $tab) delete_option(swg_cluster_option($g,$tab));
        foreach (['snapshot','readiness','live_cfg','alerts','resolved','alerts_cleared','log','population','revisions','rules',
                  'maintenance','last_schedule','recovery','upgrade_result','live_archive'] as $field) delete_option($p.$field);
    }
    elseif (in_array($op,['restore','purge','archive','hide'],true)) {
        if (($archive['galaxy']??null)!==$g || !empty($archive['deleted'])) wp_die('Archive unavailable.');
        if ($op==='archive') swg_health_download('galaxy-backup',$archive);
        if ($op==='purge') {
            if (empty($archive['hidden']) || ($post['confirm']??'')!==$g) wp_die('Enter the exact archived name.');
            $archive=['galaxy'=>$g,'time'=>$now,'hidden'=>true,'deleted'=>true];
        } else {
            $archive['restored']=$op==='restore';
            $archive['hidden']=$op==='hide';
        }
        update_option($p.'live_archive',$archive,false);
    } elseif ($op==='report') {
        $summary=swg_health_summary($g,$snap,$now);
        $host=swg_health_host($snap['host']??[]);
        unset($host['candidate'],$host['release'],$host['session']);
        swg_health_download('health',['galaxy'=>$g,'generatedUTC'=>gmdate('c'),'lastHeartbeat'=>$snap['time']??null,
            'health'=>$summary,'host'=>$host,'current'=>swg_ops_live_alerts($snap,$now),
            'events'=>array_map(static function($r){return array_intersect_key($r,array_flip([0,1,2,3,4]));},get_option($p.'alerts',[]))]);
    } elseif ($op==='maintenance') {
        $minutes=(int)($post['duration']??0);
        if (!in_array($minutes,[0,15,30,60,120,240],true)) wp_die('Invalid maintenance duration.');
        update_option($p.'maintenance',$minutes?$now+$minutes*60:0,false);
    } elseif ($op==='cancel') {
        delete_option($p.'schedule');
    } elseif ($op==='schedule') {
        $at=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',(string)($post['at']??''),new DateTimeZone('UTC'));
        $minutes=(int)($post['minutes']??0);
        $reason=substr(sanitize_text_field($post['reason']??''),0,100);
        if (!$at || $at->format('Y-m-d\TH:i')!==$post['at'] || $at->getTimestamp()<$now+60 ||
            !in_array($minutes,empty($snap['host']['extended'])?[5]:[5,10,15,30],true) || !$reason ||
            !in_array($g,swg_cluster_names(),true) || !empty($archive['hidden']) || $now-($snap['time']??0)>20 ||
            !add_option($p.'schedule',['at'=>$at->getTimestamp(),'minutes'=>$minutes,'reason'=>$reason,
                'by'=>wp_get_current_user()->user_login],'',false)) wp_die('Check the UTC time, warning, galaxy, heartbeat and existing schedule.');
    } elseif ($op==='upgrade') {
        $hash=$snap['host']['candidate']??'';
        if (!$hash || $hash!==($post['hash']??'') || $hash===($snap['host']['release']??'') || get_option($p.'job') ||
            $now-($snap['time']??0)>20 || !add_option($p.'upgrade',['hash'=>$hash,'expires'=>$now+90],'',false))
            wp_die('Refresh the monitor and review the staged release.');
    } elseif (in_array($op,['ack','mute','reset'],true)) {
        $id=$post['issue']??'';
        if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) wp_die('Invalid issue.');
        $rules=get_option($p.'rules',[]);
        if ($op==='reset') unset($rules[$id]);
        else $rules[$id]=['by'=>wp_get_current_user()->user_login,'until'=>$op==='mute'?$now+3600:0];
        update_option($p.'rules',array_slice($rules,-200,null,true),false);
        $dest='swg-ops-alerts';
    } else wp_die('Unknown action.');
    wp_safe_redirect(add_query_arg(['page'=>$dest,'galaxy'=>rawurlencode($g)],admin_url('admin.php')));
    exit;
});

function swg_health_cards($g,$s) {
    $p=swg_ops_prefix($g);
    $now=time();
    $h=swg_health_summary($g,$s,$now);
    $host=$s['host']??[];
    $last=[];
    foreach (get_option($p.'log',[]) as $record) {
        if (($record['result']??'')==='complete') { $last=$record; break; }
    }
    $maintenance=get_option($p.'maintenance',0);
    if ($maintenance>$now) echo '<p><strong>Maintenance until '.gmdate('H:i',$maintenance).' UTC</strong> · Downtime alerts paused</p>';
    $uptime=$h['fresh'] && !empty($host['session']) && !empty($host['started']) ? human_time_diff($host['started'],$now) : 'Unknown';
    $cards=['Galaxy'=>$h['fresh']?$h['readiness']:'Monitor offline','CentralServer uptime'=>$uptime,'Database'=>$h['database']];
    foreach (['PlanetServer'=>'Planets','SwgGameServer'=>'Game servers'] as $name=>$label) {
        $row=$h['services'][$name]??['running'=>0,'ready'=>0];
        $cards[$label]=!$h['fresh']?'Unknown':(!empty($row['hasScenes'])?$row['ready'].' / '.$row['running'].' ready':
            ($row['connected']??0).' connected · '.$row['running'].' running');
    }
    if ($h['fresh']) {
        foreach (['cpu'=>'CPU','ram'=>'RAM','disk'=>'Disk'] as $id=>$label)
            if (isset($host[$id])) $cards[$label]=$host[$id].'% used';
        if (isset($host['rx'],$host['tx'])) $cards['Network']=$host['rx'].' ↓  '.$host['tx'].' ↑ KiB/s';
    }
    echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(148px,1fr));gap:9px;margin:14px 0">';
    foreach ($cards as $label=>$value)
        echo '<div style="border:1px solid #c3ced5;border-radius:6px;background:white;padding:13px;color:#355461">'.esc_html($label).'<strong style="display:block;font-size:16px;color:#123744;margin-top:6px">'.esc_html($value).'</strong></div>';
    echo '</div>';
    if ($h['fresh']) {
        foreach (['PlanetServer','SwgGameServer'] as $name) {
            $row=$h['services'][$name]??null;
            if (!$row || !$row['running']) continue;
            $count=$row['hasScenes']?$row['ready']:$row['connected'];
            $label=$name.($row['hasScenes']?' ready':' connected to CentralServer');
            echo '<label style="display:inline-block;margin:6px 18px 10px 0">'.esc_html($label).' <progress style="accent-color:#007b70;vertical-align:middle" value="'.(int)$count.'" max="'.(int)$row['running'].'"></progress> '.(int)$count.' / '.(int)$row['running'].'</label>';
        }
        echo '<br>';
    }
    foreach ($h['services'] as $name=>$row) {
        $state=!$h['fresh']?'Unknown':(!$row['running']?'Offline':($row['issues']?'Check':'Running'));
        $color=['Running'=>'#106340','Offline'=>'#ac2020','Check'=>'#875200','Unknown'=>'#655a40'][$state];
        echo '<span style="display:inline-block;color:'.$color.';margin:2px 15px 4px 0">● '.esc_html($name.' · '.$state).'</span>';
    }
    echo '<p>Last completed Ops restart · '.esc_html($last ? gmdate('Y-m-d H:i',$last['finished']).' UTC · '.$last['label'].' · '.($last['by']??'unknown') : 'No recorded restart').'</p>';
}

function swg_health_graph($samples,$days,$now) {
    $step=$days===1?900:($days===7?3600:21600);
    $end=(int)floor($now/$step)*$step;
    $n=(int)(86400*$days/$step);
    $bins=array_fill(0,$n,null);
    foreach ($samples as $time=>$count) {
        $i=$n-1+(int)floor(($time-$end)/$step);
        if ($i>=0 && $i<$n) $bins[$i]=max((int)$bins[$i],$count);
    }
    $peak=max(1,max($bins));
    echo '<figure style="margin:10px 0"><figcaption>Peak players · '.($days===1?'24 hours':$days.' days').' · '.($step/60).' minute intervals · gaps indicate missing samples</figcaption>';
    echo '<svg role="img" aria-label="Player activity" viewBox="0 0 960 115" style="width:100%;background:#102f3d;border-radius:6px">';
    foreach ($bins as $i=>$v) if ($v!==null) {
        $height=max(2,100*$v/$peak);
        echo '<rect fill="#66dfbc" x="'.(960*$i/$n).'" y="'.(107-$height).'" width="'.(960/$n-1).'" height="'.$height.'"><title>'.gmdate('M d H:i',$end-($n-1-$i)*$step).' UTC · '.(int)$v.' players</title></rect>';
    }
    echo '</svg><figcaption>'.gmdate('M d H:i',$end-($n-1)*$step).' UTC → now · '.($samples?'Peak '.(int)max($bins):'Waiting for player metrics').'</figcaption></figure>';
}

function swg_health_page() {
    if (!current_user_can('manage_options')) return;
    $live=swg_ops_live_galaxies();
    $days=(int)($_GET['days']??1);
    if (!in_array($days,[1,7,30],true)) $days=1;
    $now=time();
    echo '<div class="wrap" id="swg-health"><h1>Health &amp; operations</h1><p>UTC · ';
    foreach ([1=>'24 hours',7=>'7 days',30=>'30 days'] as $d=>$text)
        echo '<a class="button '.($days===$d?'button-primary':'').'" href="'.esc_url(admin_url('admin.php?page=swg-health&days='.$d)).'">'.$text.'</a> ';
    echo '<a class="button" href="'.esc_url(admin_url('admin.php?page=swg-ops-alerts')).'">Errors &amp; Warnings</a></p>';
    foreach ($live as $name=>$unused) {
        $g=(string)$name;
        $p=swg_ops_prefix($g);
        $s=get_option($p.'snapshot',[]);
        $h=$s['host']??[];
        echo '<section style="background:#f7fafc;border:1px solid #c4d0d5;border-radius:8px;padding:18px;margin:16px 0"><h2>'.esc_html($g).'</h2>';
        swg_health_cards($g,$s);
        swg_health_graph(get_option($p.'population',[]),$days,$now);
        echo '<h3>Dependencies · last heartbeat</h3>';
        if ($now-($s['time']??0)>20) echo '<p>Monitor offline. Dependency results may be stale.</p>';
        if (!$h) echo '<p>Install the updated monitor and host-health.php for resource and dependency data.</p>';
        else {
            echo '<p>Host PHP '.esc_html($h['deps']['php']).' · ';
            foreach (['java','ant','openssl','posix','oci8','pgsql'] as $k)
                echo esc_html($k.($h['deps'][$k]?' ✓':' unavailable')).' · ';
            echo 'WordPress PHP '.esc_html(PHP_VERSION).' · OCI8 '.(extension_loaded('oci8')?'✓':'unavailable').' · PDO PostgreSQL '.(extension_loaded('pdo_pgsql')?'✓':'unavailable').'</p>';
        }
        swg_health_form($g,'report','Download redacted diagnostics');
        echo '<h3>Maintenance</h3><p>Pause expected downtime alerts and skip scheduled restarts. Existing jobs continue.</p>';
        swg_health_form($g,'maintenance','Set maintenance','<select aria-label="Maintenance duration" name="duration"><option value="0">Off</option><option value="15">15 minutes</option><option value="30">30 minutes</option><option value="60">1 hour</option><option value="120">2 hours</option><option value="240">4 hours</option></select>');
        echo '<h3>Scheduled galaxy restart</h3>';
        $plan=get_option($p.'schedule');
        if ($plan) {
            echo '<p>'.esc_html(gmdate('Y-m-d H:i',$plan['at']).' UTC · '.$plan['minutes'].' min warning · '.$plan['reason'].' · '.$plan['by']).'</p>';
            swg_health_form($g,'cancel','Cancel schedule');
        } else {
            $options='<option value="5">5 minutes</option>';
            if (!empty($h['extended'])) foreach ([10,15,30] as $min) $options.='<option value="'.$min.'">'.$min.' minutes</option>';
            echo '<p>Choose when to broadcast the warning. Shutdown follows the countdown. A missed window expires after 45 seconds.</p>';
            if (empty($h['extended'])) echo '<p>Longer warnings require the upgraded CentralServer hook.</p>';
            swg_health_form($g,'schedule','Schedule restart','<label>Warning UTC <input required name="at" type="datetime-local"></label><select aria-label="Warning duration" name="minutes">'.$options.'</select><input required name="reason" maxlength="100" placeholder="Restart reason">','Schedule a full galaxy restart?');
        }
        echo '<p>'.esc_html(get_option($p.'last_schedule','')).'</p><h3>Monitor update</h3>';
        if (get_option($p.'upgrade')) echo '<p>Waiting for the updated heartbeat…</p>';
        elseif (!empty($h['candidate']) && $h['candidate']!==($h['release']??'')) {
            swg_health_form($g,'upgrade','Install staged update','<input name="hash" type="hidden" value="'.esc_attr($h['candidate']).'"><code>'.esc_html(substr($h['candidate'],0,12)).'</code>','Back up the monitor and restart it with the staged files?');
        } else echo '<p>No new release staged in <code>~/swg-monitor-next</code>.</p>';
        echo '<p>'.esc_html(get_option($p.'upgrade_result','')).'</p></section>';
    }
    echo '<h2>Galaxy archives</h2><p>Restore makes an absent galaxy visible again. Deleting a backup leaves the original settings and keys intact.</p>';
    foreach (array_keys(swg_ops_galaxies()) as $name) {
        $g=(string)$name;
        $a=get_option(swg_ops_prefix($g).'live_archive',[]);
        if (!$a) continue;
        echo '<details><summary>'.esc_html($g.' · '.gmdate('Y-m-d H:i',$a['time']).' UTC · '.count($a['alerts']??[]).' events').'</summary>';
        if (empty($a['deleted'])) swg_health_form($g,'archive','Download private backup');
        if (!empty($a['hidden'])) {
            swg_health_form($g,'forget','Forget galaxy permanently','<input required name="confirm" placeholder="Type exact galaxy name">','Permanently erase this retired galaxy’s WordPress key, settings, history and archive? Game data stays untouched.');
            if (!empty($a['deleted'])) { echo '</details>'; continue; }
            swg_health_form($g,'restore','Restore visibility');
            swg_health_form($g,'purge','Delete backup','<input required name="confirm" placeholder="Type exact galaxy name">','Permanently delete this backup?');
        } elseif (!empty($a['restored'])) swg_health_form($g,'hide','Hide again');
        echo '</details>';
    }
    echo '<script>(()=>{const el=document.querySelector("#swg-health");let dirty=false;el.addEventListener("input",()=>dirty=true);setInterval(()=>{if(!dirty&&!el.querySelector("details[open],form:focus-within")&&!document.hidden)location.reload()},30000)})();</script></div>';
}
