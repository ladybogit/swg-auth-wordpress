<?php
defined('ABSPATH') || exit;

// Values exposed to reports are allowlisted. Raw logs, keys, paths and command lines stay out.
function swg_health_host($raw) {
    if (!is_array($raw) || ($raw['version']??0)!==2) return [];
    $out=['version'=>2,'extended'=>($raw['extended']??false)===true];
    foreach (['cpu','ram','disk','rx','tx','started'] as $k)
        if (is_numeric($raw[$k]??null)) $out[$k]=max(0,min(in_array($k,['rx','tx','started'],true)?PHP_INT_MAX:100,(float)$raw[$k]));
    foreach (['session'=>32,'candidate'=>64,'release'=>64] as $k=>$len)
        if (is_string($raw[$k]??null) && preg_match('/^[a-f0-9]{'.$len.'}$/D',$raw[$k])) $out[$k]=$raw[$k];
    foreach (['oci8','pgsql','java','ant','openssl','posix','postgres'] as $k) $out['deps'][$k]=($raw['deps'][$k]??false)===true;
    $php=$raw['deps']['php']??'';
    $out['deps']['php']=is_string($php) && preg_match('/^[0-9.]{3,20}$/D',$php)?$php:'Unknown';
    return $out;
}

function swg_health_population($prefix,$now,$players) {
    $slot=(int)floor($now/900)*900;
    $samples=get_option($prefix.'population',[]);
    if (isset($samples[$slot]) && $samples[$slot]>=$players) return;
    $samples=array_filter($samples,static function($t)use($slot){return $t>$slot-30*86400;},ARRAY_FILTER_USE_KEY);
    $samples[$slot]=(int)$players;
    update_option($prefix.'population',array_slice($samples,-2880,null,true),false);
}

function swg_health_issue_id($row) {
    $text=preg_replace('/\b\d+ seconds\b/','N seconds',$row[3]);
    return hash('sha256',implode('|',[$row[1],$row[2],$text,$row['signature']??'']));
}

function swg_health_collect($prefix,&$snapshot,$previous,$raw) {
    $host=swg_health_host($raw);
    $now=$snapshot['time'];
    $snapshot['host']=$host;
    $session=$host['session']??'';
    if (!$session) foreach ($snapshot['nodes'] as $id=>$node)
        if ($node['name']==='CentralServer' && $node['pid']) $session=$id;
    $snapshot['session']=$session;
    $snapshot['sessionSince']=$session && $session===($previous['session']??'') ?
        ($previous['sessionSince']??$now) : ($host['started']??$now);
    $issues=[];
    foreach (swg_ops_live_alerts($snapshot,$now) as $row) $issues[swg_health_issue_id($row)]=$row;
    $snapshot['issues']=$issues;
    $closed=array_diff_key($previous['issues']??[],$issues);
    if ($closed) {
        $rules=get_option($prefix.'rules',[]);
        if (array_intersect_key($rules,$closed)) update_option($prefix.'rules',array_diff_key($rules,$closed),false);
        $history=get_option($prefix.'resolved',[]);
        foreach ($closed as $row) {
            $row[0]=$now;
            $row[3]='Resolved · '.$row[3];
            $row['session']=$previous['session']??'';
            array_unshift($history,$row);
        }
        update_option($prefix.'resolved',array_slice($history,0,100),false);
    }
}

function swg_health_tick($prefix,$snap) {
    $now=$snap['time'];
    $plan=get_option($prefix.'schedule');
    if (!$plan || $plan['at']>$now) return;
    // Claim the one-shot schedule before dispatch. Never retry a missed restart.
    if (!delete_option($prefix.'schedule')) return;
    $result='Missed warning window';
    if ($now-$plan['at']<=45) {
        $result='Target unavailable or another operation pending';
        if (get_option($prefix.'maintenance',0)>$now || !empty(get_option($prefix.'live_archive',[])['hidden'])) {
            $result='Skipped during maintenance or archival';
        } elseif (function_exists('swg_ops_pg_state') && swg_ops_pg_state($snap)!=='ready') {
            $result='PostgreSQL unavailable';
        } elseif ($plan['minutes']===5 || !empty($snap['host']['extended'])) {
            foreach ($snap['nodes'] as $id=>$node) {
                if ($node['name']!=='CentralServer' || !$node['pid'] || !$node['restart']) continue;
                $job=['id'=>wp_generate_uuid4(),'phase'=>'queued','requested'=>$now,'target'=>$id,
                    'by'=>$plan['by'],'label'=>'Scheduled galaxy restart · '.$plan['reason'],'due'=>0,'minutes'=>$plan['minutes']];
                if (add_option($prefix.'job',$job,'',false)) $result='Restart queued';
                break;
            }
        } else $result='Extended warnings unavailable';
    }
    update_option($prefix.'last_schedule',gmdate('Y-m-d H:i',$now).' UTC · '.$result,false);
}

