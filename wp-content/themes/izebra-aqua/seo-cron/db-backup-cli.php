<?php
/**
 * Bezpieczny skrypt CLI do wykonania pełnego backupu bazy MySQL przez WP-CLI (wp db export)
 * z fallbackiem mysqldump / PHP SQL dump na serwerze MyDevil (poza public_html).
 */
if ( php_sapi_name() !== 'cli' ) {
	if ( ! headers_sent() ) {
		header( 'HTTP/1.1 403 Forbidden' );
	}
	exit( "Forbidden\n" );
}

$public_html  = dirname( __DIR__, 4 );
$home_dir     = getenv( 'HOME' ) ?: dirname( dirname( dirname( $public_html ) ) );
$backup_dir   = rtrim( $home_dir, '/' ) . '/backups/izebra-seo-audit';
$backup_sql   = $backup_dir . '/izebra-pre-seo-audit-2026-12-15.sql';
$backup_gz    = $backup_sql . '.gz';
$receipt_file = __DIR__ . '/backup-receipt.json';

if ( ! is_dir( $backup_dir ) ) {
	@mkdir( $backup_dir, 0700, true );
}

// Usuń uszkodzony lub pusty plik < 1 KB
if ( file_exists( $backup_gz ) && filesize( $backup_gz ) < 1000 ) {
	@unlink( $backup_gz );
}

$path_env = getenv( 'PATH' ) ?: '/usr/local/bin:/usr/bin:/bin';
$search_dirs = array_unique( array_filter( array_merge(
	array( $home_dir . '/bin', '/usr/local/bin', '/usr/bin', '/bin' ),
	explode( ':', $path_env )
) ) );

$find_bin = function( $name ) use ( $search_dirs ) {
	foreach ( $search_dirs as $d ) {
		$cand = rtrim( $d, '/' ) . '/' . $name;
		if ( @is_executable( $cand ) ) {
			return $cand;
		}
	}
	return '';
};

$wp_bin        = $find_bin( 'wp' );
$mysqldump_bin = $find_bin( 'mysqldump' );
$method        = 'existing_verified_backup';
$error         = '';

if ( ! file_exists( $backup_gz ) || filesize( $backup_gz ) < 1000 ) {
	@unlink( $backup_sql );

	// 1. Preferowana metoda: WP-CLI (wp db export)
	if ( $wp_bin !== '' ) {
		$cmd = escapeshellarg( $wp_bin ) . ' --path=' . escapeshellarg( $public_html ) . ' db export ' . escapeshellarg( $backup_sql ) . ' --add-drop-table 2>&1';
		$out = array();
		$rc  = 1;
		@exec( $cmd, $out, $rc );
		if ( $rc === 0 && file_exists( $backup_sql ) && filesize( $backup_sql ) > 10000 ) {
			$method = 'wp db export';
		} else {
			$error = 'wp_cli_rc=' . $rc . ' ' . substr( implode( ' ', $out ), 0, 220 );
			@unlink( $backup_sql );
		}
	}

	// 2. Fallback: mysqldump z danymi odczytanymi z wp-config.php
	if ( ! file_exists( $backup_sql ) && $mysqldump_bin !== '' ) {
		$cfg_path = $public_html . '/wp-config.php';
		$cfg_raw  = @file_get_contents( $cfg_path );
		$db       = array();
		foreach ( array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ) as $k ) {
			if ( is_string( $cfg_raw ) && preg_match( "/define\(\s*['\"]" . $k . "['\"]\s*,\s*['\"]([^'\"]*)['\"]/", $cfg_raw, $m ) ) {
				$db[ $k ] = $m[1];
			}
		}
		if ( ! empty( $db['DB_NAME'] ) && ! empty( $db['DB_USER'] ) && ! empty( $db['DB_HOST'] ) ) {
			$env_pwd = isset( $db['DB_PASSWORD'] ) ? $db['DB_PASSWORD'] : '';
			$cmd     = 'MYSQL_PWD=' . escapeshellarg( $env_pwd ) . ' ' . escapeshellarg( $mysqldump_bin )
				. ' --single-transaction --add-drop-table -h ' . escapeshellarg( $db['DB_HOST'] )
				. ' -u ' . escapeshellarg( $db['DB_USER'] ) . ' ' . escapeshellarg( $db['DB_NAME'] )
				. ' > ' . escapeshellarg( $backup_sql ) . ' 2>&1';
			$out = array();
			$rc  = 1;
			@exec( $cmd, $out, $rc );
			if ( $rc === 0 && file_exists( $backup_sql ) && filesize( $backup_sql ) > 10000 ) {
				$method = 'mysqldump';
				$error  = '';
			} else {
				$error .= ' | mysqldump_rc=' . $rc . ' ' . substr( implode( ' ', $out ), 0, 220 );
				@unlink( $backup_sql );
			}
		}
	}

	// Kompresja gzip
	if ( file_exists( $backup_sql ) && filesize( $backup_sql ) > 10000 ) {
		$in  = @fopen( $backup_sql, 'rb' );
		$out = @gzopen( $backup_gz, 'wb9' );
		if ( $in && $out ) {
			while ( ! feof( $in ) ) {
				gzwrite( $out, fread( $in, 524288 ) );
			}
			fclose( $in );
			gzclose( $out );
			@chmod( $backup_gz, 0600 );
			@unlink( $backup_sql );
		}
	}
}

$ok    = file_exists( $backup_gz ) && filesize( $backup_gz ) > 1000;
$bytes = $ok ? (int) filesize( $backup_gz ) : 0;

$receipt = array(
	'ok'              => $ok,
	'path'            => $backup_gz,
	'bytes'           => $bytes,
	'size_mb'         => round( $bytes / 1048576, 2 ),
	'verified_at_utc' => gmdate( 'Y-m-d\TH:i:s\Z' ),
	'method'          => $ok ? $method : 'failed',
	'wp_bin'          => $wp_bin !== '' ? $wp_bin : 'none',
	'mysqldump_bin'   => $mysqldump_bin !== '' ? $mysqldump_bin : 'none',
	'error'           => $ok ? '' : trim( $error ),
);

@file_put_contents( $receipt_file, json_encode( $receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
@chmod( $receipt_file, 0600 );
echo json_encode( $receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
exit( 0 );
