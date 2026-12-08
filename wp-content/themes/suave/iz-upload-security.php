<?php
/**
 * Twarde zabezpieczenie wgrywania załączników na karcie produktu ("Plik nr 1" / "Plik nr 2" w TM EPO).
 * - Zachowuje oryginalne nazwy plików (wyłącznie basename + ochrona przed path traversal).
 * - Wymusza ścisłą białą listę formatów poligraficznych oraz blokuje podwójne/niebezpieczne rozszerzenia.
 * - Weryfikuje rzeczywiste nagłówki plików (finfo_file, magic bytes, wp_check_filetype_and_ext).
 * - Automatycznie utrzymuje reguły .htaccess blokujące wykonywanie skryptów w wp-content/uploads/ i podkatalogu załączników.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Nie pozwól wtyczce TM EPO ani innemu kodowi włączyć ALLOW_UNFILTERED_UPLOADS podczas żądania.
if ( ! defined( 'ALLOW_UNFILTERED_UPLOADS' ) ) {
    define( 'ALLOW_UNFILTERED_UPLOADS', false );
}

if ( ! function_exists( 'iz_upload_allowed_extensions' ) ) {
    function iz_upload_allowed_extensions() {
        return array( 'pdf', 'jpg', 'jpeg', 'png', 'tif', 'tiff', 'eps', 'ai', 'psd', 'cdr', 'zip' );
    }
}

if ( ! function_exists( 'iz_upload_allowed_mimes' ) ) {
    function iz_upload_allowed_mimes() {
        return array(
            'pdf'      => 'application/pdf',
            'jpg|jpeg' => 'image/jpeg',
            'png'      => 'image/png',
            'tif|tiff' => 'image/tiff',
            'eps'      => 'application/postscript',
            'ai'       => 'application/postscript',
            'psd'      => 'image/vnd.adobe.photoshop',
            'cdr'      => 'application/x-cdr',
            'zip'      => 'application/zip',
        );
    }
}

if ( ! function_exists( 'iz_upload_forbidden_tokens' ) ) {
    function iz_upload_forbidden_tokens() {
        return array(
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps', 'pht', 'pgif',
            'shtml', 'pl', 'py', 'cgi', 'sh', 'bash', 'ksh', 'zsh', 'asp', 'aspx', 'jsp', 'jspx',
            'cfm', 'exe', 'bat', 'cmd', 'com', 'msi', 'vbs', 'vbe', 'js', 'jse', 'mjs', 'wsf', 'wsh',
            'scr', 'dll', 'so', 'htaccess', 'htpasswd', 'ini', 'svg', 'svgz', 'html', 'htm', 'xhtml',
            'swf', 'jar', 'class',
        );
    }
}

if ( ! function_exists( 'iz_sanitize_preserve_filename' ) ) {
    /**
     * Zachowuje oryginalną nazwę pliku (bez haszowania), usuwając wyłącznie ścieżki i znaki path traversal.
     */
    function iz_sanitize_preserve_filename( $raw_name ) {
        $name = (string) wp_unslash( $raw_name );
        $name = str_replace( array( "\0", '\\' ), array( '', '/' ), $name );
        $name = wp_basename( $name );
        $name = preg_replace( '/[\x00-\x1F\x7F]/', '', $name );
        $name = preg_replace( '/\.\.+/', '.', $name );
        $name = str_replace( array( '/', '..' ), '', $name );
        $name = ltrim( trim( $name ), '.' );
        return $name;
    }
}

if ( ! function_exists( 'iz_get_uploads_htaccess_rules' ) ) {
    function iz_get_uploads_htaccess_rules() {
        return "# BEGIN iZebra Upload Security\n"
            . "<IfModule mod_php5.c>\n"
            . "    php_flag engine off\n"
            . "</IfModule>\n"
            . "<IfModule mod_php7.c>\n"
            . "    php_flag engine off\n"
            . "</IfModule>\n"
            . "<IfModule mod_php.c>\n"
            . "    php_flag engine off\n"
            . "</IfModule>\n\n"
            . "<FilesMatch \"\\.(php|php[0-9]|phtml|phar|phps|pht|pl|py|cgi|sh|shtml|asp|aspx|jsp|svg|svgz)$\">\n"
            . "    <IfModule mod_authz_core.c>\n"
            . "        Require all denied\n"
            . "    </IfModule>\n"
            . "    <IfModule !mod_authz_core.c>\n"
            . "        Order allow,deny\n"
            . "        Deny from all\n"
            . "    </IfModule>\n"
            . "</FilesMatch>\n\n"
            . "Options -ExecCGI\n"
            . "# END iZebra Upload Security\n";
    }
}