function swg_health_upgrade($prefix,$snap) {
    $order=get_option($prefix.'upgrade');
    if (!$order) return null;
    if (($snap['host']['release']??'')===$order['hash'] || $snap['time']>$order['expires']) {
        update_option($prefix.'upgrade_result',($snap['host']['release']??'')===$order['hash']?'Installed and verified':'Update expired or failed. Check the monitor journal.',false);
        delete_option($prefix.'upgrade');
    } elseif (empty($order['sent']) && ($snap['host']['candidate']??'')===$order['hash'] && !get_option($prefix.'job')) {
        $order['sent']=true;
        if (update_option($prefix.'upgrade',$order,false)) return $order['hash'];
    }
    return null;
}

function swg_health_summary($g,$s,$now) {
    $fresh=$now-($s['time']??0)<=20;
    $metrics=get_option(swg_ops_prefix($g).'readiness',[]);
    $ready=$fresh && swg_ops_metrics_current($g,$metrics);
    $services=[];
    foreach ($s['nodes']??[] as $node) {
        $name=$node['name'];
        if (!isset($services[$name])) $services[$name]=['running'=>0,'issues'=>0,'ready'=>0,'connected'=>0,'hasScenes'=>false];
        if (!$node['pid'] || !empty($node['responseIssue'])) ++$services[$name]['issues'];
        if (!$node['pid']) continue;
        ++$services[$name]['running'];
        $field=$name==='PlanetServer'?'readyPlanetScenes':'readyGameScenes';
        if (($node['signal']??'')==='central') ++$services[$name]['connected'];
        $services[$name]['hasScenes']=$ready && is_string($metrics[$field]??null);
        if ($ready && !empty($node['scene']) && is_string($metrics[$field]??null) &&
            in_array($node['scene'],explode(',',$metrics[$field]),true)) ++$services[$name]['ready'];
    }
    $db=function_exists('swg_ops_pg_state')?swg_ops_pg_state($s):
        (!empty($services['SwgDatabaseServer']['running'])?
            (in_array($g,swg_cluster_names(),true)?'Oracle connected':'Oracle unverified'):'Database process offline');
    return ['fresh'=>$fresh,'metrics'=>$ready,'services'=>$services,'database'=>$fresh?$db:'Unknown',
        'readiness'=>$ready?swg_ops_galaxy_readiness($g,$metrics):'Unknown'];
}

function swg_health_history($rows) {
    $groups=[];
    foreach ($rows as $row) {
        $id=$row[5].'|'.($row['session']??'').'|'.(int)!empty($row['recent']).'|'.swg_health_issue_id($row);
        if (!isset($groups[$id])) { $groups[$id]=$row; continue; }
        $groups[$id][0]=max($groups[$id][0],$row[0]);
        $groups[$id][4]+=$row[4];
        if (!empty($row['lines'])) $groups[$id]['lines']=array_slice(array_unique(array_merge($groups[$id]['lines']??[],$row['lines'])),0,32);
    }
    return array_values($groups);
}

function swg_health_advice($row,$nodes) {
    $text=implode(' ',$row['lines']??[]).' '.$row[3];
    $affected=[];
    foreach ($nodes as $node) {
        if ($node['name']==='' || stripos($text,$node['name'])===false) continue;
        if ($node['scene']!=='' && !preg_match('/\b'.preg_quote($node['scene'],'/').'\b/i',$text) &&
            !preg_match('/\b'.preg_quote($node['name'],'/').'[: ]+'.(int)$node['pid'].'\b/i',$text)) continue;
        $affected[]=trim($node['name'].' '.$node['scene']);
    }
    $hint='';
    foreach ([
        '/bind|address already in use/i'=>'Check the listening PID with ss -lntup before starting another service.',
        '/empty sceneId/i'=>'Review the planet list and scene arguments before restarting this planet.',
        '/null obj_id/i'=>'Check the referenced object against a database backup before editing it.',
        '/lost connection to central/i'=>'Compare CentralServer uptime with the disconnect time. Check the shutdown log.',
        '/pulse/i'=>'Check the shared SWG_OPS_DIR and CentralServer pulse timestamp.',
        '/ORA-|TNS-|PostgreSQL/i'=>'Verify the database listener, driver and service account connection.',
        '/heartbeat/i'=>'Check the monitor journal, HTTPS route and galaxy key.',
    ] as $pattern=>$message) if (preg_match($pattern,$text)) { $hint=$message; break; }
    return trim(implode(', ',array_unique($affected)).' '.$hint);
}
