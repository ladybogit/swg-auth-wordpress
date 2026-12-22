<?php
defined( 'ABSPATH' ) || exit;

$param = static function ( $key ) {
    return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] )
        ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
};
$selected = $param( 'resource-class' );
$display = $param( 'display' );
$name = $param( 'resource-name' );
$page_size = 50;
$resource_page = min( 1000000, max( 1, (int) $param( 'resource-page' ) ) );
$offset = ( $resource_page - 1 ) * $page_size;
$has_next = false;

// Use the complete path to distinguish identically named branches.
$paths = $children = $parents = $labels = array();
foreach ( $resources as $slug => $metadata ) {
    $paths[ implode( '/', $metadata['classes'] ) ][] = $slug;
}
foreach ( $resources as $slug => $metadata ) {
    $branch = $metadata['classes'];
    $label = array_pop( $branch );
    $parent = $branch ? $paths[ implode( '/', $branch ) ][0] : '';
    $parents[ $slug ] = $parent;
    $siblings = $paths[ implode( '/', $metadata['classes'] ) ];
    $labels[ $slug ] = count( $siblings ) > 1 ? $label . ' (' . $slug . ')' : $label;
    $children[ $parent ][ $slug ] = $labels[ $slug ];
}
if ( ! isset( $labels[ $selected ] ) ) {
    $selected = '';
}
$single = 'single' === $display && '' !== $name;
$listing = ! $single && '' !== $selected && ( 'class' === $display || empty( $children[ $selected ] ) );
$base = site_url() . '/?page_id=resources';
$url = static function ( $slug, $mode = 'browse' ) use ( $base ) {
    return '' === $slug ? $base : $base . '&display=' . $mode . '&resource-class=' . rawurlencode( $slug );
};
$icon = static function ( $slug ) use ( $resources ) {
    return plugins_url() . '/swg-auth/public/img/resources/' . $resources[ $slug ]['image'];
};
$error = '';
$detail = null;
$clock = null;
$rows = array();

// Browsing categories uses local metadata. Only fetch Oracle data for actual resources.
if ( $listing || $single ) {
    $connection = swg_auth_oci_connect();
    if ( ! $connection ) {
        $error = 'Unable to connect to the resource database.';
    } else {
        $statement = oci_parse( $connection, 'SELECT * FROM CLOCK' );
        $clock = $statement && oci_execute( $statement ) ? oci_fetch_array( $statement ) : false;
        if ( $statement ) {
            oci_free_statement( $statement );
        }
        if ( $single ) {
            $sql = 'SELECT * FROM RESOURCE_TYPES WHERE RESOURCE_NAME = :resource_name';
        } else {
            $branch = array( $selected );
            for ( $i = 0; $i < count( $branch ); ++$i ) {
                foreach ( $children[ $branch[ $i ] ] ?? array() as $slug => $label ) {
                    $branch[] = $slug;
                }
            }
            // All keys in this list come from the bundled resource metadata.
            // ROWNUM supports the older Oracle versions used by SWG. Fetch one extra row.
            $sql = "SELECT * FROM (SELECT r.*, ROWNUM AS row_num FROM (
                SELECT RESOURCE_NAME, RESOURCE_CLASS, ATTRIBUTES, DEPLETED_TIMESTAMP
                FROM RESOURCE_TYPES WHERE RESOURCE_NAME NOT LIKE '@%' AND RESOURCE_CLASS IN ('"
                . implode( "', '", $branch ) . "') ORDER BY RESOURCE_NAME, RESOURCE_CLASS, ROWID
                ) r WHERE ROWNUM <= :last_row) WHERE row_num > :first_row ORDER BY row_num";
        }
        $statement = oci_parse( $connection, $sql );
        if ( $statement && ! $single ) {
            $last_row = $offset + $page_size + 1;
            oci_bind_by_name( $statement, ':first_row', $offset );
            oci_bind_by_name( $statement, ':last_row', $last_row );
        }
        if ( ! $statement || ( $single && ! oci_bind_by_name( $statement, ':resource_name', $name ) ) || ! oci_execute( $statement ) ) {
            $error = 'Unable to load resources.';
        } elseif ( $single ) {
            $detail = oci_fetch_array( $statement, OCI_ASSOC | OCI_RETURN_NULLS );
            if ( ! $detail || ! isset( $labels[ $detail['RESOURCE_CLASS'] ] ) ) {
                $error = 'Resource not found.';
                $detail = null;
            } elseif ( '' === $selected ) {
                $selected = $detail['RESOURCE_CLASS'];
            }
        } else {
            while ( $row = oci_fetch_array( $statement, OCI_ASSOC | OCI_RETURN_NULLS ) ) {
                if ( count( $rows ) === $page_size ) {
                    $has_next = true;
                    break;
                }
                $rows[] = $row;
            }
        }
        if ( $statement ) {
            oci_free_statement( $statement );
        }
        oci_close( $connection );
    }
}
$depletion = static function ( $row ) use ( $clock ) {
    if ( ! $clock ) return 'Date unavailable';
    $delta = $row['DEPLETED_TIMESTAMP'] - $clock['LAST_SAVE_TIME'];
    return ( $delta > 0 ? 'Depletes ' : 'Depleted ' ) . wp_date( get_option( 'date_format' ), strtotime( $clock['LAST_SAVE_TIMESTAMP'] ) + $delta );
};
$trail = array();
for ( $id = $selected; '' !== $id; $id = $parents[ $id ] ) {
    array_unshift( $trail, $id );
}
$back = $single ? $url( $selected, 'class' ) :
    $url( $listing && isset( $children[ $selected ] ) ? $selected : ( $parents[ $selected ] ?? '' ) );