if ( ! function_exists( 'iz_write_htaccess_if_needed' ) ) {
    function iz_write_htaccess_if_needed( $dir_path ) {
        $dir_path = untrailingslashit( (string) $dir_path );
        if ( $dir_path === '' ) {
            return;
        }
        if ( ! is_dir( $dir_path ) ) {
            wp_mkdir_p( $dir_path );
        }
        if ( ! is_dir( $dir_path ) || ! is_writable( $dir_path ) ) {
            return;
        }

        $htaccess_file = $dir_path . '/.htaccess';
        $rules         = iz_get_uploads_htaccess_rules();
        $marker_start  = '# BEGIN iZebra Upload Security';
        $marker_end    = '# END iZebra Upload Security';

        if ( file_exists( $htaccess_file ) ) {
            $existing = (string) @file_get_contents( $htaccess_file );
            if ( strpos( $existing, $rules ) !== false ) {
                return;
            }
            if ( strpos( $existing, $marker_start ) !== false && strpos( $existing, $marker_end ) !== false ) {
                $updated = preg_replace(
                    '/' . preg_quote( $marker_start, '/' ) . '.*?' . preg_quote( $marker_end, '/' ) . '\r?\n?/s',
                    $rules,
                    $existing
                );
            } else {
                $updated = rtrim( $existing ) . ( trim( $existing ) !== '' ? "\n\n" : '' ) . $rules;
            }
            @file_put_contents( $htaccess_file, $updated );
        } else {
            @file_put_contents( $htaccess_file, $rules );
        }
    }
}

if ( ! function_exists( 'iz_ensure_uploads_htaccess' ) ) {
    function iz_ensure_uploads_htaccess( $extra_dir = '' ) {
        $upload_dir = wp_upload_dir();
        if ( empty( $upload_dir['basedir'] ) ) {
            return;
        }
        $basedir = untrailingslashit( (string) $upload_dir['basedir'] );
        iz_write_htaccess_if_needed( $basedir );

        $epo_subdir = 'extra_product_options';
        if ( function_exists( 'THEMECOMPLETE_EPO' ) && is_object( THEMECOMPLETE_EPO() ) && ! empty( THEMECOMPLETE_EPO()->upload_dir ) ) {
            $epo_subdir = trim( (string) THEMECOMPLETE_EPO()->upload_dir, '/' );
        }
        if ( $epo_subdir !== '' ) {
            iz_write_htaccess_if_needed( $basedir . '/' . $epo_subdir );
        }

        if ( is_string( $extra_dir ) && $extra_dir !== '' ) {
            iz_write_htaccess_if_needed( $extra_dir );
        }
    }
}

add_action( 'init', function() {
    $ver = '20261208_1';
    if ( get_option( 'iz_uploads_htaccess_ver', '' ) !== $ver ) {
        iz_ensure_uploads_htaccess();
        update_option( 'iz_uploads_htaccess_ver', $ver, false );
    }
}, 20 );

