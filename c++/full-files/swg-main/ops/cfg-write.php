<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/swg-live-cfg.php';

// Resolve every destination locally from the active include tree.
function ops_cfg_write($root, $edits) {
    $root = realpath($root);
    if (!$root || !$edits || !is_array($edits) || is_file($root.'/webcfg.properties')) return false;
    $live = swg_cfg_scan($root);
    $files = [];
    foreach ($edits as $key => $pair) {
        $type = swg_cfg_map()[$key][1] ?? null;
        if (!$type || $type === 'planet' || !isset($live['values'][$key]) ||
            !is_array($pair) || count($pair)!==2 || !isset($pair[0],$pair[1])) return false;
        [$old,$file] = $live['values'][$key];
        $new = swg_cfg_value($type,$pair[1]);
        if ($old !== $pair[0] || $new === null || $new !== $pair[1] ||
            !preg_match('~^exe/linux/[\w.-]+\.cfg$~D',$file)) return false;
        $files[$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$file)][$key] = [$old,$type,$new];
    }
    $original = $pending = $written = [];
    $backup = $root.'/cfg-backups/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
    if (!mkdir($backup,0700,true)) return false;
    try {
        foreach ($files as $file => $changes) {
            if (realpath($file)!==$file || !is_writable($file)) return false;
            $raw = file_get_contents($file);
            if ($raw===false || file_put_contents($backup.'/'.basename($file),$raw)!==strlen($raw)) return false;
            $original[$file]=$raw;
            $lines=preg_split('/(?<=\n)/',$raw);
            $section='';
            $targets=[];
            foreach ($lines as $i=>$line) {
                if (preg_match('/^\s*\[(\w+)\]/',$line,$m)) $section=$m[1];
                if (!preg_match('/^([ \t]*(\w+)[ \t]*=[ \t]*)([^#;\r\n]*?)([ \t]*(?:[#;].*)?\r?\n?)$/D',$line,$m)) continue;
                foreach ($changes as $key=>[$old,$type,$new]) {
                    if (strcasecmp($section.'.'.$m[2],$key)!==0) continue;
                    if (isset($targets[$key]) || swg_cfg_value($type,$m[3])!==$old) return false;
                    $targets[$key]=true;
                    if ($type==='bool') $new=in_array($m[3],['0','1'],true) ? (string)(int)($new==='on') : ($new==='on'?'true':'false');
                    $lines[$i]=$m[1].$new.$m[4];
                }
            }
            if (count($targets)!==count($changes)) return false;
            $pending[$file]=tempnam(dirname($file),'.swg-');
            $text=implode('',$lines);
            if (!$pending[$file] || file_put_contents($pending[$file],$text)!==strlen($text) ||
                !chmod($pending[$file],fileperms($file)&0777)) return false;
        }
        foreach ($pending as $file=>$temp) {
            if (file_get_contents($file)!==$original[$file] || !rename($temp,$file)) return false;
            $written[]=$file;
        }
        $after=swg_cfg_scan($root);
        foreach ($edits as $key=>$pair) {
            if (($after['values'][$key][0]??null)!==$pair[1]) return false;
        }
        $written=[];
        return true;
    } finally {
        foreach ($written as $file) copy($backup.'/'.basename($file),$file);
        foreach ($pending as $temp) if ($temp && file_exists($temp)) unlink($temp);
    }
}