if ( $single && $resource_page > 1 ) $back .= '&resource-page=' . $resource_page;
$choices = $single || $listing ? array() : $children[ $selected ];
natcasesort( $choices );
$title = $single ? $name : ( $labels[ $selected ] ?? 'Select a resource class' );
?>
<section class="swg-crate" aria-label="Crate of Free Resources">
    <div class="crate-bar">Crate of Free Resources</div>
    <div class="crate-body">
        <nav class="crate-path" aria-label="Resource path">
            <a href="<?php echo esc_url( $base ); ?>">Resources</a>
            <?php foreach ( $trail as $id ) : ?>
                <span aria-hidden="true">›</span>
                <a href="<?php echo esc_url( $url( $id ) ); ?>"><?php echo esc_html( $labels[ $id ] ); ?></a>
            <?php endforeach; ?>
        </nav>
        <h2><?php echo esc_html( $title ); ?></h2>
        <?php if ( $error ) : ?>
            <p role="alert"><?php echo esc_html( $error ); ?></p>
        <?php elseif ( $detail ) : ?>
            <div class="crate-detail">
                <img src="<?php echo esc_url( $icon( $detail['RESOURCE_CLASS'] ) ); ?>" alt="">
                <div><strong><?php echo esc_html( $labels[ $detail['RESOURCE_CLASS'] ] ); ?></strong>
                <div><?php echo esc_html( $depletion( $detail ) ); ?></div></div>
            </div>
            <dl class="crate-stats">
                <?php foreach ( swg_auth_parse_resource_attributes( $detail['ATTRIBUTES'] ) as $stat => $value ) : ?>
                    <div><dt><?php echo esc_html( $stat ); ?></dt><dd><?php echo (int) $value; ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <p>Available on &nbsp; <?php echo esc_html( implode( ', ', swg_auth_get_resource_planets( $detail['FRACTAL_SEEDS'] ) ) ?: 'No planets listed' ); ?></p>
        <?php elseif ( $listing && ! $rows ) : ?>
            <p>No resources were found in this class.</p>
        <?php else : ?>
            <form method="get" action="<?php echo esc_url( site_url() ); ?>">
                <input type="hidden" name="page_id" value="resources">
                <input type="hidden" name="display" value="<?php echo $listing ? 'single' : 'browse'; ?>">
                <?php if ( $listing ) : ?>
                    <input type="hidden" name="resource-page" value="<?php echo $resource_page; ?>">
                    <input type="hidden" name="resource-class" value="<?php echo esc_attr( $selected ); ?>">
                    <div class="swg-stat-sort" hidden>
                        <label>Sort this page by <select data-stat-key></select></label>
                        <select aria-label="Sort order" data-order><option value="high">High to Low</option><option value="low">Low to High</option></select>
                    </div>
                    <table class="crate-list" aria-label="Choose a resource"><tbody>
                    <?php foreach ( $rows as $row ) : ?>
                        <tr><td><label class="crate-option">
                            <input required type="radio" name="resource-name" value="<?php echo esc_attr( $row['RESOURCE_NAME'] ); ?>">
                            <img src="<?php echo esc_url( $icon( $row['RESOURCE_CLASS'] ) ); ?>" alt="">
                            <span class="crate-text"><strong><?php echo esc_html( $row['RESOURCE_NAME'] ); ?></strong>
                                <small><?php echo esc_html( $labels[ $row['RESOURCE_CLASS'] ] . ' · ' . $depletion( $row ) ); ?></small>
                                <span class="crate-values">
                                <?php foreach ( swg_auth_parse_resource_attributes( $row['ATTRIBUTES'], true ) as $stat => $value ) : ?>
                                    <span data-stat="<?php echo esc_attr( $stat ); ?>" data-value="<?php echo (int) $value; ?>"><?php echo esc_html( $stat ); ?> <b><?php echo (int) $value; ?></b></span>
                                <?php endforeach; ?>
                                </span>
                            </span>
                        </label></td></tr>
                    <?php endforeach; ?>
                    </tbody></table>
                <?php else : ?>
                    <?php if ( $selected ) : ?><p>Choose a subtype or view all resources in this class.</p><?php endif; ?>
                    <div class="crate-list" role="radiogroup" aria-label="Choose a resource class">
                        <?php foreach ( $choices as $slug => $label ) : ?>
                            <label class="crate-option">
                                <input required type="radio" name="resource-class" value="<?php echo esc_attr( $slug ); ?>">
                                <img src="<?php echo esc_url( $icon( $slug ) ); ?>" alt="">
                                <span class="crate-text"><?php echo esc_html( $label ); ?></span>
                                <?php if ( isset( $children[ $slug ] ) ) : ?><small><?php echo count( $children[ $slug ] ); ?> subtypes ›</small><?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="crate-actions">
                    <?php if ( $selected ) : ?><a href="<?php echo esc_url( $back ); ?>">Back</a><?php endif; ?>
                    <?php if ( $choices && $selected ) : ?><a href="<?php echo esc_url( $url( $selected, 'class' ) ); ?>">View all</a><?php endif; ?>
                    <button type="submit">OK</button>
                </div>
            </form>
        <?php endif; ?>
        <?php if ( $listing && ! $error && ( $resource_page > 1 || $has_next ) ) : ?>
            <nav class="crate-actions" aria-label="Resource pages">
                <?php if ( $resource_page > 1 ) : ?>
                    <a href="<?php echo esc_url( $url( $selected, 'class' ) . '&resource-page=' . ( $resource_page - 1 ) ); ?>">Previous</a>
                <?php endif; ?>
                <span>Page <?php echo $resource_page; ?></span>
                <?php if ( $has_next ) : ?>
                    <a href="<?php echo esc_url( $url( $selected, 'class' ) . '&resource-page=' . ( $resource_page + 1 ) ); ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php if ( $single || $error || ( $listing && ! $rows ) ) : ?>
            <div class="crate-actions"><a href="<?php echo esc_url( $back ); ?>">Back</a></div>
        <?php endif; ?>
    </div>
</section>