if ( ! function_exists( 'iz_validate_print_upload_file' ) ) {
    /**
     * Ścisła walidacja pojedynczego pliku przesłanego przez klienta.
     *
     * @param array $file Tablica pliku ($_FILES entry).
     * @param bool  $allow_epo_png_reencoded Czy dopuścić JPEG zamieniony wcześniej w pamięci przez TM EPO upload_to_png.
     * @return array
     */
    function iz_validate_print_upload_file( $file, $allow_epo_png_reencoded = false ) {
        $result = array(
            'valid'      => false,
            'error'      => '',
            'clean_name' => '',
            'ext'        => '',
            'mime'       => '',
        );

        if ( ! is_array( $file ) || empty( $file['name'] ) ) {
            $result['error'] = 'Nie wybrano pliku do przesłania.';
            return $result;
        }

        if ( isset( $file['error'] ) && (int) $file['error'] !== UPLOAD_ERR_OK ) {
            $result['error'] = 'Błąd przesyłania pliku (kod ' . (int) $file['error'] . ').';
            return $result;
        }

        $tmp_name = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
        if ( $tmp_name === '' || ! file_exists( $tmp_name ) || ! is_readable( $tmp_name ) ) {
            $result['error'] = 'Plik tymczasowy nie istnieje lub jest nieczytelny.';
            return $result;
        }

        $raw_name = (string) wp_unslash( $file['name'] );
        $raw_base = wp_basename( str_replace( '\\', '/', $raw_name ) );
        if ( strpos( $raw_name, '..' ) !== false || strpos( $raw_base, '.' ) === 0 ) {
            $result['error'] = 'Niedozwolona nazwa pliku.';
            return $result;
        }

        $clean_name = iz_sanitize_preserve_filename( $raw_name );
        if ( $clean_name === '' ) {
            $result['error'] = 'Pusta lub nieprawidłowa nazwa pliku.';
            return $result;
        }

        $parts = explode( '.', strtolower( $clean_name ) );
        if ( count( $parts ) < 2 ) {
            $result['error'] = sprintf( 'Plik „%s” nie posiada prawidłowego rozszerzenia.', esc_html( $clean_name ) );
            return $result;
        }

        $forbidden = iz_upload_forbidden_tokens();
        for ( $i = 1; $i < count( $parts ); $i++ ) {
            $seg = trim( (string) $parts[ $i ] );
            if ( $seg === '' || in_array( $seg, $forbidden, true ) || preg_match( '/^php[0-9]*$/', $seg ) ) {
                $result['error'] = sprintf(
                    'Plik „%s” został odrzucony — niedozwolone lub podwójne rozszerzenie pliku.',
                    esc_html( $clean_name )
                );
                return $result;
            }
        }

        $ext = end( $parts );
        if ( ! in_array( $ext, iz_upload_allowed_extensions(), true ) ) {
            $result['error'] = sprintf(
                'Format „.%s” w pliku „%s” nie jest obsługiwany. Dozwolone formaty: %s.',
                esc_html( $ext ),
                esc_html( $clean_name ),
                strtoupper( implode( ', ', iz_upload_allowed_extensions() ) )
            );
            return $result;
        }

        $filesize = @filesize( $tmp_name );
        if ( false === $filesize || $filesize <= 0 ) {
            $result['error'] = sprintf( 'Plik „%s” jest pusty.', esc_html( $clean_name ) );
            return $result;
        }

        $fh   = @fopen( $tmp_name, 'rb' );
        $head = $fh ? (string) @fread( $fh, 8192 ) : '';
        if ( $fh ) {
            @fclose( $fh );
        }
        if ( $head === '' ) {
            $result['error'] = sprintf( 'Nie można odczytać zawartości pliku „%s”.', esc_html( $clean_name ) );
            return $result;
        }

        // Bezwzględna blokada sygnatur skryptów PHP / HTML / SVG / powłoki na początku pliku.
        $head_trim = ltrim( $head, "\xEF\xBB\xBF\x00 \t\r\n" );
        if ( preg_match( '/^(<\?php|<\?=|<\?(?!xml\b)|<script\b|<svg\b|<!doctype\s+html|<html\b|#!\/)/i', $head_trim ) ) {
            $result['error'] = sprintf(
                'Plik „%s” zawiera niedozwolony kod skryptowy lub znaczniki HTML/SVG.',
                esc_html( $clean_name )
            );
            return $result;
        }

        // Dla formatów niebędących dokumentami PostScript/PDF/tekstowymi blokuj <?php gdziekolwiek w nagłówku.
        if ( preg_match( '/<\?php|<\?=/i', $head ) ) {
            $result['error'] = sprintf(
                'Plik „%s” zawiera podejrzane znaczniki skryptu PHP w nagłówku.',
                esc_html( $clean_name )
            );
            return $result;
        }

        $finfo_mime = '';
        if ( function_exists( 'finfo_open' ) ) {
            $finfo = @finfo_open( FILEINFO_MIME_TYPE );
            if ( $finfo ) {
                $finfo_mime = strtolower( (string) @finfo_file( $finfo, $tmp_name ) );
                @finfo_close( $finfo );
            }
        }

        $blocked_mimes = array(
            'text/x-php',
            'application/x-php',
            'application/x-httpd-php',
            'application/x-httpd-php-source',
            'text/html',
            'application/xhtml+xml',
            'image/svg+xml',
            'application/javascript',
            'text/javascript',
            'application/x-sh',
            'text/x-shellscript',
            'application/x-executable',
            'application/x-dosexec',
        );
        if ( $finfo_mime !== '' && in_array( $finfo_mime, $blocked_mimes, true ) ) {
            $result['error'] = sprintf(
                'Wykryty typ zawartości (%s) dla pliku „%s” jest zablokowany.',
                esc_html( $finfo_mime ),
                esc_html( $clean_name )
            );
            return $result;
        }

        // Weryfikacja rzeczywistego nagłówka i typu dla każdego dozwolonego formatu poligraficznego.
        $allowed_mimes = iz_upload_allowed_mimes();
        $wp_check      = function_exists( 'wp_check_filetype_and_ext' )
            ? wp_check_filetype_and_ext( $tmp_name, $clean_name, $allowed_mimes )
            : array( 'ext' => $ext, 'type' => '' );

        $type_ok = false;
        switch ( $ext ) {
            case 'jpg':
            case 'jpeg':
                $img_info = @getimagesize( $tmp_name );
                $is_jpg   = ( $img_info && isset( $img_info[2] ) && (int) $img_info[2] === IMAGETYPE_JPEG && substr( $head, 0, 3 ) === "\xFF\xD8\xFF" );
                $is_png_reencoded = ( $allow_epo_png_reencoded && $img_info && isset( $img_info[2] ) && (int) $img_info[2] === IMAGETYPE_PNG && substr( $head, 0, 8 ) === "\x89PNG\r\n\x1a\n" );
                if ( $is_jpg && ( $finfo_mime === '' || $finfo_mime === 'image/jpeg' ) ) {
                    $type_ok = true;
                } elseif ( $is_png_reencoded && ( $finfo_mime === '' || $finfo_mime === 'image/png' ) ) {
                    $type_ok = true;
                }
                break;

            case 'png':
                $img_info = @getimagesize( $tmp_name );
                if ( $img_info && isset( $img_info[2] ) && (int) $img_info[2] === IMAGETYPE_PNG && substr( $head, 0, 8 ) === "\x89PNG\r\n\x1a\n" ) {
                    if ( $finfo_mime === '' || $finfo_mime === 'image/png' ) {
                        $type_ok = true;
                    }
                }
                break;

            case 'tif':
            case 'tiff':
                $img_info   = @getimagesize( $tmp_name );
                $magic_tiff = in_array( substr( $head, 0, 4 ), array( "II*\x00", "MM\x00*", "II+\x00", "MM\x00+" ), true );
                $type_match = ( $img_info && isset( $img_info[2] ) && in_array( (int) $img_info[2], array( IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM ), true ) );
                if ( ( $magic_tiff || $type_match ) && ( $finfo_mime === '' || in_array( $finfo_mime, array( 'image/tiff', 'image/x-tiff' ), true ) ) ) {
                    $type_ok = true;
                }
                break;

            case 'pdf':
                $has_pdf_header = ( strpos( substr( $head, 0, 1024 ), '%PDF-' ) !== false );
                $mime_ok        = ( $finfo_mime === '' || in_array( $finfo_mime, array( 'application/pdf', 'application/x-pdf', 'application/octet-stream' ), true ) );
                if ( $has_pdf_header && $mime_ok ) {
                    $type_ok = true;
                }
                break;

            case 'eps':
                $is_ascii_eps = ( strpos( $head_trim, '%!PS-Adobe' ) === 0 );
                $is_bin_eps   = ( substr( $head, 0, 4 ) === "\xC5\xD0\xD3\xC6" );
                $mime_ok      = ( $finfo_mime === '' || in_array( $finfo_mime, array( 'application/postscript', 'application/eps', 'image/x-eps', 'text/plain', 'application/octet-stream' ), true ) );
                if ( ( $is_ascii_eps || $is_bin_eps ) && $mime_ok ) {
                    $type_ok = true;
                }
                break;

            case 'ai':
                $is_pdf_ai = ( strpos( substr( $head, 0, 1024 ), '%PDF-' ) !== false );
                $is_ps_ai  = ( strpos( $head_trim, '%!PS-Adobe' ) === 0 );
                $mime_ok   = ( $finfo_mime === '' || in_array( $finfo_mime, array( 'application/pdf', 'application/postscript', 'application/illustrator', 'text/plain', 'application/octet-stream' ), true ) );
                if ( ( $is_pdf_ai || $is_ps_ai ) && $mime_ok ) {
                    $type_ok = true;
                }
                break;

            case 'psd':
                $is_psd  = ( substr( $head, 0, 4 ) === '8BPS' );
                $mime_ok = ( $finfo_mime === '' || in_array( $finfo_mime, array( 'image/vnd.adobe.photoshop', 'application/x-photoshop', 'application/photoshop', 'image/psd', 'application/octet-stream' ), true ) );
                if ( $is_psd && $mime_ok ) {
                    $type_ok = true;
                }
                break;

            case 'cdr':
                $is_zip_cdr  = ( substr( $head, 0, 4 ) === "PK\x03\x04" );
                $is_riff_cdr = ( substr( $head, 0, 4 ) === 'RIFF' && strpos( substr( $head, 8, 8 ), 'CDR' ) !== false );
                $mime_ok     = ( $finfo_mime === '' || in_array( $finfo_mime, array( 'application/x-cdr', 'application/cdr', 'application/coreldraw', 'application/zip', 'application/x-zip-compressed', 'application/octet-stream' ), true ) );
                if ( ( $is_zip_cdr || $is_riff_cdr ) && $mime_ok ) {
                    $type_ok = true;
                }
                break;

            case 'zip':
                $is_zip_sig = in_array( substr( $head, 0, 4 ), array( "PK\x03\x04", "PK\x05\x06" ), true );
                $mime_ok    = ( $finfo_mime === '' || in_array( $finfo_mime, array( 'application/zip', 'application/x-zip-compressed', 'application/octet-stream' ), true ) );
                if ( $is_zip_sig && $mime_ok ) {
                    if ( class_exists( 'ZipArchive' ) ) {
                        $zip = new ZipArchive();
                        if ( true === $zip->open( $tmp_name ) ) {
                            $zip->close();
                            $type_ok = true;
                        }
                    } else {
                        $type_ok = true;
                    }
                }
                break;
        }

        if ( ! $type_ok ) {
            $result['error'] = sprintf(
                'Zawartość pliku „%s” nie odpowiada deklarowanemu formatowi .%s.',
                esc_html( $clean_name ),
                esc_html( strtoupper( $ext ) )
            );
            return $result;
        }

        // Dla formatów natywnie weryfikowanych przez WordPress dodatkowo potwierdź wp_check_filetype_and_ext.
        if ( in_array( $ext, array( 'pdf', 'png', 'tif', 'tiff', 'zip', 'psd' ), true ) ) {
            if ( empty( $wp_check['ext'] ) && $ext !== 'psd' ) {
                // Część konfiguracji PHP zwraca dla TIFF/ZIP application/octet-stream — jeśli magic bytes przeszły, zezwól tylko gdy WP nie oznaczył jako fałszywy.
                if ( $finfo_mime !== 'application/octet-stream' && $finfo_mime !== '' && empty( $wp_check['type'] ) && ! in_array( $finfo_mime, array( 'application/pdf', 'image/png', 'image/tiff', 'application/zip', 'application/x-zip-compressed' ), true ) ) {
                    $result['error'] = sprintf( 'Nieprawidłowy typ MIME pliku „%s”.', esc_html( $clean_name ) );
                    return $result;
                }
            }
        }

        $result['valid']      = true;
        $result['clean_name'] = $clean_name;
        $result['ext']        = $ext;
        $result['mime']       = $finfo_mime !== '' ? $finfo_mime : ( ! empty( $wp_check['type'] ) ? $wp_check['type'] : 'application/octet-stream' );
        return $result;
    }
}

