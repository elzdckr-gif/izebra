<?php
/**
 * Punkt wejścia CLI dla zadań Cron na serwerze MyDevil:
 *   php ~/domains/izebra.pl/public_html/wp-content/themes/izebra-aqua/seo-cron/cron-runner.php guide
 *   php ~/domains/izebra.pl/public_html/wp-content/themes/izebra-aqua/seo-cron/cron-runner.php local
 *   php ~/domains/izebra.pl/public_html/wp-content/themes/izebra-aqua/seo-cron/cron-runner.php specialist
 * Opcjonalnie z flagą --dry-run do testu bez publikacji.
 */

if ( php_sapi_name() !== 'cli' ) {
    if ( ! headers_sent() ) {
        header( 'HTTP/1.1 403 Forbidden' );
    }
    exit( "Forbidden\n" );
}

$slot    = 'auto';
$dry_run = false;

if ( isset( $argv ) && is_array( $argv ) ) {
    foreach ( array_slice( $argv, 1 ) as $arg ) {
        if ( $arg === '--dry-run' ) {
            $dry_run = true;
        } elseif ( in_array( $arg, array( 'guide', 'local', 'specialist', 'auto' ), true ) ) {
            $slot = $arg;
        }
    }
}

$wp_load = dirname( __DIR__, 4 ) . '/wp-load.php';
if ( ! file_exists( $wp_load ) ) {
    fwrite( STDERR, "Nie znaleziono wp-load.php w $wp_load\n" );
    exit( 1 );
}

define( 'DOING_CRON', true );
require_once $wp_load;

if ( ! class_exists( 'IZ_SEO_Scheduler' ) ) {
    fwrite( STDERR, "Klasa IZ_SEO_Scheduler nie została załadowana.\n" );
    exit( 1 );
}

$result = IZ_SEO_Scheduler::run_slot( $slot, $dry_run );
echo wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) . "\n";
exit( ! empty( $result['ok'] ) ? 0 : 1 );
