<?php
defined('ABSPATH') || exit;

function swg_profile_tabs($g) {
    $tabs=[];
    foreach (swg_cluster_groups() as $tab) $tabs[$tab]=get_option(swg_cluster_option($g,$tab),null);
    return $tabs;
}

// Record only changed tabs, including whether they inherited the original settings.
function swg_profile_commit($g,$changes,$reason) {
    $before=swg_profile_tabs($g);
    $old=$fields=[];
    foreach ($changes as $tab=>$values) {
        if (!array_key_exists($tab,$before) || ($values!==null && !is_array($values))) return false;
        if ($values===$before[$tab]) continue;
        $old[$tab]=$before[$tab];
        foreach (array_unique(array_merge(array_keys((array)$before[$tab]),array_keys((array)$values))) as $field)
            if (($before[$tab][$field]??null)!==($values[$field]??null)) $fields[]=$field;
    }
    if (!$old) return true;
    $key=swg_ops_prefix($g).'revisions';
    $history=get_option($key,[]);
    $id=bin2hex(random_bytes(8));
    $record=['time'=>time(),'by'=>wp_get_current_user()->user_login,'reason'=>$reason,'fields'=>$fields,'tabs'=>$old];
    if (!update_option($key,[$id=>$record]+array_slice($history,0,19,true),false)) return false;
    $written=[];
    foreach ($old as $tab=>$previous) {
        $option=swg_cluster_option($g,$tab);
        $value=$changes[$tab];
        if (get_option($option,null)!==$previous ||
            !($value===null?delete_option($option):update_option($option,$value,false))) {
            foreach ($written as $name=>$data) {
                if ($data===null) delete_option($name);
                else update_option($name,$data,false);
            }
            return false;
        }
        $written[$option]=$previous;
    }
    return true;
}

function swg_profile_fields() {
    $types=[];
    foreach (swg_cfg_map() as [$key,$type]) $types[$key]=$type;
    $groups=swg_cluster_groups();
    $fields=[];
    foreach (get_registered_settings() as $key=>$def) {
        if (!isset($groups[$def['group']],$types[$key]) || $key==='swg-auth-cluster-name') continue;
        $fields[$key]=[$groups[$def['group']],$types[$key]];
    }
    return $fields;
}

function swg_profile_validate($profile,$tabs) {
    if (($profile['format']??null)!=='swg-profile-1' || empty($profile['values']) || !is_array($profile['values'])) return false;
    $allowed=swg_profile_fields();
    $changes=[];
    foreach ($profile['values'] as $key=>$v) {
        if (!isset($allowed[$key]) || !is_string($v)) return false;
        [$tab,$type]=$allowed[$key];
        if ($type==='planet' || $type==='bool') {
            if (!in_array($v,['on','off'],true)) return false;
        } elseif (swg_cfg_value($type,$v)===null) return false;
        if (!isset($changes[$tab])) $changes[$tab]=(array)$tabs[$tab];
        $changes[$tab][$key]=(string)sanitize_option($key,$v);
    }
    return $changes;
}

function swg_profile_action($g,$op,$post) {
    // admin-post.php does not load the server settings page or its field registry.
    if (!function_exists('swg_auth_server_settings')) {
        require_once __DIR__.'/swg-auth-server-settings.php';
        swg_auth_server_settings();
    }
    $p=swg_ops_prefix($g);
    if (get_option($p.'job') && $op!=='export') wp_die('Wait for the pending job to finish.');
    if ($op==='export') {
        $values=swg_with_cluster($g,static function(){
            $result=[];
            foreach (swg_profile_fields() as $key=>[$tab,$type]) {
                $v=get_option($key,null);
                if (!is_scalar($v)) continue;
                $v=(string)$v;
                if ($type==='planet' || $type==='bool') $v=swg_cfg_value('bool',$v)??'off';
                elseif (swg_cfg_value($type,$v)===null) continue;
                $result[$key]=$v;
            }
            return $result;
        });
        swg_health_download('settings',['format'=>'swg-profile-1','values'=>$values]);
    }
    if ($op==='import') {
        $file=$_FILES['profile']??[];
        if (($file['error']??1)!==0 || !is_uploaded_file($file['tmp_name']) || filesize($file['tmp_name'])>262144) wp_die('Choose a JSON profile under 256 KiB.');
        $changes=swg_profile_validate(json_decode(file_get_contents($file['tmp_name']),true,12),swg_profile_tabs($g));
    } else {
        $id=$post['id']??'';
        $changes=is_string($id)?(get_option($p.'revisions',[])[$id]['tabs']??null):null;
    }
    if (!$changes || !swg_profile_commit($g,$changes,$op)) wp_die('Profile rejected or backup failed. Review settings history.');
}