// Ogranicz listę typów w polach uploadu TM EPO (również atrybut HTML accept="..." na karcie produktu).
add_filter( 'wc_epo_get_allowed_mimes', function( $mimes ) {
    return array_map(
        function( $ext ) {
            return '.' . $ext;
        },
        iz_upload_allowed_extensions()
    );
}, 999 );

add_filter( 'wc_epo_upload_mimes', function( $mimes ) {
    return iz_upload_allowed_mimes();
}, 999 );

// Wyłącz niebezpieczny domyślny zapis TM EPO z ['test_type' => false] i przejmij upload w bezpiecznym handlerze.
add_filter( 'wc_epo_upload_file_use_wp_handle_upload', '__return_false', 999 );

// Walidacja po stronie WooCommerce PRZED zapisem pliku na serwerze i PRZED konwersją upload_to_png.
add_filter( 'woocommerce_add_to_cart_validation', function( $passed, $product_id, $quantity, $variation_id = 0, $variations = array() ) {
    if ( empty( $_FILES ) || ! is_array( $_FILES ) ) {
        return $passed;
    }

    foreach ( $_FILES as $field_name => $file_data ) {
        if ( ! is_array( $file_data ) || empty( $file_data['name'] ) ) {
            continue;
        }

        if ( is_array( $file_data['name'] ) ) {
            foreach ( $file_data['name'] as $idx => $single_name ) {
                if ( empty( $single_name ) ) {
                    continue;
                }
                $single_file = array(
                    'name'     => $single_name,
                    'type'     => isset( $file_data['type'][ $idx ] ) ? $file_data['type'][ $idx ] : '',
                    'tmp_name' => isset( $file_data['tmp_name'][ $idx ] ) ? $file_data['tmp_name'][ $idx ] : '',
                    'error'    => isset( $file_data['error'][ $idx ] ) ? $file_data['error'][ $idx ] : 0,
                    'size'     => isset( $file_data['size'][ $idx ] ) ? $file_data['size'][ $idx ] : 0,
                );
                $check = iz_validate_print_upload_file( $single_file, false );
                if ( ! $check['valid'] ) {
                    wc_add_notice( $check['error'], 'error' );
                    $passed = false;
                }
            }
        } else {
            $check = iz_validate_print_upload_file( $file_data, false );
            if ( ! $check['valid'] ) {
                wc_add_notice( $check['error'], 'error' );
                $passed = false;
            }
        }
    }

    return $passed;
}, 1, 5 );

