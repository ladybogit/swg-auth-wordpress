<?php
defined( 'ABSPATH' ) || exit;

$commands = require dirname( __DIR__ ) . '/swg-auth-command-catalogue.php';
$groups   = array_count_values( array_column( $commands, 'group' ) );
ksort( $groups, SORT_NATURAL | SORT_FLAG_CASE );
?>
<div class="wrap swg-reference" id="swg-command-reference">
    <h1>Admin Commands</h1>
    <p>Look up a command and copy its syntax. Replace placeholders before use. Availability varies by server build and access level.</p>
    <div class="swg-filter" hidden>
        <label>Search commands
            <input type="search" placeholder="Try veteran, credits or a player name" autocomplete="off">
        </label>
        <label>Group
            <select id="swg-command-group">
                <option value="">All groups</option>
                <?php foreach ( $groups as $group => $count ) : ?>
                    <option value="<?php echo esc_attr( $group ); ?>"><?php echo esc_html( $group . ' (' . $count . ')' ); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Source
            <select id="swg-command-source">
                <option value="">All sources</option>
                <option value="Master">Master list</option>
                <option value="Sheet">Google Sheet</option>
                <option value="Both">In both lists</option>
            </select>
        </label>
        <button type="button" class="button" data-clear>Reset</button>
    </div>
    <div class="swg-results">
        <strong role="status"><?php echo count( $commands ); ?> commands</strong>
        <span data-feedback role="status"></span>
        <div class="swg-pager" hidden>
            <button type="button" class="button" data-prev>Previous</button>
            <span data-page></span>
            <button type="button" class="button" data-next>Next</button>
        </div>
    </div>
    <table class="widefat striped">
        <thead><tr><th scope="col">Command and syntax</th><th scope="col">Description and notes</th><th scope="col">Source</th></tr></thead>
        <tbody>
        <?php foreach ( $commands as $row ) : ?>
            <?php $source = count( $row['sources'] ) > 1 ? 'Both' : $row['sources'][0]; ?>
            <tr data-group="<?php echo esc_attr( $row['group'] ); ?>" data-source="<?php echo esc_attr( $source ); ?>">
                <td>
                <?php foreach ( $row['args'] ?: array( '' ) as $args ) : ?>
                    <div class="swg-syntax">
                        <code><b><?php echo esc_html( $row['command'] ); ?></b><?php echo $args ? ' ' . esc_html( $args ) : ''; ?></code>
                        <button hidden type="button" class="button button-small" data-copy>Copy</button>
                    </div>
                <?php endforeach; ?>
                </td>
                <td>
                    <?php echo esc_html( $row['description'] ); ?>
                    <?php foreach ( $row['notes'] as $note ) : ?>
                        <div class="swg-note"><?php echo esc_html( $note ); ?></div>
                    <?php endforeach; ?>
                    <?php if ( ! $row['description'] && ! $row['notes'] ) echo '—'; ?>
                </td>
                <td><span class="swg-source"><?php echo esc_html( $source ); ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p data-empty hidden>No matches. Try fewer words or reset the filters.</p>
    <p>Sources &nbsp; MasterCommandsListing1.txt &middot;
        <a href="https://docs.google.com/spreadsheets/d/1rHqi61nJEi5LHdSn1xkm0SlZH_AbzneeiU0WM72xS3Y/edit?gid=7441440#gid=7441440" target="_blank" rel="noopener noreferrer">Google Sheet</a>
    </p>
</div>
