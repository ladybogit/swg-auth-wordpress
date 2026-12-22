<?php
require __DIR__.'/../c++/full-files/swg-main/ops/cfg-write.php';
function check_write($ok) {
    if (!$ok) throw new RuntimeException('Write test failed at '.debug_backtrace()[0]['line']);
}
$root=sys_get_temp_dir().'/cfg-'.bin2hex(random_bytes(6));
$dir=$root.'/exe/linux';
mkdir($dir,0700,true);
$path=$dir.'/localOptions.cfg';
$raw="[GameServer]\r\nlifeday=false # event\r\ngrantGift=true\r\n[ConnectionServer]\r\nvalidateStationKey=0\r\n";
$edits=['GameServer.lifeday'=>['off','on'],'GameServer.grantGift'=>['on','off']];
try {
    file_put_contents($dir.'/servercommon.cfg',".include localOptions.cfg\n");
    file_put_contents($path,$raw);
    check_write(!ops_cfg_write($root,['GameServer.lifeday'=>['on','off']]));
    check_write(!ops_cfg_write($root,['GameServer.lifeday'=>['off',"on\nx=1"]]));
    check_write(file_get_contents($path)===$raw);
    check_write(ops_cfg_write($root,$edits));
    check_write(file_get_contents($path)===str_replace(['lifeday=false','grantGift=true'],['lifeday=true','grantGift=false'],$raw));
    check_write(!ops_cfg_write($root,$edits));
    echo "CFG write checks passed\n";
} finally {
    $walk=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($walk as $f) $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());
    rmdir($root);
}