function swg_live_reverse($g,$id) {
    $p=swg_ops_prefix($g);
    $snap=get_option($p.'snapshot',[]);
    $cfg=get_option($p.'live_cfg',[]);
    if (!isset(swg_ops_galaxies()[$g]) || !in_array($g,swg_cluster_names(),true) || empty($snap['cfgWrite']) ||
        time()-$snap['time']>20 || time()-($snap['cfgTime']??0)>75 ||
        (function_exists('swg_ops_pg_state') && swg_ops_pg_state($snap)!=='ready')) return false;
    foreach (get_option($p.'log',[]) as $record) {
        if ($record['result']!=='complete' || empty($record['edits'])) continue;
        if ($record['id']!==$id) return false;
        $edits=[];
        foreach ($record['edits'] as $field=>[$old,$applied]) {
            $type=swg_cfg_map()[$field][1]??'';
            if (!$type || $type==='planet' || ($cfg['values'][$field][0]??null)!==$applied || swg_cfg_value($type,$old)!==$old) return false;
            $edits[$field]=[$applied,$old];
        }
        foreach ($snap['nodes'] as $target=>$node) {
            if ($node['name']!=='CentralServer' || !$node['restart'] || !$node['pid']) continue;
            return add_option($p.'job',['id'=>wp_generate_uuid4(),'target'=>$target,'phase'=>'queued','requested'=>time(),'due'=>0,
                'label'=>'Live CFG rollback · '.implode(', ',array_keys($edits)),'edits'=>$edits,'by'=>wp_get_current_user()->user_login],'',false);
        }
        break;
    }
    return false;
}

function swg_profile_tools($g) {
    $p=swg_ops_prefix($g);
    echo '<details style="padding:12px;background:white;margin:12px 0"><summary>Search all tabs · Profiles · Change history</summary>';
    echo '<p><input type="search" id="swg-all-fields" placeholder="Search registered settings across tabs" style="width:340px"></p><div id="swg-results" style="max-height:240px;overflow:auto"></div>';
    $index=[];
    foreach (get_registered_settings() as $key=>$def) {
        $tab=swg_cluster_groups()[$def['group']]??'';
        if (!$tab) continue;
        $label=is_string($def['description']??null)?wp_strip_all_tags($def['description']):'';
        $index[]=[$tab.' · '.$label.' · '.$key,add_query_arg(['page'=>'swg-auth-server-settings','galaxy'=>rawurlencode($g),'tab'=>$tab],admin_url('admin.php')),$key];
    }
    echo '<script type="application/json" id="swg-field-index">'.wp_json_encode($index,JSON_HEX_TAG|JSON_HEX_AMP).'</script>';
    echo '<p>Profiles transfer mapped CFG values. Cluster identity, secrets, custom text and schedules stay on this site. Import and restore affect saved settings only.</p>';
    swg_health_form($g,'export','Export JSON');
    swg_health_form($g,'import','Import profile','<input type="file" required name="profile" accept=".json">','Back up and replace the matching settings for this galaxy?');
    foreach (get_option($p.'log',[]) as $entry) {
        if ($entry['result']!=='complete' || empty($entry['edits'])) continue;
        echo '<p>Last live change · '.esc_html(gmdate('Y-m-d H:i',$entry['finished']).' UTC · '.$entry['by'].' · '.implode(', ',array_keys($entry['edits']))).'</p>';
        swg_health_form($g,'reverse','Undo live CFG change and restart','<input type="hidden" name="id" value="'.esc_attr($entry['id']).'">','Restore previous live values and restart the galaxy after a five-minute warning?');
        break;
    }
    echo '<h3>Saved settings · last 20 revisions</h3>';
    foreach (get_option($p.'revisions',[]) as $id=>$revision) {
        echo '<details><summary>'.esc_html(gmdate('Y-m-d H:i:s',$revision['time']).' UTC · '.$revision['by'].' · '.$revision['reason'].' · '.implode(', ',array_keys($revision['tabs']))).'</summary><p>'.esc_html(implode(', ',$revision['fields'])).'</p>';
        swg_health_form($g,'rollback','Restore previous tabs','<input type="hidden" name="id" value="'.esc_attr($id).'">','Back up current settings and restore the listed tabs to their previous state?');
        echo '</details>';
    }
    echo '</details>';
    ?>
    <script>
    document.addEventListener('DOMContentLoaded',()=>{
        const index=JSON.parse(document.querySelector('#swg-field-index').textContent);
        const results=document.querySelector('#swg-results');
        document.querySelector('#swg-all-fields').oninput=e=>{
            const term=e.target.value.trim().toLowerCase();
            results.textContent='';
            if(!term)return;
            for(const [label,url,key] of index)if(label.toLowerCase().includes(term)){
                const a=document.createElement('a');
                a.textContent=label; a.href=url+'#field='+encodeURIComponent(key);
                results.append(a,document.createElement('br'));
            }
        };
        const key=new URLSearchParams(location.hash.slice(1)).get('field');
        const target=key && Array.from(document.getElementsByName(key)).find(el=>el.type!=='hidden');
        if(target){target.scrollIntoView({block:'center'});target.focus();}
        const dirty=new Set();
        for(const form of document.querySelectorAll('#swg-cfg form')){
            if(!form.querySelector('[name=option_page]'))continue;
            const note=document.createElement('strong');
            note.style.cssText='position:sticky;top:40px;padding:8px;background:#fff2c1;z-index:3';
            note.hidden=true; note.textContent='Unsaved changes · review Live CFG after saving';
            form.prepend(note);
            const track=e=>{
                const field=e.target;
                if(!field.name || field.type==='search')return;
                const changed=field.options?Array.from(field.options).some(o=>o.selected!==o.defaultSelected):
                    ['checkbox','radio'].includes(field.type)?field.checked!==field.defaultChecked:field.value!==field.defaultValue;
                if(changed)dirty.add(field);else dirty.delete(field);
                field.style.outline=changed?'2px solid #b57800':'';
                note.hidden=!dirty.size;
            };
            form.addEventListener('input',track);form.addEventListener('change',track);
            form.addEventListener('submit',()=>dirty.clear());
        }
        window.addEventListener('beforeunload',e=>{if(dirty.size){e.preventDefault();e.returnValue='';}});
    });
    </script>
    <?php
}
