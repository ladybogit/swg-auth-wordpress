<?php
// Check the server's DTII table against the WordPress expansion masks.
$base = __DIR__.'/../c++/full-files/swg-main/';
$path = '/sku.0/sys.server/compiled/game/datatables/veteran_rewards/events.';
$tab = $base.'dsrc'.$path.'tab';
$iff = $base.'data'.$path.'iff';
$plugin = file_get_contents(__DIR__.'/../swg-auth/includes/swg-auth-account-bits.php');
$groups = [
    'jtl'=>['6moJTL'],
    'ep3'=>['ROWpreorder','ROWretail'],
    'tow'=>['ToOWretail','ToOWpreorder'],
    'coa'=>['COAretail'],
];
$required = [];
foreach ($groups as $flag=>$ids) {
    if (!preg_match('/if\s*\(\s*\$'.$flag.'_enabled\s*\)\s*\$game_bits\s*\|=\s*(0x[0-9a-f]+);/i',$plugin,$m))
        throw new RuntimeException("Missing plugin bit for $flag");
    foreach ($ids as $id) $required[$id]=hexdec($m[1]);
}
$lines=file($tab);
$data=file_get_contents($iff);
$length=function($p) use (&$data) {return unpack('V',$data,$p)[1];};
$p=strpos($data,'TYPE')+8;
$types=explode("\0",rtrim(substr($data,$p,unpack('N',$data,$p-4)[1]),"\0"));
$p=strpos($data,'ROWS',$p)+8;
$n=$length($p);
$p+=4;
if ($n!==count($lines)-2 || $n!==100 || count($types)!==23) throw new RuntimeException('Unexpected table layout');
for ($i=2;$i<count($lines);$i++) {
    $fields=explode("\t",$lines[$i]);
    $id=$fields[0];
    foreach ($types as $col=>$type) {
        if ($type[0]==='s') {
            $end=strpos($data,"\0",$p);
            if ($end===false || ($col===0 && substr($data,$p,$end-$p)!==$id)) throw new RuntimeException("Invalid row $i");
            $p=$end+1;
        } else {
            if ($col===5) {
                $mask=$required[$id] ?? 0;
                if ($length($p)!==$mask || (int)$fields[5]!==$mask) throw new RuntimeException("Mask mismatch for $id");
                unset($required[$id]);
            }
            $p+=4;
        }
    }
}
if ($required || $p!==strlen($data)) throw new RuntimeException('Missing events or incorrect IFF length');
echo "All 100 account flags match in source and IFF, including six plugin expansion rewards.\n";
define('ABSPATH', __DIR__);
function add_action(...$args){}
function add_filter(...$args){}
function current_user_can(...$args){return true;}
function update_user_meta($id,$key,$value){$GLOBALS['saved'][$key]=$value;}
require __DIR__.'/../swg-auth/admin/swg-auth-user-settings.php';
$_POST=['swg-auth-expansion-jtl'=>'off','swg-auth-expansion-tow'=>'on'];
swg_auth_expansions_update(1);
if ($saved!==$_POST) throw new RuntimeException('Expansion save mismatch');
echo "Explicit on/off and omitted expansion fields passed.\n";
