<?php
if ( PHP_SAPI !== 'cli' ) exit;
require __DIR__ . '/monitor.php';
require __DIR__ . '/logging-profile.php';

try {
    $file = $argv[1] ?? (__DIR__ . '/monitor.shadhowfire.json');
    $cfg = json_decode(file_get_contents($file), false, 32, JSON_THROW_ON_ERROR);
    if (!is_object($cfg) || empty($cfg->galaxy) || !preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $cfg->galaxy))
        throw new RuntimeException('Check the galaxy in the monitor configuration.');
    $url = $cfg->url ?? '';
    $suffix = '/swg-ops/v1/heartbeat';
    if (parse_url($url, PHP_URL_SCHEME) !== 'https' || substr($url, -strlen($suffix)) !== $suffix)
        throw new RuntimeException('Expected an HTTPS WordPress heartbeat URL.');
    $probe = (array) $cfg;
    if (isset($probe['tlsCertificate']) && !is_file($probe['tlsCertificate'])) {
        if ($probe['tlsCertificate'] !== '/home/swg/swg-main/ops/xampp-public.crt')
            throw new RuntimeException('Configured certificate file is missing.');
        $probe['tlsCertificate'] = __DIR__ . '/xampp-public.crt';
    }
    $ctx = stream_context_create(array('ssl'=>ops_tls_options($probe),
        'http'=>array('follow_location'=>0,'timeout'=>8)));
    $index = file_get_contents(substr($url, 0, -strlen($suffix)) . '/', false, $ctx);
    $methods = json_decode((string)$index, true)['routes'][$suffix]['methods'] ?? array();
    if (!in_array('POST', $methods, true)) throw new RuntimeException('Cannot verify the WordPress monitor route.');
    echo "Verified HTTPS and WordPress heartbeat route.\n";
    if (isset($argv[2])) {
        $root = '/home/swg/swg-main';
        ops_stock_launcher($root);
        $cfg->monitorOnly = false;
        $cfg = ops_logging_profile($cfg, $root);
        $json = json_encode($cfg, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (!file_put_contents($argv[2], $json . "\n")) throw new RuntimeException('Cannot stage monitor configuration.');
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
