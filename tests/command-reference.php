<?php
if ( PHP_SAPI !== 'cli' ) exit;
define( 'ABSPATH', __DIR__ );
function esc_attr( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ) { return esc_attr( $text ); }
ob_start();
require __DIR__ . '/../swg-auth/admin/html/swg-auth-admin-commands-html.php';
$html = ob_get_clean();
$paths = array();
foreach ( $commands as $row ) {
    $path = strtolower( trim( $row['command'] ) );
    if ( isset( $paths[ $path ] ) || count( array_unique( $row['args'] ) ) !== count( $row['args'] ) ) {
        throw new Exception( 'Duplicate command or syntax: ' . $path );
    }
    $paths[ $path ] = $row;
}
if ( count( $paths ) !== 570 || count( $groups ) !== 22 || count( $paths['/credits']['args'] ) !== 2 ||
     count( $paths['/object setname']['sources'] ) !== 2 || count( $paths['/server teststructureplacement']['sources'] ) !== 2 ||
     strpos( $html, '&lt;oid&gt;' ) === false || strpos( $html, '<form' ) !== false ) {
    throw new Exception( 'Reference rendering or source merge failed.' );
}
echo isset( $argv[1] ) ? $html : "Command catalogue and rendering checks passed.\n";