// Bezpieczny handler zapisu załączników TM EPO z zachowaniem oryginalnej nazwy pliku klienta.
add_filter( 'wc_epo_upload_file', function( $upload, $file ) {
    $check = iz_validate_print_upload_file( $file, true );
    if ( ! $check['valid'] ) {
        return array(
            'error' => $check['error'],
        );
    }

    include_once ABSPATH . 'wp-admin/includes/file.php';
    include_once ABSPATH . 'wp-admin/includes/media.php';

    $safe_file         = $file;
    $safe_file['name'] = $check['clean_name'];

    $epo_obj = function_exists( 'THEMECOMPLETE_EPO' ) ? THEMECOMPLETE_EPO() : null;
    if ( $epo_obj && method_exists( $epo_obj, 'upload_dir_trick' ) ) {
        add_filter( 'upload_dir', array( $epo_obj, 'upload_dir_trick' ) );
    }

    $target_dir = wp_upload_dir();
    if ( ! empty( $target_dir['path'] ) ) {
        iz_ensure_uploads_htaccess( $target_dir['path'] );
    } else {
        iz_ensure_uploads_htaccess();
    }

    $mimes_cb = function() {
        return iz_upload_allowed_mimes();
    };
    $filetype_cb = function( $data, $f_path, $f_name ) use ( $check ) {
        // Dla zweryfikowanych sygnaturą plików poligraficznych (EPS/AI/CDR/PSD lub JPG po upload_to_png) zachowaj oryginalne rozszerzenie bez odrzucenia przez finfo.
        if ( $f_name === $check['clean_name'] && ( empty( $data['ext'] ) || $data['ext'] !== $check['ext'] ) ) {
            $data['ext']             = $check['ext'];
            $data['type']            = $check['mime'];
            $data['proper_filename'] = false;
        }
        return $data;
    };

    add_filter( 'upload_mimes', $mimes_cb, 999 );
    add_filter( 'wp_check_filetype_and_ext', $filetype_cb, 999, 3 );

    $result = wp_handle_upload(
        $safe_file,
        array(
            'test_form' => false,
            'test_type' => true,
            'mimes'     => iz_upload_allowed_mimes(),
        )
    );

    remove_filter( 'wp_check_filetype_and_ext', $filetype_cb, 999 );
    remove_filter( 'upload_mimes', $mimes_cb, 999 );

    if ( $epo_obj && method_exists( $epo_obj, 'upload_dir_trick' ) ) {
        remove_filter( 'upload_dir', array( $epo_obj, 'upload_dir_trick' ) );
    }

    return $result;
}, 20, 2 );
